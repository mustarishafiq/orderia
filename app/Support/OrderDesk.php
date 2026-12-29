<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Listing;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderPart;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan order dan stok melalui kelas ni.
 *
 * Stok ditempah (reserved) sebaik order dibuat, dan hanya keluar dari rak (on_hand)
 * bila parcel diserah kepada courier. Kunci diambil ikut susunan sama setiap kali,
 * order dulu kemudian produk ikut id, supaya dua orang yang kerja serentak tak tersangkut.
 */
class OrderDesk
{
    private const CHUNK = 200;

    /** Langkah order => berita kepada pembeli. */
    private const NEWS = ['ready' => 'pickup', 'shipped' => 'shipped', 'done' => 'delivered'];

    /** @param array<int,int> $qty id produk => bilangan */
    public static function create(array $d, array $qty, User $by): Order
    {
        $old = fn () => empty($d['token']) ? null : Order::where('token', $d['token'])->first();

        return $old() ?? DB::transaction(function () use ($d, $qty, $by, $old) {
            $team = Team::lockForUpdate()->find($by->team_id);
            if ($o = $old()) {
                return $o;
            }
            $products = Product::where('active', true)->whereIn('id', array_keys($qty))->with('parts')->orderBy('id')->get();
            if ($products->isEmpty() || $products->count() !== count($qty)) {
                throw ValidationException::withMessages(['qty' => __('One of the products is no longer sold. Choose again.')]);
            }
            $sub = $products->sum(fn ($p) => $p->price * $qty[$p->id]);
            if ($d['discount'] > $sub + $d['shipping']) {
                throw ValidationException::withMessages(['discount' => __('The discount is more than the order total.')]);
            }
            $address = array_intersect_key($d, array_flip(['address', 'postcode', 'city', 'state']));
            $c = Customer::firstOrNew(['phone' => $d['phone']]);
            $c->fill(['name' => $d['name']] + array_filter(['email' => $d['email'] ?? null]) + (array_filter($address) ? $address : []))->save();

            $o = Order::create($address + [
                'number' => $team->next_order, 'channel' => $d['channel'], 'token' => $d['token'] ?? null,
                'customer_id' => $c->id, 'user_id' => $by->id, 'name' => $d['name'], 'phone' => $d['phone'],
                'email' => $d['email'] ?? null, 'notify' => $d['notify'] ?? true,
                'courier' => $d['courier'], 'pay' => $d['pay'], 'paid_at' => $d['pay'] === 'paid' ? now() : null,
                'subtotal' => $sub, 'shipping' => $d['shipping'], 'discount' => $d['discount'],
                'total' => $sub + $d['shipping'] - $d['discount'], 'note' => $d['note'] ?? null,
            ]);
            $team->increment('next_order');
            $o->items()->createMany($products->map(fn ($p) => [
                'product_id' => $p->id, 'name' => $p->name, 'variant' => $p->variant, 'sku' => $p->sku,
                'price' => $p->price, 'cost' => $p->unitCost(), 'qty' => $qty[$p->id],
            ]));
            self::log($o->id, $by, 'created');
            self::reserve($o);
            self::check($o);
            BuyerDesk::tell([$o->id], 'received');

            return $o;
        }, 3);
    }

