<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderPart;
use App\Models\PickList;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Senarai ambil dan pack. Kunci diambil ikut susunan: kedai, senarai, kemudian order. */
class PickDesk
{
    /** Order paling banyak dalam satu senarai. */
    public const MAX = 500;

    /**
     * Satu order hanya boleh ada dalam satu senarai, jadi barang tak diambil dua kali. Setiap gudang dapat senarai sendiri.
     *
     * @return Collection<int,PickList>
     */
    public static function make(Collection|array $ids, User $by): Collection
    {
        $ids = collect($ids)->take(self::MAX);

        return DB::transaction(function () use ($ids, $by) {
            $team = Team::lockForUpdate()->findOrFail($by->team_id);
            OrderDesk::advance($ids, 'new', $by);
            $ok = self::waiting()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'warehouse_id']);
            if ($ok->isEmpty()) {
                throw ValidationException::withMessages(['ids' => __('These orders are already in a pick list, or they need attention.')]);
            }

            return $ok->groupBy('warehouse_id')->map(function ($part, $w) use ($team, $by) {
                $l = PickList::create(['number' => $team->next_pick, 'user_id' => $by->id, 'warehouse_id' => $w ?: null]);
                $team->increment('next_pick');
                foreach ($part->pluck('id')->chunk(200) as $c) {
                    Order::whereIn('id', $c)->update(['pick_list_id' => $l->id]);
                    OrderEvent::insert($c->map(fn ($id) => ['order_id' => $id, 'user_id' => $by->id, 'kind' => 'listed', 'note' => $l->code(), 'created_at' => now()])->all());
                }

                return $l;
            })->values();
        }, 3);
    }

    /** Order yang boleh masuk senarai ambil. */
    public static function waiting()
    {
        return Order::where('status', 'processing')->whereNull('pick_list_id')->where(fn ($q) => $q->whereNull('ext')->orWhereNotIn('ext_status', ['IN_CANCEL', 'ON_HOLD']));
    }

    /**
     * Setiap produk dalam senarai, ikut susunan rak. Order yang dibatalkan tak dikira lagi.
     *
     * @return Collection<int,object{product:Product,shelf:?string,need:int,got:int,orders:int}>
     */
    public static function lines(PickList $l): Collection
    {
        $need = self::need($l);
        $got = DB::table('pick_ticks')->where('pick_list_id', $l->id)->where('qty', '>', 0)->pluck('qty', 'product_id');
        $products = Product::whereIn('id', $need->keys()->merge($got->keys()))->with(['stocks' => fn ($q) => $q->where('warehouse_id', $l->warehouse_id)])->get();

        return $products->map(fn ($p) => (object) ['product' => $p, 'shelf' => $p->shelfAt($l->warehouse_id), 'need' => (int) ($need[$p->id]->need ?? 0), 'orders' => (int) ($need[$p->id]->orders ?? 0), 'got' => (int) ($got[$p->id] ?? 0)])
            // Yang ada rak dulu, kemudian ikut nombor rak (A2 sebelum A10), kemudian nama.
            ->sortBy(fn ($x) => ($x->shelf === null ? 'z' : 'a').$x->shelf.' '.$x->product->name.' '.$x->product->variant, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** Unit yang perlu dan yang dah diambil bagi beberapa senarai sekali gus. @return array<int,array{need:int,got:int}> */
    public static function progress(Collection $lists): array
    {
        $need = self::rows($lists->pluck('id'))->selectRaw('orders.pick_list_id as l, order_parts.product_id as p, sum('.OrderPart::UNITS.') as n')->groupBy('orders.pick_list_id', 'order_parts.product_id')->get();
        $got = DB::table('pick_ticks')->whereIn('pick_list_id', $lists->pluck('id'))->get()->keyBy(fn ($t) => "$t->pick_list_id-$t->product_id");
        $out = $lists->mapWithKeys(fn ($l) => [$l->id => ['need' => 0, 'got' => 0]])->all();
        foreach ($need as $r) {
            $out[$r->l]['need'] += $r->n;
            $out[$r->l]['got'] += min($r->n, $got["$r->l-$r->p"]->qty ?? 0);
        }

        return $out;
    }

    /** Rekod berapa unit satu produk dah ada dalam troli. Tak boleh lebih daripada yang perlu. */
    public static function tick(PickList $l, int $product, int $qty, User $by): void
    {
        DB::transaction(function () use ($l, $product, $qty, $by) {
            $l = PickList::lockForUpdate()->findOrFail($l->id);
            $need = self::need($l);
            $old = DB::table('pick_ticks')->where(['pick_list_id' => $l->id, 'product_id' => $product]);
            if (! isset($need[$product]) && ! $old->exists()) {
                throw ValidationException::withMessages(['product' => __('This product is not in the list.')]);
            }
            DB::table('pick_ticks')->updateOrInsert(['pick_list_id' => $l->id, 'product_id' => $product], ['qty' => max(0, min($qty, (int) ($need[$product]->need ?? 0))), 'user_id' => $by->id, 'updated_at' => now()]);
            $left = self::lines($l)->contains(fn ($x) => $x->got !== $x->need);
            $l->update(['done_at' => $left ? null : ($l->done_at ?? now())]);
        }, 3);
    }

    /** Tutup senarai walaupun ada barang yang kurang. */
    public static function finish(PickList $l): void
    {
        PickList::whereKey($l->id)->whereNull('done_at')->update(['done_at' => now()]);
    }

    /** Pecahkan senarai. Order yang belum dipack boleh masuk senarai lain. */
    public static function drop(PickList $l, User $by): int
    {
        return DB::transaction(function () use ($l, $by) {
            $l = PickList::lockForUpdate()->findOrFail($l->id);
            $ids = Order::where('pick_list_id', $l->id)->where('status', 'processing')->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($ids->chunk(200) as $c) {
                OrderEvent::insert($c->map(fn ($id) => ['order_id' => $id, 'user_id' => $by->id, 'kind' => 'unlisted', 'note' => $l->code(), 'created_at' => now()])->all());
            }
            $l->delete();

            return $ids->count();
        }, 3);
    }

    /** Nombor order daripada QR e-Invois pada label atau resit. */
    public static function number(string $code): ?string
    {
        return preg_match('~/e/[a-z0-9]{8}/(\d{1,9})(?:\?r=[0-9a-f]+)?$~', trim($code), $m) ? $m[1] : null;
    }

    /** Cari apa yang diimbas: tracking, nombor order marketplace, atau nombor order kita. */
    public static function find(string $code): Order|PickList|null
    {
        // QR e-Invois pada label yang sama mungkin terimbas dulu.
        $s = self::number($code) ?? ltrim(trim($code), '#');
        if ($s === '') {
            return null;
        }
        $hit = Order::where(fn ($q) => $q->where('tracking', $s)->orWhere('ext', $s))->orderByDesc('id')->limit(5)->get();
        if ($hit->isEmpty() && ctype_digit($s) && strlen($s) < 10) {
            $hit = Order::where('number', (int) $s)->limit(1)->get();
        }
        if ($hit->isNotEmpty()) {
            // Tracking lama boleh diguna semula oleh courier, jadi yang masih perlu dipack didahulukan.
            return $hit->first(fn ($o) => $o->isOpen()) ?? $hit->first();
        }

        return preg_match('/^PL-?(\d{1,9})$/i', $s, $m) ? PickList::where('number', (int) $m[1])->first() : null;
    }

    /** Kenapa order ni tak boleh dipack, atau null kalau boleh. */
    public static function refuse(Order $o): ?string
    {
        $v = ['n' => $o->number];
        if (in_array($o->status, Order::VOID, true)) {
            return $o->status === 'cancelled' ? __('Stop. Order #:n is cancelled, so do not send it.', $v) : __('Order #:n has been returned.', $v);
        }
        if ($o->wantsCancel()) {
            return __('Stop. The buyer wants to cancel order #:n. Answer the request first.', $v);
        }
        if ($o->status === 'ready') {
            $e = $o->events()->with('user')->where('kind', 'ready')->first();

            return $e?->user ? __('Order #:n was already packed by :who.', $v + ['who' => $e->user->name]) : __('Order #:n is already packed.', $v);
        }
        if (! in_array($o->status, ['new', 'processing'], true)) {
            return __('Order #:n has already left the shop.', $v);
        }
        if ($o->hold) {
            return __('Order #:n needs attention: :why', $v + ['why' => Order::holdNames()[$o->hold]]);
        }

        return $o->ext_status === 'ON_HOLD' ? __('The marketplace is still holding order #:n. Try again later.', $v) : null;
    }

    /**
     * Tandakan siap dipack. Bilangan disemak semula di sini, bukan dalam telefon sahaja.
     *
     * @param  array<int,int>  $count  id barang dalam order => unit yang dikira
     */
    public static function pack(Order $o, array $count, int $hand, User $by): void
    {
        DB::transaction(function () use ($o, $count, $hand, $by) {
            $o = Order::lockForUpdate()->findOrFail($o->id);
            if ($why = self::refuse($o)) {
                throw ValidationException::withMessages(['order' => $why]);
            }
            $items = OrderPart::rows()->where('orders.id', $o->id)->selectRaw('order_parts.id, '.OrderPart::UNITS.' as n')->pluck('n', 'id')->map(fn ($n) => (int) $n);
            if ($items->isEmpty() || $items->diffAssoc($count)->isNotEmpty() || array_diff_key($count, $items->all())) {
                throw ValidationException::withMessages(['count' => __('The count does not match order #:n. Check the parcel again.', ['n' => $o->number])]);
            }
            $o->status === 'new' && OrderDesk::advance([$o->id], 'new', $by);
            if (! OrderDesk::advance([$o->id], 'processing', $by)) {
                throw ValidationException::withMessages(['order' => __('Order #:n could not be packed. Open it to see why.', ['n' => $o->number])]);
            }
            $hand = min($hand, (int) $items->sum());
            OrderEvent::where('order_id', $o->id)->where('kind', 'ready')->latest('id')->first()?->update(['note' => $hand ? __(':n of :all units counted by hand', ['n' => $hand, 'all' => $items->sum()]) : __('All units scanned')]);
        }, 3);
    }

    private static function need(PickList $l): Collection
    {
        return self::rows([$l->id])->selectRaw('order_parts.product_id, sum('.OrderPart::UNITS.') as need, count(distinct orders.id) as orders')->groupBy('order_parts.product_id')->get()->keyBy('product_id');
    }

    private static function rows($lists)
    {
        return OrderPart::rows()->whereIn('orders.pick_list_id', $lists)->whereNotIn('orders.status', Order::VOID);
    }
}
