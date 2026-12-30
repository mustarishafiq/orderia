<?php

namespace App\Support;

use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Team;
use App\Models\TillShift;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stok setiap gudang, pemindahan antara gudang, dan gudang itu sendiri.
 *
 * Baris produk mesti dikunci dulu sebelum stoknya di mana-mana gudang disentuh. Kunci tu
 * melindungi semua gudang sekali gus, jadi jumlah pada produk sentiasa sama dengan jumlah gudang.
 */
class StockDesk
{
    /** Jenis produk paling banyak dalam satu pemindahan. */
    public const MAX = 200;

    /** Tambah atau tolak stok satu produk yang dah dikunci. */
    public static function put(Product $p, int $warehouse, int $hand, int $held = 0): Stock
    {
        $s = Stock::lockForUpdate()->firstOrNew(['product_id' => $p->id, 'warehouse_id' => $warehouse], ['team_id' => $p->team_id]);
        $s->fill(['on_hand' => $s->on_hand + $hand, 'reserved' => $s->reserved + $held])->save();
        $p->update(['on_hand' => $p->on_hand + $hand, 'reserved' => $p->reserved + $held]);

        return $s;
    }

    /** Tempat produk disimpan di satu gudang. Kosong bermaksud buang. */
    public static function shelf(Product $p, int $warehouse, ?string $shelf): void
    {
        DB::transaction(function () use ($p, $warehouse, $shelf) {
            $p = Product::physical()->lockForUpdate()->findOrFail($p->id);
            $s = Stock::firstOrNew(['product_id' => $p->id, 'warehouse_id' => $warehouse]);
            ($s->exists || $shelf !== null) && $s->fill(['shelf' => $shelf])->save();
        }, 3);
    }

    /**
     * Stok keluar dari gudang asal serta-merta. Ia hanya boleh dijual semula bila sampai.
     *
     * @param  array<int,int>  $qty  id produk => unit
     */
    public static function send(int $from, int $to, array $qty, array $d, User $by): Transfer
    {
        $t = DB::transaction(function () use ($from, $to, $qty, $d, $by) {
            $team = Team::lockForUpdate()->findOrFail($by->team_id);
            if (! empty($d['token']) && $old = Transfer::where('token', $d['token'])->first()) {
                return $old;
            }
            $open = Warehouse::open()->pluck('id');
            if ($from === $to || ! $open->contains($from) || ! $open->contains($to)) {
                self::no('to', __('Choose two different warehouses.'));
            }
            $products = Product::physical()->whereIn('id', array_keys($qty))->with(['stocks' => fn ($q) => $q->lockForUpdate()])->orderBy('id')->lockForUpdate()->get();
            if (! $qty || $products->count() !== count($qty)) {
                self::no('items', __('Choose at least one product.'));
            }
            $t = Transfer::create(['number' => $team->next_transfer, 'token' => $d['token'] ?? null, 'from_id' => $from, 'to_id' => $to, 'user_id' => $by->id, 'note' => $d['note'] ?? null]);
            $team->increment('next_transfer');
            foreach ($products as $p) {
                $n = $qty[$p->id];
                if ($n < 1 || $n > $p->freeAt($from)) {
                    self::no('items', __('Only :n units of :p can be moved. The rest are promised to orders.', ['n' => number_format(max(0, $p->freeAt($from))), 'p' => trim("$p->name $p->variant")]));
                }
                $t->items()->create(['product_id' => $p->id, 'qty' => $n]);
                self::log($p, $t, $from, -$n, $by);
            }

            return $t;
        }, 3);
        // Kawan sekedai yang bawa sendiri tak perlu dua langkah.
        if (! empty($d['now']) && $t->status === 'sent') {
            self::arrive($t, $t->items()->pluck('qty', 'id')->all(), $by);
        }

        return $t->refresh();
    }

    /**
     * Barang sampai. Unit yang kurang dianggap hilang di jalan.
     *
     * @param  array<int,int>  $got  id baris => unit yang sampai
     * @return int order menunggu yang kini cukup stok
     */
    public static function arrive(Transfer $t, array $got, User $by): int
    {
        return self::finish($t, 'done', $by, function (int $id, int $qty) use ($got) {
            $n = $got[$id] ?? 0;
            ($n < 0 || $n > $qty) && self::no('got', __('More units than were sent.'));

            return $n;
        });
    }