    /**
     * Order dari marketplace. Pembeli tak dimasukkan dalam senarai pelanggan, sebab nombor dan namanya biasanya disembunyikan.
     *
     * @param  array<int,array{listing_id:int,product_id:?int,name:string,variant:?string,sku:string,price:int,qty:int}>  $lines
     */
    public static function take(array $d, array $lines, int $teamId): Order
    {
        return DB::transaction(function () use ($d, $lines, $teamId) {
            $team = Team::lockForUpdate()->find($teamId);
            $sub = array_sum(array_map(fn ($l) => $l['price'] * $l['qty'], $lines));
            $o = Order::create($d + ['number' => $team->next_order, 'pay' => 'paid', 'subtotal' => $sub, 'shipping' => 0, 'discount' => 0, 'total' => $sub]);
            $team->increment('next_order');
            $cost = Product::whereIn('id', array_filter(array_column($lines, 'product_id')))->with('parts')->get()->mapWithKeys(fn ($p) => [$p->id => $p->unitCost()]);
            $o->items()->createMany(array_map(fn ($l) => $l + ['cost' => $cost[$l['product_id']] ?? 0], $lines));
            self::log($o->id, null, 'created', $o->channelInfo()['name'].' '.$o->ext);
            self::reserve($o);
            self::check($o);

            return $o;
        }, 3);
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
    public static function advance(Collection|array $ids, string $from, ?User $by): int
    {
        $to = Order::NEXT[$from] ?? throw new \LogicException("Tiada langkah selepas $from.");
        $n = 0;
        foreach (collect($ids)->chunk(self::CHUNK) as $chunk) {
            $n += DB::transaction(function () use ($chunk, $from, $to, $by) {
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
                OrderEvent::insert($ok->map(fn ($id) => ['order_id' => $id, 'user_id' => $by?->id, 'kind' => $to, 'created_at' => now()])->all());
                isset(self::NEWS[$to]) && BuyerDesk::tell($ok, self::NEWS[$to]);

                return $ok->count();
            }, 3);
        }

        return $n;
    }

    /** Barang keluar dari rak: on_hand dan reserved turun sama banyak. */
    private static function takeOut(Collection $orderIds, ?User $by): void
    {
        $rows = OrderPart::rows()->whereIn('orders.id', $orderIds)->groupBy('orders.id', 'order_parts.product_id')->orderBy('orders.id')->orderBy('order_parts.product_id')->selectRaw('orders.id as order_id, order_parts.product_id, sum('.OrderPart::UNITS.') as qty')->get();
        $products = Product::whereIn('id', $rows->pluck('product_id')->unique())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $moves = [];
        foreach ($rows as $r) {
            $p = $products[$r->product_id];
            $p->on_hand -= $r->qty;
            $p->reserved -= $r->qty;
            $moves[] = ['team_id' => $p->team_id, 'product_id' => $p->id, 'user_id' => $by?->id, 'order_id' => $r->order_id, 'kind' => 'ship', 'qty' => -$r->qty, 'balance' => $p->on_hand, 'created_at' => now()];
        }
        $products->each->save();
        StockMove::insert($moves);
    }

    public static function cancel(Order $o, ?User $by, ?string $why = null): void
    {
        DB::transaction(function () use ($o, $by, $why) {
            $o = self::lock($o);
            if (! $o->isOpen()) {
                throw ValidationException::withMessages(['status' => __('This order has already left the shop, so it cannot be cancelled.')]);
            }
            if ($o->shipment()->exists()) {
                throw ValidationException::withMessages(['status' => __('Cancel the courier booking first, then try again.')]);
            }
            self::release($o);
            $o->update(['status' => 'cancelled', 'hold' => null, 'stock_held' => false, 'cancelled_at' => now()]);
            self::log($o->id, $by, 'cancelled', $why);
            BuyerDesk::tell([$o->id], 'cancelled');
        }, 3);
        // Stok yang lepas mungkin cukup untuk order lain yang sedang menunggu.
        self::fill(OrderPart::rows()->where('orders.id', $o->id)->pluck('order_parts.product_id')->unique()->all());
    }

    public static function confirmPaid(Order $o, User $by): void
    {
        DB::transaction(function () use ($o, $by) {
            $o = self::lock($o);
            if ($o->paid_at || $o->fromMarket() || in_array($o->status, Order::VOID, true)) {
                return;
            }
            $o->update(['paid_at' => now()]);
            self::log($o->id, $by, 'paid');
            self::check($o);
            // Duit COD masuk selepas parcel sampai, jadi pembeli tak perlu diberitahu.
            $o->pay === 'bank' && BuyerDesk::tell([$o->id], 'paid');
        }, 3);
    }

    /** Alamat, courier, tracking dan nota. Barang tak boleh diubah selepas order dibuat. */
    public static function edit(Order $o, array $d, User $by): void
    {
        DB::transaction(function () use ($o, $d, $by) {
            $o = self::lock($o);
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
            $o->save();
            self::log($o->id, $by, 'edited');
            self::check($o);
            // Tracking yang diisi selepas parcel diserah.
            $o->wasChanged('tracking') && BuyerDesk::tell([$o->id], 'shipped');
        }, 3);
    }

    /** Ubah stok di rak. $count bermaksud nombor sebenar hasil kiraan, bukan tambah atau tolak. */
    public static function adjust(Product $p, int $n, bool $count, User $by, ?string $note = null): int
    {
        $move = DB::transaction(function () use ($p, $n, $count, $by, $note) {
            $p = Product::physical()->lockForUpdate()->findOrFail($p->id);
            $to = $count ? $n : $p->on_hand + $n;
            if ($to < $p->reserved) {
                throw ValidationException::withMessages(['qty' => __(':n units are already promised to orders, so stock cannot go below that. Cancel those orders first.', ['n' => $p->reserved])]);
            }
            if ($to > 9999999) {
                throw ValidationException::withMessages(['qty' => __('That number is too large.')]);
            }
            $diff = $to - $p->on_hand;
            if ($diff === 0 && ! $count) {
                return 0;
            }
            $p->update(['on_hand' => $to]);
            StockMove::create(['product_id' => $p->id, 'user_id' => $by->id, 'kind' => $count ? 'count' : ($diff > 0 ? 'in' : 'out'), 'qty' => $diff, 'balance' => $to, 'note' => $note]);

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

    /** Tempah semua barang, atau tiada langsung kalau satu pun tak cukup. */
    private static function reserve(Order $o): bool
    {
        self::unpack($o);
        if ($o->items()->whereNull('product_id')->exists()) {
            return false;
        }
        $need = self::need($o);
        $products = Product::whereIn('id', array_keys($need))->orderBy('id')->lockForUpdate()->get();
        if ($products->contains(fn ($p) => $p->free() < $need[$p->id])) {
            return false;
        }
        foreach ($products as $p) {
            $p->increment('reserved', $need[$p->id]);
        }
        $o->update(['stock_held' => true]);

        return true;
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

    private static function release(Order $o): void
    {
        foreach ($o->stock_held ? self::need($o) : [] as $id => $q) {
            Product::whereKey($id)->lockForUpdate()->first()->decrement('reserved', $q);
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
            $o->courier !== 'self' && ! ($o->address && $o->postcode && $o->city) => 'address',
            ! $o->stock_held => 'stock',
            $o->pay === 'bank' && ! $o->paid_at => 'unpaid',
            default => null,
        }]);
    }

    private static function lock(Order $o): Order
    {
        return Order::lockForUpdate()->findOrFail($o->id);
    }

    public static function log(int $order, ?User $by, string $kind, ?string $note = null): void
    {
        OrderEvent::create(['order_id' => $order, 'user_id' => $by?->id, 'kind' => $kind, 'note' => $note]);
    }
}
