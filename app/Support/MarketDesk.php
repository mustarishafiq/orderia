<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use App\Support\Market\Client;
use App\Support\Market\MarketError;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Order, iklan dan stok antara Orderia dengan kedai marketplace.
 *
 * Marketplace ialah sumber sebenar untuk status order. Orderia ialah sumber sebenar untuk stok. Setiap pusingan ambil
 * order dulu, baru hantar stok, supaya unit yang baru dijual tak ditawarkan semula.
 */
class MarketDesk
{
    /** Had satu kali atur penghantaran. Setiap order perlukan dua permintaan. */
    public const MAX = 100;

    private const OPEN = ['UNPAID', 'ON_HOLD', 'READY_TO_SHIP', 'RETRY_SHIP', 'PROCESSED', 'IN_CANCEL'];

    private const DONE = ['TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN'];

    /** Pusingan penuh untuk satu kedai. */
    public static function sync(MarketShop $s, bool $listings = false): int
    {
        return self::alone($s, function () use ($s, $listings) {
            try {
                if ($listings || ! $s->listed_at || $s->listed_at->lt(now()->subHours(6))) {
                    self::listings($s);
                }
                $n = self::orders($s);
                self::tracking($s);
                self::fees($s);
                $s->push_stock && self::stock($s);
            } catch (MarketError $e) {
                $s->update(['error' => Str::limit($e->getMessage(), 290)]);
                throw $e;
            }
            $s->error === null || $s->update(['error' => null]);

            return $n;
        });
    }

    /** Dua pusingan serentak boleh baca order yang sama sebelum disimpan. */
    private static function alone(MarketShop $s, callable $do): mixed
    {
        try {
            return Cache::lock("market-$s->id", 600)->block(15, $do);
        } catch (LockTimeoutException) {
            throw new MarketError(__('This shop is already syncing. Try again in a minute.'));
        }
    }

    /** Order yang berubah sejak pusingan lepas. Kali pertama, hanya order yang masih terbuka. */
    private static function orders(MarketShop $s): int
    {
        $api = $s->api();
        $now = now();
        $n = 0;
        $each = function (string $field, Carbon $from, Carbon $to, ?string $status) use ($api, $s, &$n) {
            $cursor = '';
            do {
                [$sn, $cursor] = $api->orders($field, $from->timestamp, $to->timestamp, $status, $cursor);
                $n += self::load($s, $sn, $api);
            } while ($cursor !== null && $cursor !== '');
        };
        // Marketplace hadkan tempoh bagi setiap permintaan, Shopee paling pendek dengan 15 hari.
        if (! $s->synced_at) {
            foreach (self::OPEN as $status) {
                $each('create_time', $now->copy()->subDays(14), $now, $status);
            }
        } else {
            for ($a = $s->synced_at->copy()->subMinutes(10); $a->lt($now); $a = $b) {
                $b = $a->copy()->addDays(14)->min($now);
                $each('update_time', $a, $b, null);
            }
        }
        // Masa tunggu yang tamat dan permintaan batal tak semestinya mengubah tarikh kemas kini order.
        if (($ask = $api->asking()) !== null) {
            $mine = Order::where('market_shop_id', $s->id)->whereIn('ext_status', ['ON_HOLD', 'IN_CANCEL'])->whereIn('status', ['new', 'processing', 'ready'])->pluck('ext_status', 'ext');
            $n += self::load($s, [...$mine->filter(fn ($e, $sn) => $e === 'ON_HOLD' || ! in_array((string) $sn, $ask, true))->keys()->map(strval(...)), ...array_filter($ask, fn ($sn) => ($mine[$sn] ?? '') !== 'IN_CANCEL')], $api);
        }
        $s->update(['synced_at' => $now]);

        return $n;
    }

    /** Ambil order tertentu, contohnya selepas berita daripada marketplace. */
    public static function fetch(MarketShop $s, array $sn): int
    {
        return self::alone($s, fn () => self::load($s, $sn, $s->api()));
    }

    private static function load(MarketShop $s, array $sn, Client $api): int
    {
        $n = 0;
        foreach (array_chunk(array_values(array_unique($sn)), 50) as $part) {
            foreach ($api->details($part) as $d) {
                $n += (int) (($api::OWN ? StoreDesk::take($s, $d) : self::take($s, $d)) !== null);
            }
        }

        return $n;
    }

