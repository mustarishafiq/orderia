<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderPart;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Team;
use App\Models\TillShift;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan order dan stok melalui kelas ni.
 *
 * Stok ditempah (reserved) sebaik order dibuat, dan hanya keluar dari rak (on_hand)
 * bila parcel diserah kepada courier. Kunci diambil ikut susunan sama setiap kali,
 * order dulu kemudian produk ikut id, supaya dua orang yang kerja serentak tak tersangkut.
 * Satu order keluar dari satu gudang sahaja, jadi satu parcel satu tempat ambil.
 */
class OrderDesk
{
    private const CHUNK = 200;

    /** Langkah order => berita kepada pembeli. */
    private const NEWS = ['ready' => 'pickup', 'shipped' => 'shipped', 'done' => 'delivered'];

    /**
     * $by kosong bermaksud pembeli sendiri yang order di kedai online. Masa tu barang mesti cukup,
     * dan jumlah tak boleh lebih daripada yang dia nampak. Dengan $d['api'], order dah pun berlaku di
     * sistem lain, jadi ia tetap diterima dan menunggu stok kalau tak cukup.
     *
     * @param  array<int,int>  $qty  id produk => bilangan
     */
    public static function create(array $d, array $qty, ?User $by): Order
    {
        $api = $d['api'] ?? null;
        $old = fn () => empty($d['token']) ? null : Order::where('token', $d['token'])->first();

        return $old() ?? DB::transaction(function () use ($d, $qty, $by, $old, $api) {
            $team = Team::lockForUpdate()->find($by?->team_id ?? app(Tenant::class)->id);
            if ($o = $old()) {
                return $o;
            }
            $products = self::goods($qty);
            // Harga yang laman web kedai dah kenakan kepada pembeli mengatasi harga di sini.
            $steps = array_map(fn ($rm) => [[1, $rm, null, null]], $d['prices'] ?? []) + PriceDesk::steps($products);
            $sub = PriceDesk::sub($steps, $qty);
            $k = PriceDesk::coupon($d['coupon'] ?? null, $sub, $d['phone']);
            $off = $k?->off($sub) ?? 0;
            $auto = $d['courier'] === 'auto' ? AutoDesk::courier($team, ['state' => $d['state'] ?? null, 'pay' => $d['pay'], 'channel' => $d['channel'], 'send' => ! $by] + AutoDesk::goods($team, $products, $qty, $steps)) : null;
            if ($auto) {
                $d = ['courier' => $auto['courier'], 'shipping' => $d['shipping'] ?? $auto['fee']] + $d;
            }
            $less = $d['discount'] + $off;
            if ($less > $sub + $d['shipping']) {
                throw ValidationException::withMessages(['discount' => __('The discount is more than the order total.')]);
            }
            $total = $sub + $d['shipping'] - $less;
            // Diskaun dah menampung semuanya, jadi tiada apa lagi untuk dibayar atau dikutip.
            if ($total === 0) {
                $d['pay'] = 'paid';
            } elseif ($d['pay'] === 'online' && $total < PayDesk::LEAST && ! $api) {
                throw ValidationException::withMessages(['pay' => __('Online payment starts from RM1.00. Choose another way to pay.')]);
            }
            if (isset($d['expected']) && $total > $d['expected']) {
                throw ValidationException::withMessages(['expected' => __('A price or the shipping charge has changed. The total is now :rm. Check it and send again.', ['rm' => rm($total)])]);
            }
            $address = array_intersect_key($d, array_flip(['address', 'postcode', 'city', 'state']));
            $c = Customer::firstOrNew(['phone' => $d['phone']]);
            // Ejen dan pembeli tak nampak senarai pelanggan, jadi mereka juga tak boleh mengubah pelanggan yang dah ada.
            $c->exists && (! $by || $by->isAgent()) || $c->fill(['name' => $d['name']] + array_filter(['email' => $d['email'] ?? null]) + (array_filter($address) ? $address : []))->save();

            $o = Order::create($address + [
                'warehouse_id' => $d['warehouse_id'] ?? null,
                'number' => $team->next_order, 'channel' => $d['channel'], 'token' => $d['token'] ?? null,
                'customer_id' => $c->id, 'user_id' => $by?->id, 'api_key_id' => $api?->id, 'from_shop' => $d['from_shop'] ?? false, 'seller_id' => $d['seller_id'] ?? null, 'name' => $d['name'], 'phone' => $d['phone'],
                'email' => $d['email'] ?? null, 'notify' => $d['notify'] ?? true,
                'courier' => $d['courier'], 'courier_auto' => (bool) $auto, 'pay' => $d['pay'], 'paid_at' => $d['pay'] === 'paid' ? now() : null, 'pay_key' => $d['pay'] === 'online' ? PayDesk::key() : null,
                'coupon_id' => $k?->id, 'coupon' => $k?->code, 'coupon_off' => $off,
                'subtotal' => $sub, 'shipping' => $d['shipping'], 'discount' => $less,
                'total' => $total, 'note' => $d['note'] ?? null,
            ]);
            $team->increment('next_order');
            self::lines($o, $products, $qty, $steps);
            $o->seller_id && Commission::stamp($o);
            self::log($o->id, $by, $by ? 'created' : ($api ? 'api' : 'bought'), $api ? implode(', ', array_filter([$api->name, $d['ref'] ?? null])) : null);
            $auto && self::chosen($o, $auto);
            self::reserve($o) || $by || $api || self::enough($o);
            self::check($o);
            BuyerDesk::tell([$o->id], 'received');
            BasketDesk::bought($o);
            WaitDesk::bought($o);

            return $o;
        }, 3);
    }

