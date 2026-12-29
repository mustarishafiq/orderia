<?php

namespace App\Support;

use App\Models\CommissionPayout;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Komisen ejen dan staf jualan.
 *
 * Kadar disalin ke dalam order masa order dibuat. Komisen sedia dibayar bila parcel sampai, duit dah masuk dan tiada pulangan yang belum selesai.
 * Setiap order ingat berapa yang dah dibayar. Kalau barang dipulangkan selepas itu, bezanya jadi negatif dan ditolak daripada bayaran seterusnya.
 */
class Commission
{
    /** Komisen semasa. Order batal dan order yang balik semua tiada komisen. */
    public const NET = "(case when orders.status in ('cancelled', 'returned') then 0 else orders.commission end)";

    public const DUE = '('.self::NET.' - orders.commission_paid)';

    /** Had satu bayaran. */
    public const MAX = 5000;

    // ---------- kadar ----------

    /** Kadar biasa kedai. */
    public static function usual(Team $t): object
    {
        return (object) (($t->settings['commission'] ?? null) ?: ['com_kind' => 'percent', 'com_value' => 0]);
    }

    public static function saveUsual(Team $t, array $rate): void
    {
        DB::transaction(function () use ($t, $rate) {
            $row = Team::lockForUpdate()->find($t->id);
            $row->update(['settings' => ['commission' => $rate] + ($row->settings ?? [])]);
        });
        $t->refresh();
    }

    /** Kadar khas produk didahulukan, kemudian kadar penjual, kemudian kadar kedai. */
    public static function rate(Seller $s, ?Product $p, Team $t): object
    {
        return $p?->com_kind ? $p : ($s->com_kind ? $s : self::usual($t));
    }

    /** @param object{com_kind:?string,com_value:?int} $r */
    public static function say(object $r): string
    {
        return $r->com_kind === 'unit' ? __(':rm per unit', ['rm' => rm((int) $r->com_value)]) : rtrim(rtrim(number_format($r->com_value / 100, 2, '.', ''), '0'), '.').'%';
    }

    // ---------- order ----------

    /** Salin kadar sekarang ke dalam order, kemudian kira. Dipanggil dalam transaksi yang memegang order. */
    public static function stamp(Order $o): void
    {
        $s = $o->seller_id ? Seller::find($o->seller_id) : null;
        $t = $s ? Team::find($o->team_id) : null;
        foreach ($o->items()->with('product')->get() as $i) {
            $r = $s ? self::rate($s, $i->product, $t) : null;
            $i->update(['com_kind' => $r?->com_kind, 'com_value' => $r?->com_value]);
        }
        self::settle($o);
    }

    /** Kira semula selepas barang atau duit dipulangkan. */
    public static function settle(Order $o): void
    {
        $o->update(['commission' => $o->seller_id ? self::worth($o) : 0]);
    }

    /** Peratus dikira atas harga barang selepas diskaun dan duit yang dipulangkan, tanpa pos. Kadar seunit ikut unit yang tak balik. */
    private static function worth(Order $o): int
    {
        $items = $o->items()->get();
        $lost = $back = [];
        foreach ($o->returns()->where('status', '!=', 'cancelled')->with('items')->get() as $r) {
            $w = $r->items->sum(fn ($x) => $x->qty * ($items->find($x->order_item_id)->price ?? 0));
            foreach ($r->items as $x) {
                if ($r->refunded_at && $w) {
                    $lost[$x->order_item_id] = ($lost[$x->order_item_id] ?? 0) + $r->refund * $x->qty * ($items->find($x->order_item_id)->price ?? 0) / $w;
                }
                if ($r->received_at) {
                    $back[$x->order_item_id] = ($back[$x->order_item_id] ?? 0) + $x->good + $x->damaged;
                }
            }
        }

        return (int) $items->sum(function ($i) use ($o, $lost, $back) {
            if ($i->com_kind === 'unit') {
                return $i->com_value * max(0, $i->qty - ($back[$i->id] ?? 0));
            }
            $sold = $o->subtotal ? $i->price * $i->qty * max(0, $o->subtotal - $o->discount) / $o->subtotal : 0;

            return (int) round(max(0, $sold - ($lost[$i->id] ?? 0)) * $i->com_value / 10000);
        });
    }