    /** Simpan atau kemas kini satu order. Bentuk $d ada dalam Shopee::order(), TikTok::order() dan Lazada::order(). */
    public static function take(MarketShop $s, array $d): ?Order
    {
        $sn = $d['sn'];
        $status = Str::limit($d['status'], 24, '');
        $items = self::lines($s, $d['items']);
        if ($sn === '' || $status === '') {
            return null;
        }
        $o = Order::where('market_shop_id', $s->id)->where('ext', $sn)->first();
        $made = Carbon::createFromTimestamp($d['at'] ?: time(), config('app.timezone'));
        if (! $o) {
            // Order lama yang dah keluar sebelum kedai disambung tak patut kurangkan stok sekarang.
            if (! $items || $status === 'CANCELLED' || (! in_array($status, self::OPEN, true) && $made->lt($s->since ?? $s->created_at))) {
                return null;
            }
            $o = OrderDesk::take(self::fields($s, $d, $status) + ['market_shop_id' => $s->id, 'warehouse_id' => $s->warehouse_id, 'ext' => $sn, 'channel' => $s->market, 'created_at' => $made], array_values($items), $s->team_id);
        } else {
            $old = $o->ext_status;
            OrderDesk::refresh($o, self::fields($s, $d, $status, $o));
            $old === $status || match ($status) {
                'IN_CANCEL' => OrderDesk::log($o->id, null, 'asked', Str::limit((string) $d['asked'], 200) ?: null),
                'TO_RETURN' => OrderDesk::log($o->id, null, 'askback'),
                default => null,
            };
            $items && $o->isOpen() && $status !== 'CANCELLED' && OrderDesk::resize($o, array_map(fn ($l) => $l['qty'], $items));
        }
        self::follow($o->refresh(), $s, self::text($d['why'], 200));

        return $o->refresh();
    }

    /** Gerakkan order Orderia supaya sepadan dengan marketplace. */
    public static function follow(Order $o, MarketShop $s, ?string $why = null): void
    {
        $e = $o->ext_status;
        if ($e === 'CANCELLED') {
            if ($o->isOpen()) {
                OrderDesk::cancel($o, null, $why);
            } elseif ($o->status === 'shipped' && ($by = self::person($s)) && ! OrderReturn::where('order_id', $o->id)->where('status', '!=', 'cancelled')->exists()) {
                // Parcel dah keluar tapi tak sampai, jadi ia sedang balik.
                ReturnDesk::open($o->load('items'), ['token' => null, 'reason' => 'undelivered', 'parcel' => true, 'refund' => 0, 'tracking' => $o->tracking, 'note' => $why], array_filter(ReturnDesk::left($o)), $by);
            }

            return;
        }
        $out = $e === 'SHIPPED' || in_array($e, self::DONE, true);
        foreach ($out ? ['new', 'processing', 'ready'] : [] as $from) {
            OrderDesk::advance([$o->id], $from, null);
        }
        in_array($e, self::DONE, true) && OrderDesk::advance([$o->id], 'shipped', null);
    }

    private static function fields(MarketShop $s, array $d, string $status, ?Order $o = null): array
    {
        $word = preg_replace('/[^a-z]/', '', Str::lower((string) $d['carrier']));
        $phone = (string) $d['phone'];
        $at = fn ($k) => empty($d[$k]) ? null : Carbon::createFromTimestamp((int) $d[$k], config('app.timezone'));
        $arranged = in_array($status, ['PROCESSED', 'SHIPPED', ...self::DONE], true);

        return array_filter([
            'name' => self::text($d['name'], 100) ?? $o?->name ?? __(':m buyer', ['m' => $s->info()['name']]),
            'phone' => str_contains($phone, '*') || $phone === '' ? (Str::limit($phone, 20, '') ?: ($o?->phone ?? '')) : Str::limit(telefon($phone), 20, ''),
            'address' => self::text($d['address'], 300), 'postcode' => self::text($d['postcode'], 10), 'city' => self::text($d['city'], 60), 'state' => self::text($d['state'], 40),
            'courier' => array_find_key(config('orderia.courier_words'), fn ($w) => $word !== '' && Str::contains($word, $w)) ?? 'market',
            'ext_buyer' => self::text($d['buyer'] ?? null, 40), 'ext_status' => $status, 'ext_package' => self::text($d['package'], 40), 'ship_by' => $at('due'),
            'arranged_at' => $arranged ? ($o?->arranged_at ?? now()) : null,
            'paid_at' => $status === 'UNPAID' ? null : ($o?->paid_at ?? $at('paid') ?? now()),
        ], fn ($v) => $v !== null) + ($status === 'UNPAID' ? ['paid_at' => null] : []) + ($d['package'] === '' ? ['ext_package' => null] : []) + ($o ? [] : ['note' => self::text($d['note'], 500)]);
    }

