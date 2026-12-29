<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderPart;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan belian daripada supplier. Kunci diambil ikut susunan: belian dulu, kemudian produk ikut id.
 * Stok hanya naik masa barang diterima, bukan masa dipesan.
 */
class PurchaseDesk
{
    /** Cadangan beli cukup untuk sebanyak hari ni, selepas barang sampai. */
    public const COVER = 30;

    /** Hari jualan yang dilihat untuk mengira kelajuan. */
    private const LOOK = 30;

    /** @param array<int,array{qty:int,cost:int}> $lines id produk => bilangan dan kos seunit */
    public static function save(?Purchase $p, array $d, array $lines, User $by): Purchase
    {
        return DB::transaction(function () use ($p, $d, $lines, $by) {
            if ($p) {
                $p = Purchase::lockForUpdate()->findOrFail($p->id);
                $p->canEdit() || self::no('status', __('This purchase can no longer be edited.'));
            } else {
                $team = Team::lockForUpdate()->findOrFail($by->team_id);
                if (! empty($d['token']) && $old = Purchase::where('token', $d['token'])->first()) {
                    return $old;
                }
                $p = new Purchase(['number' => $team->next_purchase, 'user_id' => $by->id]);
                $team->increment('next_purchase');
            }
            $supplier = empty($d['supplier_id']) ? null : Supplier::find($d['supplier_id']);
            if (! empty($d['supplier_id']) && (! $supplier || (! $supplier->active && $supplier->id !== $p->supplier_id))) {
                self::no('supplier_id', __('Choose a supplier.'));
            }
            // Produk yang dah tak dijual masih boleh kekal dalam belian yang sedia ada.
            $kept = $p->exists ? $p->items()->pluck('product_id')->all() : [];
            $ok = Product::physical()->whereIn('id', array_keys($lines))->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $kept))->count();
            if (! $lines || $ok !== count($lines)) {
                self::no('items', $lines ? __('One of the products is no longer sold. Choose again.') : __('Choose at least one product.'));
            }
            $sub = array_sum(array_map(fn ($l) => $l['qty'] * $l['cost'], $lines));
            $p->fill(array_intersect_key($d, array_flip(['shipping', 'expect_on', 'note', 'recost', 'token', 'warehouse_id'])) + ['supplier_id' => $supplier?->id, 'subtotal' => $sub, 'total' => $sub + ($d['shipping'] ?? 0)])->save();
            $p->items()->whereNotIn('product_id', array_keys($lines))->delete();
            foreach ($lines as $id => $l) {
                $p->items()->updateOrCreate(['product_id' => $id], ['qty' => $l['qty'], 'cost' => $l['cost']]);
            }
            // Belian yang dah dipesan: produk baru pun kena ingat suppliernya.
            $p->status === 'ordered' && self::remember($p);

            return $p;
        }, 3);
    }

    public static function order(Purchase $p): void
    {
        DB::transaction(function () use ($p) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            $p->status === 'draft' || self::no('status', __('This purchase was already ordered.'));
            $p->supplier_id || self::no('supplier_id', __('Choose a supplier.'));
            $p->update(['status' => 'ordered', 'ordered_at' => now(), 'expect_on' => $p->expect_on ?? today()->addDays($p->supplier->lead_days)]);
            self::remember($p);
        }, 3);
    }

    /**
     * Barang sampai. Yang elok masuk rak, yang rosak direkod sahaja dan masih ditunggu gantinya.
     *
     * @param  array<int,array{good:int,damaged:int}>  $seen  id baris belian => bilangan
     * @param  ?int  $warehouse  gudang yang menerima, atau ikut belian
     * @return int order menunggu yang kini cukup stok
     */
    public static function receive(Purchase $p, array $seen, string $token, ?string $note, User $by, ?int $warehouse = null): int
    {
        $in = DB::transaction(function () use ($p, $seen, $token, $note, $by, $warehouse) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if (PurchaseReceipt::where('purchase_id', $p->id)->where('token', $token)->exists()) {
                return [];
            }
            $p->isComing() || self::no('status', __('Nothing is on the way for this purchase.'));
            $w = Warehouse::pick($warehouse ?? $p->warehouse_id);
            $good = $bad = 0;
            $lines = $p->items()->with('product')->get()->keyBy('product_id');
            foreach ($lines as $i) {
                $g = $seen[$i->id]['good'] ?? 0;
                $b = $seen[$i->id]['damaged'] ?? 0;
                if ($g + $b > $i->left()) {
                    self::no('seen', __('More units than expected for :p.', ['p' => $i->product->name]));
                }
                $good += $g;
                $bad += $b;
            }
            $good + $bad || self::no('seen', __('Enter the units that arrived.'));
            $in = [];
            foreach (Product::whereIn('id', $lines->keys())->orderBy('id')->lockForUpdate()->get() as $x) {
                $i = $lines[$x->id];
                $g = $seen[$i->id]['good'] ?? 0;
                $i->update(['got' => $i->got + $g, 'damaged' => $i->damaged + ($seen[$i->id]['damaged'] ?? 0)]);
                if (! $g) {
                    continue;
                }
                $p->recost && $x->fill(['cost' => self::average($x, $g, self::landed($p, $i->cost))]);
                $s = StockDesk::put($x, $w->id, $g);
                StockMove::create(['product_id' => $x->id, 'warehouse_id' => $w->id, 'user_id' => $by->id, 'purchase_id' => $p->id, 'kind' => 'buy', 'qty' => $g, 'balance' => $s->on_hand, 'note' => $note]);
                $in[] = $x->id;
            }
            PurchaseReceipt::create(['purchase_id' => $p->id, 'warehouse_id' => $w->id, 'user_id' => $by->id, 'token' => $token, 'good' => $good, 'damaged' => $bad, 'note' => $note]);
            $all = $lines->every(fn ($i) => $i->left() === 0);
            $p->update($all ? ['status' => 'done', 'closed_at' => now()] : ['status' => 'partial']);

            return $in;
        }, 3);

        return $in ? OrderDesk::fill($in) : 0;
    }

    /** Baki tak akan sampai. Belian ditutup dengan apa yang dah ada. */
    public static function close(Purchase $p): void
    {
        DB::transaction(function () use ($p) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            $p->status === 'partial' || self::no('status', __('Only a purchase that has partly arrived can be closed.'));
            // Hutang ikut barang yang diterima sahaja.
            $p->update(['status' => 'done', 'closed_at' => now(), 'total' => $p->items->sum(fn ($i) => $i->got * $i->cost) + $p->shipping]);
        }, 3);
    }

    public static function cancel(Purchase $p): void
    {
        DB::transaction(function () use ($p) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            in_array($p->status, ['draft', 'ordered'], true) || self::no('status', __('Some goods already arrived. Close the purchase instead.'));
            $p->paid_at && self::no('status', __('Undo the payment first, then cancel.'));
            $p->update(['status' => 'cancelled', 'closed_at' => now()]);
        }, 3);
    }

    /** Kosong bermaksud buang rekod bayaran. */
    public static function pay(Purchase $p, ?int $sen, ?string $ref = null): void
    {
        DB::transaction(function () use ($p, $sen, $ref) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            in_array($p->status, ['draft', 'cancelled'], true) && self::no('status', __('Only a purchase that was ordered can be paid.'));
            $sen !== null && $p->paid_at && self::no('status', __('This purchase is already marked as paid.'));
            $p->update(['paid' => $sen, 'paid_ref' => $sen === null ? null : $ref, 'paid_at' => $sen === null ? null : now()]);
        }, 3);
    }

    /** Kos seunit selepas penghantaran dibahagi ikut nilai barang. */
    public static function landed(Purchase $p, int $cost): int
    {
        return $p->subtotal ? (int) round($cost * ($p->subtotal + $p->shipping) / $p->subtotal) : $cost;
    }

    /** Purata stok lama dan baru. Kos lama yang tak pernah diisi tak dikira. */
    private static function average(Product $x, int $n, int $cost): int
    {
        $old = $x->cost ? max(0, $x->on_hand) : 0;

        return (int) round(($old * $x->cost + $n * $cost) / ($old + $n));
    }

    private static function remember(Purchase $p): void
    {
        Product::whereIn('id', $p->items()->pluck('product_id'))->update(['supplier_id' => $p->supplier_id]);
    }

    /**
     * Produk yang patut dibeli sekarang, paling cepat habis dulu.
     *
     * @return Collection<int,object{p:Product,day:float,ready:int,coming:int,draft:int,days:?int,buy:int,cost:int}>
     */
    public static function needs(): Collection
    {
        $from = now()->subDays(self::LOOK);
        // Isi bundle yang terjual pun kena dibeli semula.
        $line = fn () => OrderPart::rows()->where('orders.team_id', app(Tenant::class)->id)->groupBy('order_parts.product_id')->selectRaw('order_parts.product_id as id, sum('.OrderPart::UNITS.') as n');
        $sold = $line()->whereNotIn('orders.status', Order::VOID)->where('orders.created_at', '>=', $from)->pluck('n', 'id');
        $wait = $line()->where('orders.status', 'new')->where('orders.stock_held', false)->pluck('n', 'id');
        $open = fn (array $s) => PurchaseItem::join('purchases as b', 'b.id', '=', 'purchase_items.purchase_id')->where('b.team_id', app(Tenant::class)->id)->whereIn('b.status', $s)
            ->groupBy('product_id')->selectRaw('product_id as id, sum(qty - got) as n')->toBase()->pluck('n', 'id');
        $coming = $open(Purchase::COMING);
        $draft = $open(['draft']);
        $lead = Supplier::pluck('lead_days', 'id');

        $list = Product::physical()->where('active', true)->get()->map(function ($p) use ($sold, $wait, $coming, $draft, $lead) {
            $day = ($sold[$p->id] ?? 0) / max(7, min(self::LOOK, (int) ceil($p->created_at->diffInDays(now()))));
            $come = (int) ($coming[$p->id] ?? 0);
            $ready = $p->free() - (int) ($wait[$p->id] ?? 0);
            $have = $ready + $come;
            $wd = $lead[$p->supplier_id] ?? 7;
            // Baki minimum disimpan sebagai lebihan, di atas apa yang terjual sementara menunggu barang.
            if ($have > $p->low_at + $day * $wd || (! $day && ! $p->low_at && $have >= 0)) {
                return null;
            }

            return (object) ['p' => $p, 'day' => $day, 'ready' => $ready, 'coming' => $come, 'draft' => (int) ($draft[$p->id] ?? 0), 'days' => $day ? (int) floor(max(0, $ready) / $day) : null,
                'buy' => max(1, (int) ceil($day * ($wd + self::COVER)) + max($p->low_at, $day ? 0 : 2 * $p->low_at) - $have), 'cost' => $p->cost];
        })->filter()->sortBy(fn ($x) => [$x->days ?? 9999, $x->p->name])->values();
        $last = self::lastCosts($list->pluck('p.id')->all());
        $list->each(fn ($x) => $x->cost = $last[$x->p->id] ?? $x->cost);

        return $list;
    }

    /** Harga supplier yang terakhir. Kos produk pula ialah purata, jadi tak sesuai untuk pesanan baru. */
    public static function lastCosts(?array $ids = null): array
    {
        $last = PurchaseItem::join('purchases as b', 'b.id', '=', 'purchase_items.purchase_id')->where('b.team_id', app(Tenant::class)->id)->whereNotIn('b.status', ['draft', 'cancelled'])
            ->when($ids !== null, fn ($q) => $q->whereIn('product_id', $ids))->groupBy('product_id')->selectRaw('max(purchase_items.id) as id')->toBase()->pluck('id');

        return PurchaseItem::whereIn('id', $last)->pluck('cost', 'product_id')->all();
    }

    private static function no(string $key, string $why): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