    /** Tukar atau buang penjual selepas order dibuat. Kadar hari ini dipakai. */
    public static function assign(Order $o, ?Seller $s, User $by): void
    {
        DB::transaction(function () use ($o, $s, $by) {
            $o = Order::lockForUpdate()->findOrFail($o->id);
            if ($o->seller_id === $s?->id) {
                return;
            }
            if ($o->commission_paid) {
                throw ValidationException::withMessages(['seller' => __('Commission for this order was already paid. Undo that payment first.')]);
            }
            $o->update(['seller_id' => $s?->id]);
            self::stamp($o);
            OrderDesk::log($o->id, $by, 'seller', $s->name ?? __('No seller'));
        }, 3);
    }

    /** @return array{0:string,1:string} keadaan komisen satu order dan warnanya */
    public static function state(Order $o): array
    {
        $net = $o->commissionNow();

        return match (true) {
            $net === $o->commission_paid => $net ? [__('Commission paid'), 'b-ok'] : [__('No commission'), ''],
            $net < $o->commission_paid => [__('To be taken back'), 's-out'],
            $o->status !== 'done' => [__('Waiting for delivery'), 's-low'],
            ! $o->paid_at => [__('Waiting for the money'), 's-low'],
            $o->returns->contains(fn ($r) => in_array($r->status, ['waiting', 'refund'], true)) => [__('Return not finished'), 's-low'],
            default => [__('Ready to pay'), 'o-new'],
        };
    }

    // ---------- senarai ----------

    /** Order yang komisennya boleh dibayar sekarang, termasuk yang perlu ditolak balik. $to ialah saat pertama selepas tempoh. */
    public static function ready(?int $seller = null, ?Carbon $to = null): Builder
    {
        return Order::whereNotNull('orders.seller_id')->when($seller, fn ($q) => $q->where('orders.seller_id', $seller))
            ->where(fn ($q) => $q->whereRaw(self::DUE.' < 0')->orWhere(fn ($w) => $w->whereRaw(self::DUE.' > 0')->where('orders.status', 'done')->whereNotNull('orders.paid_at')
                ->when($to, fn ($x) => $x->where('orders.done_at', '<', $to))->whereDoesntHave('returns', fn ($r) => $r->whereIn('status', ['waiting', 'refund']))));
    }

    /** Order yang komisennya belum boleh dibayar. */
    public static function waiting(?int $seller = null): Builder
    {
        return Order::whereNotNull('orders.seller_id')->when($seller, fn ($q) => $q->where('orders.seller_id', $seller))->whereRaw(self::DUE.' > 0')
            ->where(fn ($q) => $q->where('orders.status', '!=', 'done')->orWhereNull('orders.paid_at')->orWhereHas('returns', fn ($r) => $r->whereIn('status', ['waiting', 'refund'])));
    }

    /**
     * Angka setiap penjual bagi satu bulan, ikut tarikh order dibuat. ready dan waiting ialah baki semasa.
     *
     * @return Collection<int,object{n:int,sales:int,commission:int,ready:int,waiting:int}>
     */
    public static function figures(Carbon $from, Carbon $to, ?int $seller = null): Collection
    {
        $in = fn () => Order::whereNotNull('orders.seller_id')->when($seller, fn ($q) => $q->where('orders.seller_id', $seller))->whereNotIn('orders.status', Order::VOID)->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $to);
        $out = [];
        $add = function ($q, string $sums) use (&$out) {
            foreach ($q->toBase()->selectRaw("orders.seller_id as id, $sums")->groupBy('orders.seller_id')->get() as $r) {
                $x = $out[$r->id] ??= (object) ['n' => 0, 'sales' => 0, 'commission' => 0, 'ready' => 0, 'waiting' => 0];
                foreach (array_diff_key((array) $r, ['id' => 1]) as $k => $v) {
                    $x->$k += (int) $v;
                }
            }
        };
        $add($in(), 'count(*) as n, sum(orders.subtotal - orders.discount) as sales, sum(orders.commission) as commission');
        $add($in()->join('order_returns as r', 'r.order_id', '=', 'orders.id')->whereNotNull('r.refunded_at')->where('r.status', '!=', 'cancelled'), '-sum(r.refund) as sales');
        $add(self::ready($seller), 'sum('.self::DUE.') as ready');
        $add(self::waiting($seller), 'sum('.self::DUE.') as waiting');