    public static function text(mixed $v, int $max): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : Str::limit($v, $max - 3);
    }

    /** Baris order, dikumpul ikut iklan. Barang promosi boleh muncul dua kali dengan harga berbeza. */
    public static function lines(MarketShop $s, array $items): array
    {
        $by = [];
        foreach ($items as $i) {
            if (empty($i['item_id'])) {
                continue;
            }
            $k = "{$i['item_id']}-{$i['model_id']}";
            $by[$k] ??= ['i' => $i, 'qty' => 0, 'rm' => 0];
            $by[$k]['qty'] += $i['qty'];
            $by[$k]['rm'] += $i['qty'] * $i['paid'];
        }
        $out = [];
        foreach ($by as $x) {
            $l = self::listing($s, $x['i']);
            $out[$l->id] = ['listing_id' => $l->id, 'product_id' => $l->product_id, 'name' => Str::limit($l->name, 117), 'variant' => $l->variant ? Str::limit($l->variant, 57) : null,
                'sku' => Str::limit((string) $l->sku, 57), 'price' => $x['qty'] ? (int) round($x['rm'] / $x['qty']) : 0, 'qty' => $x['qty']];
        }

        return $out;
    }

    private static function listing(MarketShop $s, array $i): Listing
    {
        $l = Listing::firstOrNew(['market_shop_id' => $s->id, 'item_id' => (int) $i['item_id'], 'model_id' => (int) $i['model_id']]);
        if (! $l->exists) {
            $l->fill(self::shape($i) + ['product_id' => self::match($i['sku']), 'live' => empty($i['loose'])])->save();
        }

        return $l;
    }

    private static function shape(array $i): array
    {
        return ['name' => self::text($i['name'], 255) ?? '-', 'variant' => self::text($i['variant'], 150), 'sku' => self::text($i['sku'], 100), 'photo' => self::photo($i['photo']), 'price' => $i['price'], 'grams' => $i['grams']];
    }

    /** Padan sendiri bila SKU betul-betul sama. */
    private static function match(mixed $sku): ?int
    {
        return ($sku = self::text($sku, 100)) ? Product::where('sku', Str::upper(Str::squish($sku)))->value('id') : null;
    }

    private static function photo(mixed $u): ?string
    {
        return is_string($u) && strlen($u) <= 500 && str_starts_with($u, 'https://') && ! preg_match('/["\'()\s]/', $u) ? $u : null;
    }

    /** Senarai iklan, variasi, harga dan stok. */
    private static function listings(MarketShop $s): void
    {
        $api = $s->api();
        $s->own() && $api->refreshPlaces();
        $seen = [];
        $at = '';
        do {
            [$ids, $at] = $api->items($at);
            foreach (array_chunk($ids, 50) as $part) {
                array_push($seen, ...self::keep($s, $api->products($part)));
            }
        } while ($at !== null);
        $gone = $s->listings()->where('live', true)->pluck('id')->diff($seen);
        foreach ($gone->chunk(500) as $part) {
            Listing::whereIn('id', $part)->update(['live' => false]);
        }
        $s->update(['listed_at' => now()]);
    }

    /** @return array<int,int> id iklan yang disimpan */
    private static function keep(MarketShop $s, array $rows): array
    {
        $old = $s->listings()->whereIn('item_id', array_unique(array_column($rows, 'item_id')))->get()->keyBy(fn ($l) => "$l->item_id-$l->model_id");
        $done = [];
        foreach ($rows as $i) {
            $l = $old["{$i['item_id']}-{$i['model_id']}"] ?? new Listing(['market_shop_id' => $s->id, 'item_id' => (int) $i['item_id'], 'model_id' => (int) $i['model_id']]);
            $l->fill(self::shape($i) + ['stock' => $i['stock'], 'warehouse' => $i['warehouse'] ?? null, 'live' => true]);
            $new = ! $l->product_id && $l->product_id = self::match($i['sku']);
            $l->save();
            $new && self::released($l, $s);
            $done[] = $l->id;
        }

        return $done;
    }

    /** Padankan iklan dengan produk, dan lepaskan order yang menunggunya. */
    public static function link(Listing $l, ?Product $p): int
    {
        $l->update(['product_id' => $p?->id, 'error' => null]);

        return $p ? self::released($l->setRelation('product', $p), $l->shop) : 0;
    }

    private static function released(Listing $l, MarketShop $s): int
    {
        $ids = OrderDesk::linked($l);
        // Marketplace mungkin dah hantar parcel tu semasa order tersangkut di sini.
        Order::whereIn('id', $ids)->get()->each(fn ($o) => $s->own() ? StoreDesk::catchUp($o) : self::follow($o, $s));

        return count($ids);
    }

    /** Hantar stok sebenar untuk iklan yang berbeza. */
    private static function stock(MarketShop $s): int
    {
        $n = 0;
        $rows = $s->listings()->stale()->with(['shop', 'product.stocks', 'product.parts.stocks'])->orderBy('id')->limit(2000)->get();
        // Satu iklan satu permintaan, paling banyak 50 variasi.
        $sets = $rows->groupBy('item_id')->flatMap(fn ($g) => $g->chunk(50))->values();
        $got = $s->api()->stock($sets->all());
        foreach ($sets as $k => $g) {
            foreach ($g as $l) {
                $why = is_string($got[$k]) ? $got[$k] : ($got[$k][$l->model_id] ?? null);
                $l->update($why ? ['error' => Str::limit($why, 290)] : ['stock' => $l->target(), 'error' => null]);
                $n += (int) ! $why;
            }
        }

        return $n;
    }

    /** Nombor tracking selalunya keluar beberapa minit selepas penghantaran diatur. */
    private static function tracking(MarketShop $s): void
    {
        $wait = Order::where('market_shop_id', $s->id)->whereNotNull('arranged_at')->whereNull('tracking')->whereIn('status', ['new', 'processing', 'ready', 'shipped'])->latest('id')->limit(200)->get()->keyBy('id');
        foreach ($wait->isEmpty() ? [] : $s->api()->tracking($wait) as $id => $t) {
            ($t = self::text($t, 60)) && $wait[$id]->update(['tracking' => $t]);
        }
    }

    /** Caj sebenar marketplace, selepas order selesai. */
    private static function fees(MarketShop $s): void
    {
        $api = $s->api();
        // Ada marketplace yang perlukan satu permintaan bagi setiap order, jadi jangan tanya setiap lima minit.
        if ($api::FEE_GAP && ! Cache::add("caj-$s->id", 1, $api::FEE_GAP)) {
            return;
        }
        $all = Order::where('market_shop_id', $s->id)->where('ext_status', 'COMPLETED')->where('status', 'done')->whereNull('market_fee')->withSum(['returns as back' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'refund')
            // Bergilir. Kalau hanya yang terbaru ditanya, order lama yang dah dibayar tak pernah sampai gilirannya.
            ->orderByRaw('case when fee_asked_at is null then 0 else 1 end')->orderBy('fee_asked_at')->orderByDesc('id')->limit(200)->get();
        foreach ($all->chunk(20) as $part) {
            Order::whereIn('id', $part->pluck('id'))->toBase()->update(['fee_asked_at' => now()]);
            $paid = $api->payouts($part->pluck('ext')->values()->all());
            foreach ($part as $o) {
                isset($paid[$o->ext]) && Order::whereKey($o->id)->update(['market_fee' => $o->total - (int) $o->back - $paid[$o->ext]]);
            }
        }
    }

    /** Cara setiap order boleh diserah: courier datang ambil, atau hantar sendiri ke cawangan. Lihat Client::ways(). */
    public static function ways(Collection $orders): array
    {
        $key = fn (Order $o) => "cara-$o->id";
        $out = $orders->mapWithKeys(fn ($o) => [$o->id => Cache::get($key($o))])->filter()->all();
        foreach ($orders->reject(fn ($o) => isset($out[$o->id]))->groupBy('market_shop_id') as $part) {
            $part = $part->keyBy('id');
            foreach (Client::for($part->first()->shop)->ways($part) as $id => $w) {
                $out[$id] = $w;
                $w['why'] || Cache::put($key($part[$id]), $w, 600);
            }
        }

        return $out;
    }

    /** @return array<int,string> id order => sebab gagal. Yang lain berjaya. */
    public static function arrange(Collection $orders, string $how, ?string $day, User $by): array
    {
        $ways = self::ways($orders);
        $bad = $send = [];
        foreach ($orders as $o) {
            $w = $ways[$o->id];
            if ($w['why']) {
                $bad[$o->id] = $w['why'];
            } elseif ($how === 'drop' || (! $w['pickup'] && $w['fixed'])) {
                // Bila marketplace yang tentukan cara, pilihan di sini tak patut menghalang order.
                $go = $w['drop'] ?: ($w['fixed'] ? reset($w['pickup']['slots']) : false);
                $go ? $send[$o->id] = $go : $bad[$o->id] = __('This courier only collects. Choose pickup.');
            } elseif (! $w['pickup']) {
                $bad[$o->id] = __('This courier does not collect. Choose drop off.');
            } elseif (! $w['fixed'] && $w['pickup']['slots'] && ! isset($w['pickup']['slots'][$day])) {
                $bad[$o->id] = __('No pickup on this date. Choose another one.');
            } else {
                $send[$o->id] = $w['pickup']['slots'][$day] ?? $w['pickup']['any'] ?? reset($w['pickup']['slots']);
            }
        }
        foreach ($orders->whereIn('id', array_keys($send))->groupBy('market_shop_id') as $part) {
            $part = $part->keyBy('id');
            $s = $part->first()->shop;
            foreach ($s->api()->ship($part, $send) as $id => $r) {
                Cache::forget("cara-$id");
                if ($r !== null) {
                    // Kalau jawapan hilang tapi marketplace dah terima, pusingan seterusnya akan betulkan status order ni.
                    $bad[$id] = $r;

                    continue;
                }
                Order::whereKey($id)->whereIn('ext_status', ['READY_TO_SHIP', 'RETRY_SHIP'])->update(['ext_status' => 'PROCESSED', 'arranged_at' => now()]);
                OrderDesk::log($id, $by, 'arranged', $ways[$id]['fixed'] ? null : ($how === 'drop' ? __('Drop off') : ($day ? __('Pickup on :d', ['d' => tarikh(Carbon::parse($day))]) : __('Pickup'))));
            }
            self::tracking($s);
        }

        return $bad;
    }

    /** @return array{0:array<int,string>,1:array<int,string>} fail PDF, dan nombor order yang gagal */
    public static function labels(Collection $orders): array
    {
        $files = $bad = [];
        foreach ($orders->loadMissing('shop')->groupBy('market_shop_id') as $part) {
            try {
                [$got, $miss] = Client::for($part->first()->shop)->labels($part);
                array_push($files, ...$got);
                $fail = $part->whereIn('ext', $miss);
            } catch (MarketError $e) {
                report($e);
                $fail = $part;
            }
            array_push($bad, ...$fail->map(fn ($o) => "#$o->number ($o->tracking)"));
        }

        return [$files, $bad];
    }

    /** Batal daripada pihak penjual. Marketplace mesti setuju dulu. */
    public static function cancel(Order $o, string $why, User $by): void
    {
        $api = Client::for($o->shop);
        $o->isOpen() || throw new MarketError(__('This order has already left the shop, so it cannot be cancelled.'));
        $say = $api::reasons($o)[$why];
        $api->cancel($o, $why, Listing::whereIn('id', $o->items()->pluck('listing_id'))->get());
        $o->update(['ext_status' => 'CANCELLED']);
        OrderDesk::cancel($o, $by, $say);
    }

    /** Sebab batal yang marketplace order ni terima. */
    public static function reasons(Order $o): array
    {
        return Client::ALL[$o->channel]::reasons($o);
    }

    /** Jawab permintaan batal daripada pembeli. */
    public static function answer(Order $o, bool $yes, User $by): void
    {
        Client::for($o->shop)->answerCancel($o, $yes);
        if ($yes) {
            $o->update(['ext_status' => 'CANCELLED']);
            OrderDesk::cancel($o, $by, __('The buyer asked for it'));

            return;
        }
        $o->update(['ext_status' => $o->arranged_at ? 'PROCESSED' : 'READY_TO_SHIP']);
        OrderDesk::log($o->id, $by, 'refused');
    }

    /** Putuskan sambungan. Order dan padanan kekal. */
    public static function off(MarketShop $s): void
    {
        $s->update(['claim' => null, 'access_token' => null, 'refresh_token' => null, 'cipher' => null, 'expires_at' => null, 'relogin_at' => null, 'push_stock' => false, 'error' => null]);
    }

    private static function person(MarketShop $s): ?User
    {
        return $s->user ?? User::where('team_id', $s->team_id)->where('role', 'admin')->where('active', true)->first();
    }
}
