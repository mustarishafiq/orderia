<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\StockMove;
use App\Models\TillShift;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan pulangan. Kunci diambil ikut susunan OrderDesk: order dulu, kemudian produk ikut id.
 * Barang elok masuk semula ke rak masa parcel disemak, bukan masa pulangan dibuat.
 */
class ReturnDesk
{
    /** @return array<int,int> id baris order => bilangan yang masih boleh dipulangkan */
    public static function left(Order $o): array
    {
        $used = ReturnItem::join('order_returns as r', 'r.id', '=', 'return_items.order_return_id')->where('r.order_id', $o->id)->where('r.status', '!=', 'cancelled')
            ->groupBy('order_item_id')->selectRaw('order_item_id, sum(qty) as n')->pluck('n', 'order_item_id');

        return $o->items()->pluck('qty', 'id')->map(fn ($q, $id) => $q - (int) ($used[$id] ?? 0))->all();
    }

    /** Duit yang pelanggan dah bayar dan belum dijanjikan kepada pulangan lain. */
    public static function refundable(Order $o, ?OrderReturn $except = null): int
    {
        return $o->paid_at ? max(0, $o->total - (int) $o->returns()->where('status', '!=', 'cancelled')->when($except, fn ($q) => $q->whereKeyNot($except->id))->sum('refund')) : 0;
    }

    /** @param array<int,int> $qty id baris order => bilangan */
    public static function open(Order $o, array $d, array $qty, User $by): OrderReturn
    {
        return DB::transaction(function () use ($o, $d, $qty, $by) {
            $o = Order::lockForUpdate()->findOrFail($o->id);
            if ($d['token'] && $old = OrderReturn::where('token', $d['token'])->first()) {
                return $old;
            }
            if (! in_array($o->status, ['shipped', 'done'], true)) {
                self::no('qty', __('Only an order that has left the shop can be returned.'));
            }
            $left = self::left($o);
            foreach ($qty as $id => $n) {
                if ($n > ($left[$id] ?? 0)) {
                    self::no('qty', __('More units than this order has left to return.'));
                }
            }
            $max = self::refundable($o);
            $refund = $d['refund'] ?? min($max, self::worth($o, $qty));
            if ($refund > $max) {
                self::no('refund', $max ? __('The refund cannot be more than :rm.', ['rm' => rm($max)]) : __('No money can be refunded because this order has no payment left.'));
            }
            if (! $d['parcel'] && ! $refund) {
                self::no('refund', __('Enter how much to refund.'));
            }
            $r = OrderReturn::create(['order_id' => $o->id, 'user_id' => $by->id, 'token' => $d['token'], 'reason' => $d['reason'], 'status' => $d['parcel'] ? 'waiting' : 'refund',
                'parcel' => $d['parcel'], 'refund' => $refund, 'tracking' => $d['tracking'] ?? null, 'note' => $d['note'] ?? null]);
            $r->items()->createMany(collect($qty)->map(fn ($n, $id) => ['order_item_id' => $id, 'qty' => $n])->values()->all());
            OrderDesk::log($o->id, $by, 'returning', $r->reasonName());

            return $r;
        }, 3);
    }

    /** Harga barang selepas bahagian diskaun, tanpa caj penghantaran. */
    public static function worth(Order $o, array $qty): int
    {
        $v = $o->items->sum(fn ($i) => $i->price * ($qty[$i->id] ?? 0));

        return $o->subtotal ? max(0, (int) round($v * ($o->subtotal - $o->discount) / $o->subtotal)) : 0;
    }

    /**
     * Parcel dah sampai dan disemak.
     *
     * @param  array<int,array{good:int,damaged:int}>  $seen  id baris pulangan => bilangan
     * @param  ?int  $warehouse  gudang yang menerima, atau gudang asal order
     * @return int order menunggu yang kini cukup stok
     */
    public static function receive(OrderReturn $r, array $seen, User $by, ?int $warehouse = null): int
    {
        $back = DB::transaction(function () use ($r, $seen, $by, $warehouse) {
            [$o, $r] = self::lock($r);
            if ($r->status !== 'waiting') {
                self::no('status', __('This parcel was already checked in.'));
            }
            $good = [];
            foreach ($r->items()->with('item.parts')->get() as $i) {
                $g = $seen[$i->id]['good'] ?? 0;
                $b = $seen[$i->id]['damaged'] ?? 0;
                if ($g + $b > $i->qty) {
                    self::no('seen', __('More units than expected for :p.', ['p' => $i->item->name]));
                }
                $i->update(['good' => $g, 'damaged' => $b]);
                foreach ($i->item->parts as $x) {
                    $good[$x->product_id] = ($good[$x->product_id] ?? 0) + $g * $x->each;
                }
            }
            if (! $r->items()->where(fn ($q) => $q->where('good', '>', 0)->orWhere('damaged', '>', 0))->exists()) {
                self::no('seen', __('Enter the units that arrived. If nothing arrived, leave this return waiting.'));
            }
            $good = array_filter($good);
            $w = Warehouse::pick($warehouse ?? $o->warehouse_id);
            foreach (Product::whereIn('id', array_keys($good))->orderBy('id')->lockForUpdate()->get() as $p) {
                $s = StockDesk::put($p, $w->id, $good[$p->id]);
                StockMove::create(['product_id' => $p->id, 'warehouse_id' => $w->id, 'user_id' => $by->id, 'order_id' => $o->id, 'kind' => 'return', 'qty' => $good[$p->id], 'balance' => $s->on_hand]);
            }
            $r->update(['warehouse_id' => $w->id, 'received_at' => now(), 'status' => $r->refund ? 'refund' : 'done']);
            OrderDesk::log($o->id, $by, 'received');
            self::settle($o);
            Commission::settle($o);
            PointDesk::settle($o, $by);

            return array_keys($good);
        }, 3);

        return $back ? OrderDesk::fill($back) : 0;
    }

