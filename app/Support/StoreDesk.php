<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\MarketShop;
use App\Models\Message;
use App\Models\Order;
use App\Models\PastOrder;
use App\Models\Product;
use App\Models\StoreOrder;
use App\Models\Team;
use App\Models\User;
use App\Support\Market\MarketError;
use App\Support\Market\StoreRefusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Order kedai Shopify. Ia jadi order biasa di sini: kedai pilih courier sendiri, cetak label sendiri dan boleh ubah alamat.
 *
 * Shopify ialah sumber order. Orderia ialah sumber penghantaran. Bila order bergerak di sini, mark() menandanya, dan
 * flush() membandingkan keadaan order dengan apa yang Shopify dah tahu, jadi berita yang sama tak akan dihantar dua kali.
 */
class StoreDesk
{
    /** Rekod order yang Shopify perlu tahu. */
    private const NEWS = ['paid', 'paidonline', 'codpaid', 'edited', 'tracking', 'shipped', 'done', 'cancelled'];

    /** Minit sebelum cuba lagi bila Shopify tak menjawab. */
    private const WAIT = [1, 5, 30, 120, 360];

    private const PAID = ['PAID', 'PARTIALLY_REFUNDED'];

    private const OWES = ['PENDING', 'AUTHORIZED', 'PARTIALLY_PAID', 'EXPIRED', 'VOIDED'];

    /** Nama yang Shopify kenal, supaya pautan tracking dibuat sendiri di sana kalau ada. */
    private const COURIER = ['ninja' => 'NinjaVan'];

    // ---------- masuk ----------

    public static function take(MarketShop $s, array $d): ?Order
    {
        $x = StoreOrder::where('market_shop_id', $s->id)->where('ref', $d['sn'])->with('order')->first();

        return $x ? self::change($x->setRelation('shop', $s), $d) : self::add($s, $d);
    }

    private static function add(MarketShop $s, array $d): ?Order
    {
        $made = Carbon::createFromTimestamp($d['at'], config('app.timezone'));
        $items = self::items($d, $d['partly']);
        // Yang dah selesai, jualan kaunter Shopify, dan order lama yang cuma disentuh semula tak patut kurangkan stok sekarang.
        if ($d['cancelled'] || $d['sent'] || $d['counter'] || ! $items || $d['money'] === 'REFUNDED' || $made->lt(($s->since ?? $s->created_at)->copy()->subDays(14))) {
            return null;
        }
        $team = Team::findOrFail($s->team_id);
        $lines = array_values(MarketDesk::lines($s, $items));
        $money = self::money($d, $lines, $d['partly']);
        $to = self::person($s, $d);
        $qty = array_column(array_filter($lines, fn ($l) => $l['product_id']), 'qty', 'product_id');
        $auto = $d['pickup'] ? null : AutoDesk::courier($team, ['state' => $to['state'], 'pay' => $money['pay'], 'channel' => $s->market, 'send' => true, 'total' => $money['subtotal']] + AutoDesk::goods($team, Product::whereIn('id', array_keys($qty))->with('parts')->get(), $qty));
        $rules = $auto && AutoDesk::rules($team)->isNotEmpty();
        $o = OrderDesk::take($to + $money + ['market_shop_id' => $s->id, 'warehouse_id' => $s->warehouse_id, 'channel' => $s->market, 'courier' => $auto['courier'] ?? 'self', 'courier_auto' => $rules, 'notify' => $s->tell, 'note' => self::note($d), 'created_at' => $made], $lines, $s->team_id, $d['name'],
            function (Order $o) use ($s, $d, $to) {
                $o->update(['customer_id' => self::customer($to)]);
                StoreOrder::create(['order_id' => $o->id, 'market_shop_id' => $s->id, 'ref' => $d['sn'], 'name' => Str::limit($d['name'], 57), 'money' => $d['money'], 'seen' => self::seen($d, $d['partly'])]);
            });
        $rules && OrderDesk::log($o->id, null, 'courier', __($o->courierInfo()['name']).': '.$auto['why']);
        // Order yang ditarik masa kedai mula disambung bukan order baru bagi pembeli.
        $s->tell && $s->synced_at && $made->gt(now()->subDay()) && BuyerDesk::tell([$o->id], 'received');

        return $o->refresh();
    }