    /** Batal: semua unit balik ke gudang asal. */
    public static function undo(Transfer $t, User $by): int
    {
        return self::finish($t, 'cancelled', $by, fn (int $id, int $qty) => $qty);
    }

    private static function finish(Transfer $t, string $to, User $by, callable $count): int
    {
        $in = DB::transaction(function () use ($t, $to, $by, $count) {
            $t = Transfer::lockForUpdate()->findOrFail($t->id);
            $t->status === 'sent' || self::no('status', __('This move is already finished.'));
            $lines = $t->items()->get()->keyBy('product_id');
            $in = [];
            foreach (Product::whereIn('id', $lines->keys())->orderBy('id')->lockForUpdate()->get() as $p) {
                $i = $lines[$p->id];
                $n = $count($i->id, $i->qty);
                $to === 'done' && $i->update(['got' => $n]);
                if ($n) {
                    self::log($p, $t, $to === 'done' ? $t->to_id : $t->from_id, $n, $by);
                    $in[] = $p->id;
                }
            }
            $t->update(['status' => $to, 'done_at' => now(), 'receiver_id' => $by->id]);

            return $in;
        }, 3);

        return $in ? OrderDesk::fill($in) : 0;
    }

    private static function log(Product $p, Transfer $t, int $warehouse, int $n, User $by): void
    {
        $s = self::put($p, $warehouse, $n);
        StockMove::create(['product_id' => $p->id, 'warehouse_id' => $warehouse, 'transfer_id' => $t->id, 'user_id' => $by->id, 'kind' => 'move', 'qty' => $n, 'balance' => $s->on_hand]);
    }

    // ---------- gudang ----------

    public static function add(array $d): Warehouse
    {
        return Warehouse::create($d + ['rank' => 1 + (int) Warehouse::max('rank')]);
    }

    /** Naikkan satu tempat dalam susunan. Yang paling atas ialah gudang utama. */
    public static function raise(Warehouse $w): void
    {
        DB::transaction(function () use ($w) {
            Team::lockForUpdate()->findOrFail($w->team_id);
            $ids = Warehouse::open()->pluck('id')->all();
            $at = array_search($w->id, $ids, true);
            if ($at) {
                [$ids[$at - 1], $ids[$at]] = [$ids[$at], $ids[$at - 1]];
            }
            foreach ($ids as $i => $id) {
                Warehouse::whereKey($id)->update(['rank' => $i]);
            }
        }, 3);
    }

    /** Hanya gudang yang dah kosong boleh ditutup, supaya tiada stok atau order yang hilang dari pandangan. */
    public static function close(Warehouse $w): void
    {
        DB::transaction(function () use ($w) {
            Team::lockForUpdate()->findOrFail($w->team_id);
            Warehouse::open()->count() < 2 && self::no('warehouse', __('You need at least one warehouse.'));
            $n = (int) Stock::where('warehouse_id', $w->id)->sum('on_hand');
            $n && self::no('warehouse', __('Move the :n units out of :w first.', ['n' => number_format($n), 'w' => $w->name]));
            Transfer::where('status', 'sent')->where(fn ($q) => $q->where('to_id', $w->id)->orWhere('from_id', $w->id))->exists() && self::no('warehouse', __('Stock is still on the way for :w.', ['w' => $w->name]));
            Order::where('warehouse_id', $w->id)->whereIn('status', ['new', 'processing', 'ready'])->exists() && self::no('warehouse', __('Some open orders are still sent from :w.', ['w' => $w->name]));
            TillShift::open()->where('warehouse_id', $w->id)->exists() && self::no('warehouse', __('Close the counter shift at :w first.', ['w' => $w->name]));
            $w->update(['active' => false]);
            // Yang paling atas mesti sentiasa bernombor 0.
            Warehouse::open()->pluck('id')->each(fn ($id, $i) => Warehouse::whereKey($id)->update(['rank' => $i]));
            MarketShop::where('warehouse_id', $w->id)->update(['warehouse_id' => null]);
            User::where('team_id', $w->team_id)->where('warehouse_id', $w->id)->update(['warehouse_id' => null]);
        }, 3);
    }

    private static function no(string $key, string $why): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