    /**
     * Pelanggan datang semula ke kaunter: barang diterima dan duit dipulangkan dalam satu langkah.
     *
     * @param  array<int,int>  $qty  id baris order => bilangan
     * @param  bool  $good  barang masih elok dan masuk semula ke rak
     * @param  ?TillShift  $till  laci yang duitnya diambil, atau null kalau dipulangkan cara lain
     */
    public static function counter(Order $o, array $d, array $qty, bool $good, ?TillShift $till, User $by): OrderReturn
    {
        return DB::transaction(function () use ($o, $d, $qty, $good, $till, $by) {
            $till && $till = TillDesk::lock($till);
            $r = self::open($o, $d, $qty, $by);
            if (! $r->wasRecentlyCreated) {
                return $r;
            }
            if ($r->parcel) {
                self::receive($r, $r->items()->pluck('qty', 'id')->map(fn ($n) => ['good' => $good ? $n : 0, 'damaged' => $good ? 0 : $n])->all(), $by, $till?->warehouse_id);
            }
            $r->refresh()->status === 'refund' && self::refund($r, $r->refund, $d['ref'] ?? null, $by, $till);

            return $r->refresh();
        }, 3);
    }

    /** Sahkan duit dah dipulangkan. Kosong bermaksud tutup tanpa pulangkan duit. */
    public static function refund(OrderReturn $r, int $sen, ?string $ref, User $by, ?TillShift $till = null): void
    {
        DB::transaction(function () use ($r, $sen, $ref, $by, $till) {
            $till && $till = TillDesk::lock($till);
            [$o, $r] = self::lock($r);
            if ($r->status !== 'refund') {
                self::no('status', __('This refund was already handled.'));
            }
            $max = self::refundable($o, $r);
            if ($sen > $max) {
                self::no('refund', __('The refund cannot be more than :rm.', ['rm' => rm($max)]));
            }
            $r->update(['refund' => $sen, 'refund_ref' => $ref, 'refunded_at' => $sen ? now() : null, 'status' => 'done']);
            $till && $sen && TillDesk::refund($till, $r, $sen, $by);
            Commission::settle($o);
            PointDesk::settle($o, $by);
            OrderDesk::log($o->id, $by, $sen ? 'refunded' : 'norefund', $sen ? rm($sen).($ref ? ", $ref" : '') : $ref);
        }, 3);
    }

    public static function cancel(OrderReturn $r, User $by): void
    {
        DB::transaction(function () use ($r, $by) {
            [$o, $r] = self::lock($r);
            if (! $r->canCancel()) {
                self::no('status', __('This return can no longer be cancelled because the parcel or the money has moved.'));
            }
            $r->update(['status' => 'cancelled']);
            OrderDesk::log($o->id, $by, 'unreturned');
        }, 3);
    }

    /** Semua barang dah balik: order ni tak lagi dikira sebagai jualan. */
    private static function settle(Order $o): void
    {
        $back = (int) ReturnItem::join('order_returns as r', 'r.id', '=', 'return_items.order_return_id')->where('r.order_id', $o->id)->whereNotNull('r.received_at')->sum('return_items.qty');
        if ($back >= (int) $o->items()->sum('qty')) {
            $o->update(['status' => 'returned', 'returned_at' => now()]);
        }
    }

    /** @return array{Order,OrderReturn} */
    private static function lock(OrderReturn $r): array
    {
        return [Order::lockForUpdate()->findOrFail($r->order_id), OrderReturn::lockForUpdate()->findOrFail($r->id)];
    }

    private static function no(string $key, string $why): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