        return collect($out);
    }

    /** Bulan daripada alamat web, atau bulan ini. */
    public static function month(mixed $m): Carbon
    {
        $now = today()->startOfMonth();
        $c = is_string($m) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? Carbon::createFromFormat('!Y-m', $m) : $now;

        return $c->gt($now) ? $now : $c;
    }

    // ---------- bayaran ----------

    /** @param array{token:?string,expected:int,extra:int,extra_note:?string,paid_on:mixed,ref:?string} $d */
    public static function pay(Seller $s, ?Carbon $to, array $d, User $by): CommissionPayout
    {
        return DB::transaction(function () use ($s, $to, $d, $by) {
            // Dua orang yang bayar penjual yang sama serentak beratur di sini.
            Seller::lockForUpdate()->findOrFail($s->id);
            if ($d['token'] && $old = CommissionPayout::where('token', $d['token'])->first()) {
                return $old;
            }
            $orders = self::pick($s, $to)->lockForUpdate()->get(['orders.id', DB::raw(self::DUE.' as due')]);
            $sum = (int) $orders->sum('due');
            if ($orders->isEmpty() || $sum !== $d['expected']) {
                throw ValidationException::withMessages(['expected' => __('Some of these orders changed while you were here. Check the new total, then save again.')]);
            }
            if ($sum + $d['extra'] < 0) {
                throw ValidationException::withMessages(['extra' => __('The total to pay cannot be less than zero.')]);
            }
            $p = CommissionPayout::create(['seller_id' => $s->id, 'user_id' => $by->id, 'token' => $d['token'], 'orders' => $orders->count(), 'amount' => $sum,
                'extra' => $d['extra'], 'extra_note' => $d['extra'] ? $d['extra_note'] ?? null : null, 'paid_on' => $d['paid_on'], 'ref' => $d['ref'] ?? null]);
            foreach ($orders->chunk(500) as $part) {
                DB::table('commission_lines')->insert($part->map(fn ($o) => ['commission_payout_id' => $p->id, 'order_id' => $o->id, 'amount' => (int) $o->due])->values()->all());
                Order::whereIn('id', $part->pluck('id'))->update(['commission_paid' => DB::raw(self::NET)]);
            }

            return $p;
        }, 3);
    }

    /** Order yang masuk dalam satu bayaran. Yang perlu ditolak balik didahulukan supaya tak tertinggal. */
    public static function pick(Seller $s, ?Carbon $to): Builder
    {
        return self::ready($s->id, $to)->orderByRaw('case when '.self::DUE.' < 0 then 0 else 1 end')->orderBy('orders.id')->limit(self::MAX);
    }

    /** Tersalah rekod: komisen kembali jadi belum dibayar. */
    public static function undo(CommissionPayout $p): void
    {
        DB::transaction(function () use ($p) {
            Seller::lockForUpdate()->findOrFail($p->seller_id);
            $p = CommissionPayout::lockForUpdate()->findOrFail($p->id);
            $mine = DB::table('commission_lines')->where('commission_payout_id', $p->id)->select('order_id');
            if (DB::table('commission_lines')->where('commission_payout_id', '>', $p->id)->whereIn('order_id', $mine)->exists()) {
                throw ValidationException::withMessages(['status' => __('A later payment took back commission from this one. Undo the later payment first.')]);
            }
            foreach (DB::table('commission_lines')->where('commission_payout_id', $p->id)->orderBy('order_id')->get()->chunk(500) as $part) {
                Order::whereIn('id', $part->pluck('order_id'))->orderBy('id')->lockForUpdate()->pluck('id');
                foreach ($part->groupBy('amount') as $n => $same) {
                    Order::whereIn('id', $same->pluck('order_id'))->update(['commission_paid' => DB::raw('commission_paid - ('.(int) $n.')')]);
                }
            }
            $p->delete();
        }, 3);
    }
}
