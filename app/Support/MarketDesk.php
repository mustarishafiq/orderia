<?php

namespace App\Support;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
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

    private const OPEN = ['UNPAID', 'READY_TO_SHIP', 'RETRY_SHIP', 'PROCESSED', 'IN_CANCEL'];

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
        $api = new Shopee($s);
        $now = now();
        $n = 0;
        $each = function (string $field, Carbon $from, Carbon $to, ?string $status) use ($api, $s, &$n) {
            $cursor = '';
            do {
                [$sn, $cursor] = $api->orders($field, $from->timestamp, $to->timestamp, $status, $cursor);
                $n += self::load($s, $sn, $api);
            } while ($cursor !== null && $cursor !== '');
        };
        // Shopee hadkan 15 hari bagi setiap permintaan.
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
        $s->update(['synced_at' => $now]);

        return $n;
    }

    /** Ambil order tertentu, contohnya selepas berita daripada Shopee. */
    public static function fetch(MarketShop $s, array $sn): int
    {
        return self::alone($s, fn () => self::load($s, $sn, new Shopee($s)));
    }

    private static function load(MarketShop $s, array $sn, Shopee $api): int
    {
        $n = 0;
        foreach (array_chunk(array_values(array_unique($sn)), 50) as $part) {
            foreach ($api->details($part) as $d) {
                $n += (int) (self::take($s, $d) !== null);
            }
        }

        return $n;
    }

    /** Simpan atau kemas kini satu order Shopee. */
    public static function take(MarketShop $s, array $d): ?Order
    {
        $sn = (string) ($d['order_sn'] ?? '');
        $status = Str::limit((string) ($d['order_status'] ?? ''), 24, '');
        $items = self::lines($s, $d['item_list'] ?? []);
        if ($sn === '' || $status === '') {
            return null;
        }
        $o = Order::where('market_shop_id', $s->id)->where('ext', $sn)->first();
        $made = Carbon::createFromTimestamp((int) ($d['create_time'] ?? time()), config('app.timezone'));
        if (! $o) {
            // Order lama yang dah keluar sebelum kedai disambung tak patut kurangkan stok sekarang.
            if (! $items || $status === 'CANCELLED' || (! in_array($status, self::OPEN, true) && $made->lt($s->since ?? $s->created_at))) {
                return null;
            }
            $o = OrderDesk::take(self::fields($d, $status) + ['market_shop_id' => $s->id, 'ext' => $sn, 'channel' => $s->market, 'created_at' => $made], array_values($items), $s->team_id);
        } else {
            $old = $o->ext_status;
            OrderDesk::refresh($o, self::fields($d, $status, $o));
            $old === $status || match ($status) {
                'IN_CANCEL' => OrderDesk::log($o->id, null, 'asked', Str::limit((string) ($d['buyer_cancel_reason'] ?? ''), 200) ?: null),
                'TO_RETURN' => OrderDesk::log($o->id, null, 'askback'),
                default => null,
            };
            $items && $o->isOpen() && $status !== 'CANCELLED' && OrderDesk::resize($o, array_map(fn ($l) => $l['qty'], $items));
        }
        self::follow($o->refresh(), $s, self::text($d['cancel_reason'] ?? null, 200));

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

    private static function fields(array $d, string $status, ?Order $o = null): array
    {
        $a = $d['recipient_address'] ?? [];
        $p = $d['package_list'][0] ?? [];
        $carrier = (string) (($d['shipping_carrier'] ?? '') ?: ($p['shipping_carrier'] ?? ''));
        $word = preg_replace('/[^a-z]/', '', Str::lower($carrier));
        $phone = (string) ($a['phone'] ?? '');
        $at = fn ($k) => empty($d[$k]) ? null : Carbon::createFromTimestamp((int) $d[$k], config('app.timezone'));
        $arranged = in_array($status, ['PROCESSED', 'SHIPPED', ...self::DONE], true);

        return array_filter([
            'name' => self::text($a['name'] ?? null, 100) ?? self::text($d['buyer_username'] ?? null, 100) ?? $o?->name ?? __('Shopee buyer'),
            'phone' => str_contains($phone, '*') || $phone === '' ? (Str::limit($phone, 20, '') ?: ($o?->phone ?? '')) : Str::limit(telefon($phone), 20, ''),
            'address' => self::text($a['full_address'] ?? null, 300), 'postcode' => self::text($a['zipcode'] ?? null, 10), 'city' => self::text($a['city'] ?? null, 60), 'state' => self::text($a['state'] ?? null, 40),
            'courier' => array_find_key(config('orderia.courier_words'), fn ($w) => $word !== '' && Str::contains($word, $w)) ?? 'market',
            'ext_status' => $status, 'ext_package' => self::text($p['package_number'] ?? null, 40), 'ship_by' => $at('ship_by_date'),
            'arranged_at' => $arranged ? ($o?->arranged_at ?? now()) : null,
            'paid_at' => $status === 'UNPAID' ? null : ($o?->paid_at ?? $at('pay_time') ?? now()),
        ], fn ($v) => $v !== null) + ($status === 'UNPAID' ? ['paid_at' => null] : []) + ($o ? [] : ['note' => self::text($d['message_to_seller'] ?? null, 500)]);
    }

    private static function text(mixed $v, int $max): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : Str::limit($v, $max - 3);
    }

    /** Baris order, dikumpul ikut iklan. Barang promosi boleh muncul dua kali dengan harga berbeza. */
    private static function lines(MarketShop $s, array $items): array
    {
        $by = [];
        foreach ($items as $i) {
            $qty = max(0, (int) ($i['active_qty'] ?? $i['model_quantity_purchased'] ?? 0));
            if (empty($i['item_id'])) {
                continue;
            }
            $price = sen(($i['model_discounted_price'] ?? 0) ?: ($i['model_original_price'] ?? 0));
            $k = $i['item_id'].'-'.($i['model_id'] ?? 0);
            $by[$k] ??= ['i' => $i, 'qty' => 0, 'rm' => 0];
            $by[$k]['qty'] += $qty;
            $by[$k]['rm'] += $qty * $price;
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
        $l = Listing::firstOrNew(['market_shop_id' => $s->id, 'item_id' => (int) $i['item_id'], 'model_id' => (int) ($i['model_id'] ?? 0)]);
        if (! $l->exists) {
            $sku = self::text($i['model_sku'] ?? null, 100) ?? self::text($i['item_sku'] ?? null, 100);
            $l->fill(['name' => self::text($i['item_name'] ?? null, 255) ?? '-', 'variant' => self::text($i['model_name'] ?? null, 150), 'sku' => $sku, 'photo' => self::photo($i['image_info']['image_url'] ?? null),
                'price' => sen($i['model_original_price'] ?? 0), 'grams' => (int) round((float) ($i['weight'] ?? 0) * 1000), 'product_id' => self::match($sku)])->save();
        }

        return $l;
    }

    /** Padan sendiri bila SKU betul-betul sama. */
    private static function match(?string $sku): ?int
    {
        return $sku ? Product::where('sku', Str::upper(Str::squish($sku)))->value('id') : null;
    }

    private static function photo(mixed $u): ?string
    {
        return is_string($u) && strlen($u) <= 500 && str_starts_with($u, 'https://') && ! preg_match('/["\'()\s]/', $u) ? $u : null;
    }

    /** Senarai iklan, variasi, harga dan stok. */
    private static function listings(MarketShop $s): void
    {
        $api = new Shopee($s);
        $seen = [];
        foreach (['NORMAL', 'UNLIST'] as $status) {
            $at = 0;
            do {
                [$ids, $at] = $api->items($at, $status);
                foreach (array_chunk($ids, 50) as $part) {
                    array_push($seen, ...self::keep($s, $api, $part));
                }
            } while ($at !== null);
        }
        $gone = $s->listings()->where('live', true)->pluck('id')->diff($seen);
        foreach ($gone->chunk(500) as $part) {
            Listing::whereIn('id', $part)->update(['live' => false]);
        }
        $s->update(['listed_at' => now()]);
    }

    /** @return array<int,int> id iklan yang disimpan */
    private static function keep(MarketShop $s, Shopee $api, array $ids): array
    {
        $info = collect($api->itemInfo($ids))->reject(fn ($i) => $i['is_fulfillment_by_shopee'] ?? false)->keyBy('item_id');
        $models = $api->models($info->where('has_model', true)->map(fn ($i) => ['item_id' => $i['item_id']])->all());
        $old = $s->listings()->whereIn('item_id', $info->keys())->get()->keyBy(fn ($l) => "$l->item_id-$l->model_id");
        $done = [];
        foreach ($info as $id => $i) {
            if (is_string($got = $models[$id] ?? null)) {
                throw new MarketError($got);
            }
            $photo = $i['image']['image_url_list'][0] ?? null;
            $rows = $got === null ? [$i + ['model_id' => 0, 'model_sku' => $i['item_sku'] ?? null]] : collect($got['model'] ?? [])->reject(fn ($m) => $m['is_fulfillment_by_shopee'] ?? false);
            foreach ($rows as $m) {
                $opt = collect($m['tier_index'] ?? [])->map(fn ($n, $t) => $got['tier_variation'][$t]['option_list'][$n] ?? []);
                $sku = self::text($m['model_sku'] ?? null, 100) ?? self::text($i['item_sku'] ?? null, 100);
                $l = $old["$id-{$m['model_id']}"] ?? new Listing(['market_shop_id' => $s->id, 'item_id' => $id, 'model_id' => $m['model_id']]);
                $l->fill(['name' => self::text($i['item_name'] ?? null, 255) ?? '-', 'variant' => self::text($opt->pluck('option')->implode(', '), 150), 'sku' => $sku, 'photo' => self::photo($opt->pluck('image.image_url')->filter()->first() ?? $photo),
                    'price' => sen($m['price_info'][0]['original_price'] ?? 0), 'stock' => max(0, (int) ($m['stock_info_v2']['summary_info']['total_available_stock'] ?? 0)),
                    'grams' => (int) round((float) (($m['weight'] ?? 0) ?: ($i['weight'] ?? 0)) * 1000), 'live' => true]);
                $new = ! $l->product_id && $l->product_id = self::match($sku);
                $l->save();
                $new && self::released($l, $s);
                $done[] = $l->id;
            }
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
        Order::whereIn('id', $ids)->get()->each(fn ($o) => self::follow($o, $s));

        return count($ids);
    }

    /** Hantar stok sebenar untuk iklan yang berbeza. */
    private static function stock(MarketShop $s): int
    {
        $n = 0;
        $rows = $s->listings()->stale()->with('product')->orderBy('id')->limit(2000)->get();
        // Satu iklan satu permintaan, paling banyak 50 variasi.
        $sets = $rows->groupBy('item_id')->flatMap(fn ($g) => $g->chunk(50))->values();
        $got = (new Shopee($s))->stock($sets->map(fn ($g) => ['item_id' => $g->first()->item_id, 'stock' => $g->mapWithKeys(fn ($l) => [$l->model_id => max(0, $l->product->free())])->all()])->all());
        foreach ($sets as $k => $g) {
            $r = $got[$k];
            $bad = is_array($r) ? collect($r['failure_list'] ?? [])->pluck('failed_reason', 'model_id') : null;
            foreach ($g as $l) {
                $why = $bad === null ? $r : ($bad[$l->model_id] ?? null);
                $l->update($why ? ['error' => Str::limit($why, 290)] : ['stock' => max(0, $l->product->free()), 'error' => null]);
                $n += (int) ! $why;
            }
        }

        return $n;
    }

    /** Nombor tracking selalunya keluar beberapa minit selepas penghantaran diatur. */
    private static function tracking(MarketShop $s): void
    {
        $wait = Order::where('market_shop_id', $s->id)->whereNotNull('arranged_at')->whereNull('tracking')->whereIn('status', ['new', 'processing', 'ready', 'shipped'])->latest('id')->limit(200)->get()->keyBy('id');
        foreach ((new Shopee($s))->tracking($wait->map(self::ref(...))->all()) as $id => $r) {
            if (is_array($r) && $t = self::text($r['tracking_number'] ?? null, 60)) {
                $wait[$id]->update(['tracking' => $t]);
            }
        }
    }

    /** Caj sebenar marketplace, selepas order selesai. */
    private static function fees(MarketShop $s): void
    {
        $api = new Shopee($s);
        $all = Order::where('market_shop_id', $s->id)->where('ext_status', 'COMPLETED')->where('status', 'done')->whereNull('market_fee')->withSum(['returns as back' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'refund')->latest('id')->limit(200)->get();
        foreach ($all->chunk(20) as $part) {
            $paid = $api->payouts($part->pluck('ext')->values()->all());
            foreach ($part as $o) {
                isset($paid[$o->ext]) && Order::whereKey($o->id)->update(['market_fee' => $o->total - (int) $o->back - $paid[$o->ext]]);
            }
        }
    }

    private static function ref(Order $o): array
    {
        return array_filter(['order_sn' => $o->ext, 'package_number' => $o->ext_package]);
    }

    /**
     * Cara setiap order boleh diserah: courier datang ambil, atau hantar sendiri ke cawangan.
     *
     * @return array<int,array{pickup:?array{address:int,slots:array<string,string>},drop:bool,why:?string}>
     */
    public static function ways(Collection $orders): array
    {
        $key = fn (Order $o) => "cara-$o->id";
        $out = $orders->mapWithKeys(fn ($o) => [$o->id => Cache::get($key($o))])->filter()->all();
        foreach ($orders->reject(fn ($o) => isset($out[$o->id]))->groupBy('market_shop_id') as $part) {
            $part = $part->keyBy('id');
            foreach ((new Shopee($part->first()->shop ?? throw new MarketError(__('This shop is no longer connected.'))))->shipOptions($part->map(self::ref(...))->all()) as $id => $r) {
                $out[$id] = self::way($r);
                $out[$id]['why'] || Cache::put($key($part[$id]), $out[$id], 600);
            }
        }

        return $out;
    }

    private static function way(array|string $r): array
    {
        if (is_string($r)) {
            return ['pickup' => null, 'drop' => false, 'why' => $r];
        }
        $need = $r['info_needed'] ?? [];
        $list = $r['pickup']['address_list'] ?? [];
        $a = collect($list)->first(fn ($x) => in_array('pickup_address', $x['address_flag'] ?? [], true)) ?? $list[0] ?? null;
        $pickup = null;
        if (isset($need['pickup']) && $a && ! array_diff($need['pickup'], ['address_id', 'pickup_time_id'])) {
            $slots = [];
            foreach ($a['time_slot_list'] ?? [] as $t) {
                $day = Carbon::createFromTimestamp((int) ($t['date'] ?? 0), config('app.timezone'))->toDateString();
                if (! isset($slots[$day]) || in_array('recommended', $t['flags'] ?? [], true)) {
                    $slots[$day] = (string) $t['pickup_time_id'];
                }
            }
            $pickup = ['address' => (int) $a['address_id'], 'slots' => $slots];
        }
        // Sesetengah courier minta pilih cawangan atau nombor tracking sendiri. Itu masih perlu dibuat di Seller Centre.
        $drop = isset($need['dropoff']) && ! $need['dropoff'];

        return ['pickup' => $pickup, 'drop' => $drop, 'why' => $pickup || $drop ? null : __('Arrange this one in Shopee Seller Centre.')];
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
            } elseif ($how === 'drop') {
                $w['drop'] ? $send[$o->id] = ['dropoff' => (object) []] : $bad[$o->id] = __('This courier only collects. Choose pickup.');
            } elseif (! $w['pickup']) {
                $bad[$o->id] = __('This courier does not collect. Choose drop off.');
            } elseif ($w['pickup']['slots'] && ! isset($w['pickup']['slots'][$day])) {
                $bad[$o->id] = __('No pickup on this date. Choose another one.');
            } else {
                $send[$o->id] = ['pickup' => array_filter(['address_id' => $w['pickup']['address'], 'pickup_time_id' => $w['pickup']['slots'][$day] ?? null])];
            }
        }
        foreach ($orders->whereIn('id', array_keys($send))->groupBy('market_shop_id') as $part) {
            $part = $part->keyBy('id');
            $s = $part->first()->shop;
            foreach ((new Shopee($s))->ship($part->map(fn ($o) => self::ref($o) + $send[$o->id])->all()) as $id => $r) {
                Cache::forget("cara-$id");
                if (is_string($r)) {
                    // Kalau jawapan hilang tapi Shopee dah terima, pusingan seterusnya akan betulkan status order ni.
                    $bad[$id] = $r;

                    continue;
                }
                Order::whereKey($id)->whereIn('ext_status', ['READY_TO_SHIP', 'RETRY_SHIP'])->update(['ext_status' => 'PROCESSED', 'arranged_at' => now()]);
                OrderDesk::log($id, $by, 'arranged', $how === 'drop' ? __('Drop off') : ($day ? __('Pickup on :d', ['d' => tarikh(Carbon::parse($day))]) : __('Pickup')));
            }
            self::tracking($s);
        }

        return $bad;
    }

    /** @return array{0:array<int,string>,1:array<int,string>} fail PDF, dan nombor order yang gagal */
    public static function labels(Collection $orders): array
    {
        $files = $bad = [];
        // Shopee hanya terima satu courier dan 50 order bagi setiap fail.
        foreach ($orders->loadMissing('shop')->groupBy(fn ($o) => "$o->market_shop_id-$o->courier")->flatMap(fn ($g) => $g->chunk(50)) as $part) {
            try {
                $s = $part->first()->shop ?? throw new MarketError(__('This shop is no longer connected.'));
                [$got, $miss] = (new Shopee($s))->labels($part->map(fn ($o) => ['order_sn' => $o->ext, 'package_number' => $o->ext_package, 'tracking' => $o->tracking])->values()->all());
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

    /** Batal daripada pihak penjual. Shopee mesti setuju dulu. */
    public static function cancel(Order $o, string $why, User $by): void
    {
        $s = $o->shop ?? throw new MarketError(__('This shop is no longer connected.'));
        $o->isOpen() || throw new MarketError(__('This order has already left the shop, so it cannot be cancelled.'));
        $items = Listing::whereIn('id', $o->items()->pluck('listing_id'))->get()->map(fn ($l) => ['item_id' => $l->item_id, 'model_id' => $l->model_id])->all();
        (new Shopee($s))->cancel($o->ext, $why, $items);
        $o->update(['ext_status' => 'CANCELLED']);
        OrderDesk::cancel($o, $by, self::reasons()[$why]);
    }

    public static function reasons(): array
    {
        return ['OUT_OF_STOCK' => __('Out of stock'), 'CUSTOMER_REQUEST' => __('The buyer asked for it'), 'UNDELIVERABLE_AREA' => __('Cannot deliver to this area')];
    }

    /** Jawab permintaan batal daripada pembeli. */
    public static function answer(Order $o, bool $yes, User $by): void
    {
        $s = $o->shop ?? throw new MarketError(__('This shop is no longer connected.'));
        (new Shopee($s))->answerCancel($o->ext, $yes);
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
        $s->update(['claim' => null, 'access_token' => null, 'refresh_token' => null, 'expires_at' => null, 'push_stock' => false, 'error' => null]);
    }

    private static function person(MarketShop $s): ?User
    {
        return $s->user ?? User::where('team_id', $s->team_id)->where('role', 'admin')->where('active', true)->first();
    }
}