    /**
     * Jualan di kaunter. Barang dan duit bertukar tangan sekarang, jadi order terus siap dan stok terus keluar dari tempat kaunter tu.
     *
     * @param  array{token:string,expected:int,discount:int,pay_by:string,pay_ref:?string,tendered:?int,coupon?:?string,name:?string,phone:?string,seller_id:?int}  $d
     * @param  array<int,int>  $qty  id produk => bilangan
     */
    public static function sell(TillShift $s, array $d, array $qty, User $by): Order
    {
        $old = fn () => Order::where('token', $d['token'])->first();

        return $old() ?? DB::transaction(function () use ($s, $d, $qty, $by, $old) {
            // Kunci dulu sebelum membaca apa-apa, sebab MySQL terus melihat data seperti pada bacaan pertama.
            $s = TillDesk::lock($s);
            $team = Team::lockForUpdate()->find($by->team_id);
            // Tekan dua kali: yang kedua menunggu kunci, kemudian jumpa jualan yang pertama.
            if ($o = $old()) {
                return $o;
            }
            $products = self::goods($qty);
            $steps = PriceDesk::steps($products);
            $sub = PriceDesk::sub($steps, $qty);
            $k = PriceDesk::coupon($d['coupon'] ?? null, $sub, $d['phone']);
            $off = $k?->off($sub) ?? 0;
            $total = $sub - $d['discount'] - $off;
            $no = fn (string $k, string $why) => throw ValidationException::withMessages([$k => $why]);
            $total < 0 && $no('discount', __('The discount is more than the order total.'));
            $total === $d['expected'] || $no('expected', __('A price changed while you were selling. The total is now :rm. Check it with the customer and try again.', ['rm' => rm($total)]));
            $cash = $d['pay_by'] === 'cash';
            $cash && $d['tendered'] !== null && $d['tendered'] < TillDesk::cash($total) && $no('tendered', __('The cash received is less than the total.'));
            $c = $d['phone'] ? Customer::firstOrNew(['phone' => $d['phone']]) : null;
            if ($c && (! $c->exists || $d['name'])) {
                $c->fill(['name' => $d['name'] ?: ($c->name ?? __('Walk-in customer'))])->save();
            }
            $o = Order::create([
                'warehouse_id' => $s->warehouse_id, 'till_shift_id' => $s->id, 'number' => $team->next_order, 'channel' => 'walkin', 'token' => $d['token'],
                'customer_id' => $c?->id, 'user_id' => $by->id, 'seller_id' => $d['seller_id'], 'name' => $c?->name ?? ($d['name'] ?: __('Walk-in customer')), 'phone' => (string) $d['phone'], 'email' => $c?->email,
                'courier' => 'counter', 'pay' => 'paid', 'paid_at' => now(), 'pay_by' => $d['pay_by'], 'pay_ref' => $cash ? null : $d['pay_ref'], 'tendered' => $cash ? $d['tendered'] ?? TillDesk::cash($total) : null, 'rounding' => $cash ? TillDesk::cash($total) - $total : 0,
                'coupon_id' => $k?->id, 'coupon' => $k?->code, 'coupon_off' => $off,
                'subtotal' => $sub, 'shipping' => 0, 'discount' => $d['discount'] + $off, 'total' => $total,
            ]);
            $team->increment('next_order');
            self::lines($o, $products, $qty, $steps);
            $o->seller_id && Commission::stamp($o);
            if (! self::reserve($o)) {
                $w = $s->warehouse()->first();
                $p = $products->load(['stocks', 'parts.stocks'])->first(fn ($p) => $p->freeAt($w->id) < $qty[$p->id]);
                $no('qty', $p ? __('Only :n units of :p are left at :w.', ['n' => max(0, $p->freeAt($w->id)), 'p' => trim("$p->name $p->variant"), 'w' => $w->name]) : __(':w does not have enough stock for this order.', ['w' => $w->name]));
            }
            self::takeOut(collect([$o->id]), $by, 'sale');
            $o->update(['status' => 'done', 'done_at' => now()]);
            self::log($o->id, $by, 'sold');
            PointDesk::earn([$o->id], $by);

            return $o;
        }, 3);
    }