    private static function change(StoreOrder $x, array $d): ?Order
    {
        $o = $x->order;
        $x->fill(['name' => Str::limit($d['name'], 57), 'money' => $d['money']]);
        $part = (bool) ($x->seen['part'] ?? false);
        $items = self::items($d, $part);
        // Semua barang dibuang atau duitnya dipulangkan sama ertinya dengan batal.
        if ($d['cancelled'] || ((! $items || $d['money'] === 'REFUNDED') && ! $d['sent'] && $o->isOpen())) {
            $new = ! $x->cancelled_at;
            $x->fill(['cancelled_at' => $x->cancelled_at ?? now(), 'due_at' => null])->save();
            $new && $o->isOpen() && self::drop($x, $o);

            return $o->refresh();
        }
        $x->save();
        if (in_array($d['money'], self::PAID, true) && ! $o->paid_at && ! in_array($o->status, Order::VOID, true)) {
            OrderDesk::confirmPaid($o, null, $o->channelInfo()['name']);
        }
        if ($d['sent']) {
            self::sent($x, $o->refresh(), $d);

            return $o->refresh();
        }
        $now = self::seen($d, $part);
        if ($o->isOpen() && $now != $x->seen) {
            self::remake($x, $o->refresh(), $d, $items, $now, $part);
        }

        return $o->refresh();
    }

    /** Dibatalkan di Shopify. Parcel yang dah ada courier perlu dilihat orang dulu. */
    private static function drop(StoreOrder $x, Order $o): void
    {
        try {
            OrderDesk::cancel($o, null, __('Cancelled in :m', ['m' => $o->channelInfo()['name']]));
        } catch (ValidationException) {
            $x->update(['problem' => 'cancelled', 'error' => null]);
        }
    }

    /** Dihantar terus di Shopify, atau berita yang kita sendiri hantar tadi. */
    private static function sent(StoreOrder $x, Order $o, array $d): void
    {
        if (! $x->fulfilled_at) {
            $x->update(['fulfilled_at' => now(), 'parcels' => $d['parcels'], 'tracking' => MarketDesk::text($d['tracking'], 60)]);
            $o->isOpen() && ! $o->tracking && $x->tracking && $o->update(['tracking' => $x->tracking]);
        }
        self::catchUp($o);
        $d['done'] && OrderDesk::advance([$o->id], 'shipped', null);
        // Masih tersangkut di sini, contohnya stok tak cukup, walaupun parcelnya dah keluar.
        $o->refresh()->isOpen() && $x->update(['problem' => 'sent', 'error' => null]);
    }

    /** Shopify kata parcelnya dah keluar, jadi order di sini ikut sekali. */
    public static function catchUp(Order $o): void
    {
        if ($o->isOpen() && $o->store()->whereNotNull('fulfilled_at')->exists()) {
            foreach (['new', 'processing', 'ready'] as $from) {
                OrderDesk::advance([$o->id], $from, null);
            }
        }
    }

    private static function remake(StoreOrder $x, Order $o, array $d, array $items, array $now, bool $part): void
    {
        $was = $x->seen;
        $x->update(['seen' => $now]);
        // Barang dah diambil atau label dah dicetak, jadi jangan tukar senyap-senyap di belakang staf.
        if (! in_array($o->status, ['new', 'processing'], true) || $o->printed_at || $o->pick_list_id || $o->tracking || $o->shipment()->exists()) {
            $x->update(['problem' => 'changed', 'error' => null]);

            return;
        }
        $set = $now['to'] === $was['to'] ? [] : self::person($x->shop, $d);
        $lines = null;
        if ($now['items'] !== $was['items'] || $now['total'] !== $was['total']) {
            $lines = array_values(MarketDesk::lines($x->shop, $items));
            $set += array_diff_key(self::money($d, $lines, $part), ['pay' => 1, 'paid_at' => 1]);
        }
        OrderDesk::remake($o, $set, $lines, __('Changed in :m', ['m' => $o->channelInfo()['name']]));
    }

    /** Barang yang perlu dihantar. Order yang separuh dah dihantar sebelum masuk sini bawa bakinya sahaja. */
    private static function items(array $d, bool $part): array
    {
        return array_values(array_filter(array_map(fn ($i) => ['qty' => $part ? $i['left'] : $i['qty']] + $i, array_filter($d['items'], fn ($i) => $i['ships'])), fn ($i) => $i['qty'] > 0));
    }