    /** Produk yang masih dijual, ikut id. @param array<int,int> $qty */
    private static function goods(array $qty): Collection
    {
        $products = Product::where('active', true)->whereIn('id', array_keys($qty))->with('parts')->orderBy('id')->get();
        if ($products->isEmpty() || $products->count() !== count($qty)) {
            throw ValidationException::withMessages(['qty' => __('One of the products is no longer sold. Choose again.')]);
        }

        return $products;
    }

    private static function lines(Order $o, Collection $products, array $qty, array $steps): void
    {
        $o->items()->createMany($products->map(function ($p) use ($qty, $steps) {
            [, $price, $why, $promo] = PriceDesk::at($steps[$p->id], $qty[$p->id]);

            return [
                'product_id' => $p->id, 'name' => $p->name, 'variant' => $p->variant, 'sku' => $p->sku,
                'price' => $price, 'was' => $why ? $p->price : null, 'why' => $why, 'promo_id' => $promo,
                'cost' => $p->unitCost(), 'qty' => $qty[$p->id],
            ];
        }));
    }

    /**
     * Order dari marketplace. Pembeli tak dimasukkan dalam senarai pelanggan, sebab nombor dan namanya biasanya disembunyikan.
     *
     * @param  array<int,array{listing_id:int,product_id:?int,name:string,variant:?string,sku:string,price:int,qty:int}>  $lines
     * @param  \Closure(Order):void|null  $also  disimpan bersama order, sebelum stok dan automasi disentuh
     */
    public static function take(array $d, array $lines, int $teamId, ?string $ref = null, ?\Closure $also = null): Order
    {
        return DB::transaction(function () use ($d, $lines, $teamId, $ref, $also) {
            $team = Team::lockForUpdate()->find($teamId);
            $sub = array_sum(array_map(fn ($l) => $l['price'] * $l['qty'], $lines));
            $o = Order::create($d + ['number' => $team->next_order, 'pay' => 'paid', 'subtotal' => $sub, 'shipping' => 0, 'discount' => 0, 'total' => $sub]);
            $team->increment('next_order');
            self::outside($o, $lines);
            $ref ??= $o->ext;
            $ref && MoveDesk::replaced($ref);
            $also && $also($o);
            self::log($o->id, null, 'created', $o->channelInfo()['name'].' '.$ref);
            self::reserve($o);
            self::check($o);

            return $o;
        }, 3);
    }

    /** Baris yang datang daripada sistem lain, dengan kos produk di sini. */
    private static function outside(Order $o, array $lines): void
    {
        $cost = Product::whereIn('id', array_filter(array_column($lines, 'product_id')))->with('parts')->get()->mapWithKeys(fn ($p) => [$p->id => $p->unitCost()]);
        $o->items()->createMany(array_map(fn ($l) => $l + ['cost' => $cost[$l['product_id']] ?? 0], $lines));
    }

    /** Alamat atau barang ditukar di kedai Shopify sebelum order ni disentuh. @param array<int,array>|null $lines kosong bermaksud barang tak berubah */
    public static function remake(Order $o, array $d, ?array $lines, string $note): void
    {
        $free = DB::transaction(function () use ($o, $d, $lines, $note) {
            $o = self::lock($o);
            if (! in_array($o->status, ['new', 'processing'], true)) {
                return [];
            }
            $was = $lines && $o->stock_held ? array_keys(self::need($o)) : [];
            if ($lines) {
                self::release($o);
                $o->items()->get()->each->delete();
                self::outside($o, $lines);
                $o->stock_held = false;
            }
            $o->fill($d)->save();
            $lines && $o->seller_id && Commission::stamp($o);
            self::log($o->id, null, 'edited', $note);
            // Order yang dah diproses balik ke senarai baru kalau barang barunya tak cukup.
            if (! $o->stock_held && ! self::reserve($o)) {
                $o->update(['status' => 'new', 'processed_at' => null]);
            }
            self::check($o);

            return $was;
        }, 3);
        $free && self::fill($free);
    }

    /** Maklumat baharu daripada marketplace. */
    public static function refresh(Order $o, array $d): void
    {
        DB::transaction(function () use ($o, $d) {
            $o = self::lock($o);
            $o->fill($d);
            if ($o->isDirty()) {
                $o->save();
                self::check($o);
            }
        }, 3);
    }

    /** Marketplace batalkan sebahagian barang. @param array<int,int> $qty id iklan => bilangan yang tinggal */
    public static function resize(Order $o, array $qty): void
    {
        DB::transaction(function () use ($o, $qty) {
            $o = self::lock($o);
            $was = $o->items()->pluck('qty', 'listing_id')->all();
            ksort($was);
            ksort($qty);
            if (! $o->isOpen() || ! array_filter($qty) || $was == $qty || array_diff_key($was, $qty)) {
                return;
            }
            self::release($o);
            foreach ($o->items as $i) {
                $qty[$i->listing_id] ? $i->update(['qty' => $qty[$i->listing_id]]) : $i->delete();
            }
            $sub = (int) $o->items()->sum(DB::raw('price * qty'));
            $o->update(['stock_held' => false, 'subtotal' => $sub, 'total' => $sub]);
            Commission::settle($o);
            self::log($o->id, null, 'resized');
            self::reserve($o);
            self::check($o);
        }, 3);
    }