    private static function seen(array $d, bool $part): array
    {
        return ['to' => sha1(json_encode([$d['buyer'], $d['phone'], $d['email'], $d['address'], $d['postcode'], $d['city'], $d['state']])), 'items' => sha1(json_encode(array_map(fn ($i) => [$i['item_id'], $i['model_id'], $i['qty'], $i['paid']], self::items($d, $part)))), 'total' => $d['total'], 'part' => $part];
    }

    /** Jumlah sama dengan Shopify. Diskaun ialah bezanya, dan apa-apa lebihan seperti cukai masuk ke pos. */
    private static function money(array $d, array $lines, bool $part): array
    {
        $sub = (int) array_sum(array_map(fn ($l) => $l['price'] * $l['qty'], $lines));
        $paid = in_array($d['money'], self::PAID, true);
        $pay = $paid ? 'paid' : ($d['cod'] ? 'cod' : 'bank');
        // Courier mesti kutip baki sahaja kalau pembeli dah bayar deposit.
        $total = $part ? ($paid ? $sub : $d['due']) : ($pay === 'cod' && $d['money'] === 'PARTIALLY_PAID' ? $d['due'] : $d['total']);
        $ship = $part ? 0 : $d['shipping'];
        $off = $sub + $ship - $total;

        return ['pay' => $pay, 'paid_at' => $paid ? now() : null, 'subtotal' => $sub, 'shipping' => $ship + max(0, -$off), 'discount' => max(0, $off), 'total' => $total];
    }

    private static function person(MarketShop $s, array $d): array
    {
        $t = MarketDesk::text(...);

        return ['name' => $t($d['buyer'], 100) ?? __(':m buyer', ['m' => $s->info()['name']]), 'phone' => Str::limit(telefon($d['phone']), 20, ''), 'email' => filter_var($d['email'], FILTER_VALIDATE_EMAIL) && strlen($d['email']) <= 190 ? $d['email'] : null,
            'address' => $t($d['address'], 300), 'postcode' => $t($d['postcode'], 10), 'city' => $t($d['city'], 60), 'state' => $t($d['state'], 40)];
    }

    /** Catatan pembeli, dan barang yang dibayar sekali tapi tiada parcelnya. */
    private static function note(array $d): ?string
    {
        $no = implode(', ', array_map(fn ($i) => $i['name'].' x '.$i['qty'], array_filter($d['items'], fn ($i) => ! $i['ships'] && $i['qty'] > 0)));

        return MarketDesk::text(implode("\n", array_filter([$d['note'], $no ? __('Also bought, nothing to send: :x', ['x' => $no]) : null])), 500);
    }

    private static function customer(array $to): ?int
    {
        if (strlen($to['phone']) < 8) {
            return null;
        }
        $c = Customer::firstOrNew(['phone' => $to['phone']]);
        // Pelanggan yang dah ada tak diubah oleh apa yang pembeli taip di laman lain.
        $c->exists || $c->fill($to)->save();

        return $c->id;
    }

    // ---------- keluar ----------

    /** Dipanggil untuk setiap rekod order. @param iterable<int> $ids */
    public static function mark(iterable $ids, string $kind): void
    {
        if (! in_array($kind, self::NEWS, true)) {
            return;
        }
        // Selepas selesai, perubahan yang tertinggal tak perlu dilihat lagi.
        $end = in_array($kind, ['shipped', 'cancelled'], true) ? ['problem' => null, 'error' => null] : [];
        StoreOrder::whereIn('order_id', collect($ids))->update(['due_at' => now(), 'tries' => 0] + $end) && self::soon();
    }