    /** Iklan baru dipadankan, jadi order yang menunggunya boleh jalan. @return array<int,int> id order */
    public static function linked(Listing $l): array
    {
        $ids = Order::where('status', 'new')->whereHas('items', fn ($q) => $q->where('listing_id', $l->id)->whereNull('product_id'))->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $l) {
                $o = Order::lockForUpdate()->find($id);
                if (! $o || $o->status !== 'new' || $o->stock_held) {
                    return;
                }
                $o->items()->where('listing_id', $l->id)->whereNull('product_id')->update(['product_id' => $l->product_id, 'cost' => $l->product->unitCost()]);
                $o->seller_id && Commission::stamp($o);
                self::log($id, null, 'linked', trim($l->product->name.' '.$l->product->variant));
                self::reserve($o);
                self::check($o);
            }, 3);
        }

        return $ids->all();
    }

    /**
     * Gerakkan order ke langkah seterusnya. Order yang dah bergerak atau ada masalah dilangkau,
     * jadi dua orang yang tekan serentak tak akan tolak stok dua kali.
     *
     * @return int bilangan order yang betul-betul bergerak
     */
    public static function advance(Collection|array $ids, string $from, ?User $by, ?string $note = null): int
    {
        $to = Order::NEXT[$from] ?? throw new \LogicException("Tiada langkah selepas $from.");
        $n = 0;
        foreach (collect($ids)->chunk(self::CHUNK) as $chunk) {
            $n += DB::transaction(function () use ($chunk, $from, $to, $by, $note) {
                $ok = Order::whereIn('id', $chunk)->where('status', $from)->when($from === 'new', fn ($q) => $q->whereNull('hold'))
                    // Order marketplace: tunggu jawapan kalau pembeli minta batal, dan hanya bergerak keluar bila marketplace dah tahu.
                    ->where(fn ($q) => $q->whereNull('ext')->orWhere(fn ($m) => match ($from) {
                        'ready' => $m->whereIn('ext_status', ['PROCESSED', 'SHIPPED', 'TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN']),
                        'shipped' => $m->whereIn('ext_status', ['TO_CONFIRM_RECEIVE', 'COMPLETED', 'TO_RETURN']),
                        default => $m->whereNotIn('ext_status', ['IN_CANCEL', 'ON_HOLD']),
                    }))
                    // Parcel yang sedang balik belum tentu sampai kepada pelanggan.
                    ->when($from === 'shipped', fn ($q) => $q->whereDoesntHave('returns', fn ($r) => $r->where('status', 'waiting')))
                    ->orderBy('id')->lockForUpdate()->pluck('id');
                if ($ok->isEmpty()) {
                    return 0;
                }
                if ($to === 'shipped') {
                    self::takeOut($ok, $by);
                }
                Order::whereIn('id', $ok)->update(['status' => $to, Order::STAMP[$to] => now()]);
                OrderEvent::insert($ok->map(fn ($id) => ['order_id' => $id, 'user_id' => $by?->id, 'kind' => $to, 'note' => $note, 'created_at' => now()])->all());
                HookDesk::order($ok, $to);
                StoreDesk::mark($ok, $to);
                $to === 'done' && PointDesk::earn($ok, $by);
                isset(self::NEWS[$to]) && BuyerDesk::tell($ok, self::NEWS[$to]);

                return $ok->count();
            }, 3);
        }

        return $n;
    }

    /** Barang keluar dari rak: on_hand dan reserved turun sama banyak. */
    private static function takeOut(Collection $orderIds, ?User $by, string $kind = 'ship'): void
    {
        $rows = OrderPart::rows()->whereIn('orders.id', $orderIds)->groupBy('orders.id', 'order_parts.product_id', 'orders.warehouse_id')->orderBy('orders.id')->orderBy('order_parts.product_id')->selectRaw('orders.id as order_id, orders.warehouse_id, order_parts.product_id, sum('.OrderPart::UNITS.') as qty')->get();
        $products = Product::whereIn('id', $rows->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $stocks = Stock::whereIn('product_id', $products->keys())->lockForUpdate()->get()->keyBy(fn ($s) => "$s->product_id-$s->warehouse_id");
        $moves = [];
        foreach ($rows as $r) {
            $p = $products[$r->product_id];
            $s = $stocks["$r->product_id-$r->warehouse_id"];
            foreach ([$p, $s] as $x) {
                $x->on_hand -= $r->qty;
                $x->reserved -= $r->qty;
            }
            $moves[] = ['team_id' => $p->team_id, 'product_id' => $p->id, 'warehouse_id' => $r->warehouse_id, 'user_id' => $by?->id, 'order_id' => $r->order_id, 'kind' => $kind, 'qty' => -$r->qty, 'balance' => $s->on_hand, 'created_at' => now()];
        }
        $products->each->save();
        $stocks->each->save();
        StockMove::insert($moves);
    }

    /** $unpaid bermaksud batal hanya kalau order masih belum dibayar masa kunci diambil. */
    public static function cancel(Order $o, ?User $by, ?string $why = null, bool $unpaid = false): bool
    {
        $done = DB::transaction(function () use ($o, $by, $why, $unpaid) {
            $o = self::lock($o);
            if ($unpaid && ($o->paid_at || $o->proof || $o->status !== 'new')) {
                return false;
            }
            self::early($o, $by, 'cancel');
            if (! $o->isOpen()) {
                throw ValidationException::withMessages(['status' => __('This order has already left the shop, so it cannot be cancelled.')]);
            }
            if ($o->shipment()->exists()) {
                throw ValidationException::withMessages(['status' => __('Cancel the courier booking first, then try again.')]);
            }
            self::release($o);
            $o->update(['status' => 'cancelled', 'hold' => null, 'stock_held' => false, 'cancelled_at' => now()]);
            self::log($o->id, $by, 'cancelled', $why);
            Payment::where('order_id', $o->id)->where('status', 'paid')->whereNull('problem')->update(['problem' => 'void']);
            BuyerDesk::tell([$o->id], 'cancelled');

            return true;
        }, 3);
        $done && PayDesk::shut($o);
        // Stok yang lepas mungkin cukup untuk order lain yang sedang menunggu.
        $done && self::fill(OrderPart::rows()->where('orders.id', $o->id)->pluck('order_parts.product_id')->unique()->all());

        return $done;
    }

    /** Ejen hanya boleh ubah order sebelum kedai mula memprosesnya, dan batalkan sebelum duitnya masuk. */
    private static function early(Order $o, ?User $by, string $do): void
    {
        if ($by?->isAgent() && ($o->status !== 'new' || ($do === 'cancel' && $o->paid_at))) {
            throw ValidationException::withMessages(['status' => __('The shop has started on this order. Ask the shop to change it.')]);
        }
    }

    public static function confirmPaid(Order $o, ?User $by, ?string $note = null): void
    {
        $done = DB::transaction(function () use ($o, $by, $note) {
            $o = self::lock($o);
            if ($o->paid_at || $o->fromMarket() || in_array($o->status, Order::VOID, true)) {
                return false;
            }
            $o->update(['paid_at' => now()]);
            self::log($o->id, $by, 'paid', $note);
            self::check($o);
            // Duit COD masuk selepas parcel sampai, jadi pembeli tak perlu diberitahu.
            in_array($o->pay, Order::OWES, true) && BuyerDesk::tell([$o->id], 'paid');

            return true;
        }, 3);
        // Pembeli tak patut boleh bayar lagi melalui pautan lama.
        $done && PayDesk::shut($o);
    }

    /** Duit online dah masuk. Dipanggil oleh PayDesk sahaja, dalam transaksi yang dah memegang kunci order ni. */
    public static function settled(Order $o, string $note): void
    {
        $o->update(['pay' => 'online', 'paid_at' => now()]);
        self::log($o->id, null, 'paidonline', $note);
        self::check($o);
        BuyerDesk::tell([$o->id], 'paid');
    }

    /** Alamat, courier, tracking dan nota. Barang tak boleh diubah selepas order dibuat. */
    public static function edit(Order $o, array $d, User $by): void
    {
        DB::transaction(function () use ($o, $d, $by) {
            $o = self::lock($o);
            self::early($o, $by, 'edit');
            if (! $o->isOpen()) {
                $d = array_intersect_key($d, ['tracking' => 1, 'note' => 1]);
            }
            // Alamat, courier dan tracking datang daripada marketplace.
            if ($o->fromMarket()) {
                $d = array_intersect_key($d, ['note' => 1]);
            }
            $o->fill($d);
            // Courier dah pegang alamat lama. Nota untuk staf packing masih boleh ditukar.
            if ($o->isDirty(['name', 'phone', 'address', 'postcode', 'city', 'state', 'courier', 'tracking']) && $o->shipment()->exists()) {
                throw ValidationException::withMessages(['status' => __('Cancel the courier booking first, then try again.')]);
            }
            if (! $o->isDirty()) {
                return;
            }
            $auto = null;
            if ($o->isDirty('courier')) {
                $o->courier_auto = false;
            } elseif ($o->courier_auto && $o->isDirty('state') && ! $o->printed_at && ! $o->tracking && in_array($o->status, ['new', 'processing'], true)) {
                $auto = AutoDesk::again($o, $by->team);
                $o->courier = $auto['courier'];
            }
            $moved = $auto && $o->isDirty('courier');
            $o->save();
            self::log($o->id, $by, 'edited');
            $moved && self::chosen($o, $auto);
            self::check($o);
            // Tracking yang diisi selepas parcel diserah.
            $o->wasChanged('tracking') && BuyerDesk::tell([$o->id], 'shipped');
        }, 3);
    }

    /**
     * Tukar gudang yang menghantar order. Kosong bermaksud biar Orderia pilih, untuk order yang masih menunggu stok.
     */
    public static function rehome(Order $o, ?int $warehouse, User $by): void
    {
        $free = DB::transaction(function () use ($o, $warehouse, $by) {
            $o = self::lock($o);
            $w = $warehouse ? Warehouse::open()->findOrFail($warehouse) : null;
            if (! $o->canRehome() || (! $w && $o->stock_held)) {
                throw ValidationException::withMessages(['warehouse' => __('The warehouse can no longer be changed for this order.')]);
            }
            if ($o->warehouse_id === $w?->id) {
                return [];
            }
            $held = $o->stock_held;
            self::release($o);
            $o->update(['stock_held' => false, 'warehouse_id' => $w?->id]);
            if (! self::reserve($o) && $held) {
                throw ValidationException::withMessages(['warehouse' => __(':w does not have enough stock for this order.', ['w' => $w->name])]);
            }
            self::log($o->id, $by, 'rehomed', $o->warehouse()->value('name'));
            self::check($o);

            return $held ? array_keys(self::need($o)) : [];
        }, 3);
        $free && self::fill($free);
    }

    /** Ubah stok di rak satu gudang. $count bermaksud nombor sebenar hasil kiraan, bukan tambah atau tolak. */
    public static function adjust(Product $p, int $n, bool $count, ?User $by, ?string $note = null, ?int $warehouse = null): int
    {
        $move = DB::transaction(function () use ($p, $n, $count, $by, $note, $warehouse) {
            $w = $warehouse ? Warehouse::open()->findOrFail($warehouse) : Warehouse::main();
            $p = Product::physical()->lockForUpdate()->findOrFail($p->id);
            $s = Stock::lockForUpdate()->firstOrNew(['product_id' => $p->id, 'warehouse_id' => $w->id]);
            $to = $count ? $n : $s->on_hand + $n;
            if ($to < $s->reserved) {
                throw ValidationException::withMessages(['qty' => __(':n units are already promised to orders, so stock cannot go below that. Cancel those orders first.', ['n' => $s->reserved])]);
            }
            if ($to > 9999999) {
                throw ValidationException::withMessages(['qty' => __('That number is too large.')]);
            }
            $diff = $to - $s->on_hand;
            if ($diff === 0 && ! $count) {
                return 0;
            }
            StockDesk::put($p, $w->id, $diff);
            StockMove::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'user_id' => $by?->id, 'kind' => $count ? 'count' : ($diff > 0 ? 'in' : 'out'), 'qty' => $diff, 'balance' => $to, 'note' => $note]);

            return $diff;
        }, 3);

        return $move > 0 ? self::fill([$p->id]) : 0;
    }

    /** Order yang menunggu stok, paling lama dulu. Setiap order dalam transaksi sendiri. */
    public static function fill(array $productIds): int
    {
        $n = 0;
        $ids = Order::where('status', 'new')->where('stock_held', false)->whereHas('items.parts', fn ($q) => $q->whereIn('product_id', $productIds))->orderBy('id')->limit(1000)->pluck('id');
        foreach ($ids as $id) {
            $n += (int) DB::transaction(function () use ($id) {
                $o = Order::lockForUpdate()->find($id);
                if (! $o || $o->status !== 'new' || $o->stock_held || ! self::reserve($o)) {
                    return false;
                }
                self::log($o->id, null, 'stocked');
                self::check($o);

                return true;
            }, 3);
        }

        return $n;
    }

    /** Tempah semua barang di satu gudang, atau tiada langsung kalau satu pun tak cukup. */
    private static function reserve(Order $o): bool
    {
        self::unpack($o);
        if ($o->items()->whereNull('product_id')->exists()) {
            return false;
        }
        $need = self::need($o);
        $products = Product::whereIn('id', array_keys($need))->orderBy('id')->lockForUpdate()->get();
        if (! $w = self::source($o, $need)) {
            return false;
        }
        foreach ($products as $p) {
            StockDesk::put($p, $w, 0, $need[$p->id]);
        }
        $o->update(['stock_held' => true, 'warehouse_id' => $w]);

        return true;
    }

    /**
     * Gudang yang ada semua barang. Gudang di negeri pembeli didahulukan, kemudian ikut susunan kedai.
     * Order marketplace dan ambil sendiri ikut susunan sahaja, sebab tempat ambilnya tak bergantung pada pembeli.
     *
     * @param  array<int,int>  $need  produk yang dah dikunci => unit
     */
    private static function source(Order $o, array $need): ?int
    {
        $all = Warehouse::open()->when($o->warehouse_id, fn ($q, $id) => $q->whereKey($id))->get();
        $near = $o->fromMarket() || $o->courier === 'self' ? null : $o->state;
        $free = Stock::whereIn('product_id', array_keys($need))->whereIn('warehouse_id', $all->modelKeys())->lockForUpdate()->get()->groupBy('warehouse_id');

        return $all->sortBy(fn ($w) => $near && $w->state === $near ? 0 : 1)
            ->first(fn ($w) => collect($need)->every(fn ($n, $id) => $n <= (($free[$w->id] ?? collect())->firstWhere('product_id', $id)?->free() ?? 0)))?->id;
    }

    /** Catat barang sebenar bagi setiap baris yang dah ada produk. Baris yang dah dicatat tak disentuh. */
    private static function unpack(Order $o): void
    {
        $items = $o->items()->whereNotNull('product_id')->whereDoesntHave('parts')->pluck('product_id', 'id');
        $in = DB::table('bundle_parts')->whereIn('bundle_id', $items->unique())->orderBy('id')->get()->groupBy('bundle_id');
        OrderPart::insert($items->flatMap(fn ($p, $id) => isset($in[$p])
            ? $in[$p]->map(fn ($b) => ['order_item_id' => $id, 'product_id' => $b->product_id, 'each' => $b->qty])->all()
            : [['order_item_id' => $id, 'product_id' => $p, 'each' => 1]])->values()->all());
    }

    /**
     * Pembeli tak boleh order barang yang dah habis. Kalau stoknya cukup tapi terbahagi antara gudang,
     * order diterima dan menunggu kedai pindahkan stok.
     */
    private static function enough(Order $o): void
    {
        $need = self::need($o);
        $held = self::promised($o->id);
        foreach (Product::whereIn('id', array_keys($need))->orderBy('id')->get() as $p) {
            if ($p->free() - ($held[$p->id] ?? 0) < $need[$p->id]) {
                throw ValidationException::withMessages(['qty' => __('Someone just bought the last of :p. Check your cart and try again.', ['p' => trim("$p->name $p->variant")])]);
            }
        }
    }

    /**
     * Unit untuk pembeli online yang dah diterima tapi masih menunggu stok dipindahkan antara gudang. Stoknya belum
     * ditahan, jadi tanpa ini unit yang sama boleh dijual berkali-kali.
     *
     * @return array<int,int> id produk => unit
     */
    public static function promised(?int $but = null): array
    {
        return OrderPart::rows()->where('orders.team_id', app(Tenant::class)->id)->where('orders.status', 'new')->where('orders.stock_held', false)->where('orders.from_shop', true)->when($but, fn ($q) => $q->where('orders.id', '!=', $but))
            ->groupBy('order_parts.product_id')->selectRaw('order_parts.product_id, sum('.OrderPart::UNITS.') as n')->pluck('n', 'product_id')->map(fn ($n) => (int) $n)->all();
    }

    private static function release(Order $o): void
    {
        foreach ($o->stock_held ? self::need($o) : [] as $id => $q) {
            StockDesk::put(Product::whereKey($id)->lockForUpdate()->first(), $o->warehouse_id, 0, -$q);
        }
    }

    /** Produk yang sama boleh ada dalam beberapa baris atau bundle. @return array<int,int> */
    private static function need(Order $o): array
    {
        return OrderPart::rows()->where('orders.id', $o->id)->groupBy('order_parts.product_id')->orderBy('order_parts.product_id')->selectRaw('order_parts.product_id, sum('.OrderPart::UNITS.') as n')->pluck('n', 'product_id')->map(fn ($n) => (int) $n)->all();
    }

    private static function check(Order $o): void
    {
        if ($o->status !== 'new') {
            return;
        }
        $o->update(['hold' => match (true) {
            $o->fromMarket() && $o->ext_status === 'UNPAID' => 'unpaid',
            $o->fromMarket() => $o->stock_held ? null : ($o->items()->whereNull('product_id')->exists() ? 'link' : 'stock'),
            // Baris kedai Shopify yang belum dipadan. Perlu dipadan dulu, kerana stoknya tak diketahui.
            ! $o->stock_held && $o->items()->whereNull('product_id')->whereNotNull('listing_id')->exists() => 'link',
            $o->courier !== 'self' && ! ($o->address && $o->postcode && $o->city && $o->phone) => 'address',
            ! $o->stock_held => 'stock',
            in_array($o->pay, Order::OWES, true) && ! $o->paid_at => 'unpaid',
            default => null,
        }]);
        // Kalau kedai mahu, order yang dah sedia terus diproses.
        $o->hold === null && AutoDesk::ready($o) && $o->refresh();
    }

    private static function chosen(Order $o, array $auto): void
    {
        self::log($o->id, null, 'courier', __($o->courierInfo()['name']).': '.$auto['why']);
    }

    private static function lock(Order $o): Order
    {
        return Order::lockForUpdate()->findOrFail($o->id);
    }

    public static function log(int $order, ?User $by, string $kind, ?string $note = null): void
    {
        OrderEvent::create(['order_id' => $order, 'user_id' => $by?->id, 'kind' => $kind, 'note' => $note]);
        HookDesk::order([$order], $kind);
        StoreDesk::mark([$order], $kind);
    }
}