    private static function soon(): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $team = app(Tenant::class)->id;
            defer(fn () => self::flush(12, $team), 'stores');
        }
    }

    /** Hantar yang menunggu. Selamat dijalankan serentak. @return int bilangan yang selesai */
    public static function flush(int $seconds = 50, ?int $only = null): int
    {
        $tenant = app(Tenant::class);
        $was = $tenant->id;
        $end = microtime(true) + $seconds;
        $n = 0;
        try {
            $ids = StoreOrder::withoutGlobalScope('team')->when($only, fn ($q) => $q->where('team_id', $only))->where('due_at', '<=', now())->orderBy('due_at')->orderBy('id')->limit(500)->pluck('team_id', 'id');
            foreach ($ids as $id => $team) {
                if (microtime(true) > $end) {
                    break;
                }
                $tenant->id = $team;
                $n += (int) self::send($id);
            }
        } finally {
            $tenant->id = $was;
        }

        return $n;
    }

    /** Pajakan 10 minit, supaya dua proses tak mencatat parcel yang sama dua kali. */
    public static function send(int $id): bool
    {
        $until = now()->addMinutes(10)->startOfSecond();
        if (! StoreOrder::whereKey($id)->where('due_at', '<=', now())->update(['due_at' => $until])) {
            return false;
        }
        $x = StoreOrder::with(['order.shipment', 'shop'])->find($id);
        // Kalau order bergerak lagi semasa dihantar, due_at dah berubah dan pusingan seterusnya ambil.
        $save = fn (array $d) => StoreOrder::whereKey($id)->where('due_at', $until)->update($d);
        if (! $x->shop->works()) {
            // Menunggu disambung semula. Kedai yang diputuskan tak akan diberitahu lagi.
            $save(['due_at' => $x->shop->claim ? now()->addHour() : null]);

            return false;
        }
        try {
            self::settle($x);
        } catch (StoreRefusal $e) {
            $save(['due_at' => null, 'problem' => 'send', 'error' => Str::limit($e->getMessage(), 290)]);

            return false;
        } catch (MarketError $e) {
            $wait = self::WAIT[$x->tries] ?? null;
            $save(['due_at' => $wait ? now()->addMinutes($wait) : null, 'tries' => $x->tries + 1, 'error' => Str::limit($e->getMessage(), 290)] + ($wait ? [] : ['problem' => 'send']));

            return false;
        }
        $save(['due_at' => null, 'tries' => 0, 'error' => null] + ($x->problem === 'send' ? ['problem' => null] : []));

        return true;
    }

    /** Buat Shopify sama dengan order di sini. Setiap langkah disimpan terus, jadi cubaan semula menyambung dari situ. */
    private static function settle(StoreOrder $x): void
    {
        $o = $x->order;
        $gone = in_array($o->status, ['shipped', 'done'], true);
        $drop = $o->status === 'cancelled';
        $paid = $o->paid_at && in_array($x->money, self::OWES, true) && ! $drop;
        $track = $gone && $o->tracking && $o->tracking !== $x->tracking;
        if ($x->cancelled_at || ! ($drop || $paid || $track || ($gone && ! $x->fulfilled_at))) {
            return;
        }
        $api = $x->shop->api();
        $now = $api->parcels($x->ref);
        if ($now['cancelledAt']) {
            $x->update(['cancelled_at' => now()] + ($gone ? ['problem' => 'cancelled'] : []));

            return;
        }
        if ($drop) {
            $api->drop($x->ref, self::quiet($o, 'cancelled'), $o->events()->where('kind', 'cancelled')->value('note'));
            $x->update(['cancelled_at' => now()]);

            return;
        }
        if ($paid) {
            in_array($now['displayFinancialStatus'], self::OWES, true) && $api->paid($x->ref);
            $x->update(['money' => 'PAID']);
        }
        if (! $gone) {
            return;
        }
        if (! $x->fulfilled_at) {
            $did = collect($now['fulfillments'])->where('status', '!=', 'CANCELLED');
            if ($now['displayFulfillmentStatus'] === 'FULFILLED') {
                $x->update(['fulfilled_at' => now(), 'parcels' => $did->pluck('id')->map($api::num(...))->values()->all(), 'tracking' => MarketDesk::text($did->pluck('trackingInfo.0.number')->filter()->first(), 60)]);
            } else {
                $ids = $api->fulfil($now, self::tracking($o), self::quiet($o, $o->courier === 'self' ? 'pickup' : 'shipped'));
                $x->update(['fulfilled_at' => now(), 'parcels' => $ids, 'tracking' => $o->tracking]);
            }
        }
        if ($o->tracking && $o->tracking !== $x->tracking) {
            foreach ($x->parcels ?? [] as $id) {
                $api->track((string) $id, self::tracking($o), self::quiet($o, 'shipped'));
            }
            $x->update(['tracking' => $o->tracking]);
        }
    }

    private static function tracking(Order $o): array
    {
        if (! $o->tracking) {
            return [];
        }
        $url = $o->shipment?->awb === $o->tracking && str_starts_with((string) $o->shipment->track_url, 'https://') ? $o->shipment->track_url : null;

        return ['number' => $o->tracking, 'company' => self::COURIER[$o->courier] ?? $o->courierInfo()['name']] + ($url ? ['url' => $url] : []);
    }

    /** Orderia tak beritahu pembeli tentang hal ni, jadi biar Shopify yang email. Seorang pembeli dapat satu berita sahaja. */
    private static function quiet(Order $o, string $kind): bool
    {
        return BuyerDesk::ways($o, Team::findOrFail($o->team_id), $kind) === [];
    }

    // ---------- masalah ----------

    /** @return array<string,array{0:string,1:string}> kod => [tajuk, ayat] */
    public static function problems(string $m): array
    {
        return [
            'cancelled' => [__('Cancelled in :m', ['m' => $m]), __('Do not send this parcel. Cancel the courier booking, then cancel the order here.')],
            'changed' => [__('Changed in :m', ['m' => $m]), __('The items or address changed there after work on this order started. Compare both before you send it.')],
            'sent' => [__('Already shipped in :m', ['m' => $m]), __('Someone marked it as shipped there, but it is still waiting here.')],
            'send' => [__(':m was not updated', ['m' => $m]), __('Try again, or change it there yourself.')],
        ];
    }

    /** Hantar semula sekarang, supaya staf nampak jawapannya terus. */
    public static function again(StoreOrder $x): ?string
    {
        $x->update(['due_at' => now(), 'tries' => 0]);
        self::send($x->id);
        $x->refresh();

        return $x->problem === 'send' || $x->error ? $x->error : null;
    }

    /** Staf dah tengok. */
    public static function done(StoreOrder $x): void
    {
        $x->update(['problem' => null, 'error' => null]);
    }

    /** Kedai baru disambung semula, jadi yang tersangkut boleh cuba lagi. */
    public static function resume(MarketShop $s): void
    {
        StoreOrder::where('market_shop_id', $s->id)->where(fn ($q) => $q->where('problem', 'send')->orWhereNotNull('due_at'))->update(['due_at' => now(), 'tries' => 0]);
    }

    // ---------- data pembeli ----------

    /**
     * Shopify minta maklumat pembeli dibuang. Order yang belum selesai tunggu dulu, sebab parcelnya masih perlu alamat.
     *
     * @param  array<int,string>|null  $refs  kosong bermaksud semua order kedai ni
     */
    public static function forget(MarketShop $s, ?array $refs): void
    {
        StoreOrder::where('market_shop_id', $s->id)->when($refs !== null, fn ($q) => $q->whereIn('ref', $refs))->update(['forget' => true]);
        self::wipe();
    }

    /** Semua syarikat, untuk order yang baru selesai. */
    public static function tidy(): void
    {
        $tenant = app(Tenant::class);
        $was = $tenant->id;
        foreach (StoreOrder::withoutGlobalScope('team')->where('forget', true)->distinct()->pluck('team_id') as $id) {
            $tenant->id = $id;
            self::wipe();
        }
        $tenant->id = $was;
    }

    public static function wipe(): void
    {
        StoreOrder::where('forget', true)->whereHas('order', fn ($q) => $q->whereNotIn('status', ['new', 'processing', 'ready', 'shipped']))->with('order')->chunkById(200, function ($all) {
            foreach ($all as $x) {
                $o = $x->order;
                $c = $o->customer_id;
                Message::where('order_id', $o->id)->delete();
                // Jumlah jualan kekal, sebab akaun kedai masih perlukannya.
                $o->update(['name' => __('Buyer removed'), 'phone' => '', 'email' => null, 'address' => null, 'postcode' => null, 'city' => null, 'note' => null, 'customer_id' => null]);
                $x->update(['forget' => false, 'seen' => []]);
                $c && ! Order::where('customer_id', $c)->exists() && ! PastOrder::where('customer_id', $c)->exists() && Customer::whereKey($c)->delete();
            }
        });
    }

    /** Pembeli minta salinan datanya. Kedai yang menjawab, jadi beritahu admin order mana. */
    public static function asked(MarketShop $s, array $refs): void
    {
        $n = StoreOrder::where('market_shop_id', $s->id)->whereIn('ref', $refs)->with('order')->get()->map(fn ($x) => '#'.$x->order->number)->implode(', ');
        if ($n === '' || ! Cache::add('data-'.sha1($s->id.$n), 1, 86400)) {
            return;
        }
        foreach (User::ours()->where('role', 'admin')->where('active', true)->get() as $u) {
            Nudge::note($u, __('A :m buyer asked for their data', ['m' => $s->info()['name']], $u->preferredLocale()), __('Send them what you keep about these orders within 30 days: :n', ['n' => $n], $u->preferredLocale()), route('orders'));
        }
    }
}
