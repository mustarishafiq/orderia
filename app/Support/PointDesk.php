<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PointMove;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mata ganjaran: pelanggan dapat mata bila order selesai, dan menukarnya kepada kod diskaun yang hanya dia boleh guna.
 * Kod tu melalui PriceDesk macam kod lain, jadi ia berfungsi di kedai online, order manual dan kaunter.
 *
 * Bermula dalam keadaan tutup, sebab ia memberi duit kedai.
 */
class PointDesk
{
    /** Berapa hari kod daripada mata boleh digunakan. Kalau tak guna, matanya balik. */
    public const DAYS = 60;

    /** Huruf dan nombor yang tak mudah tersalah baca. */
    private const LETTERS = '2346789ABCDEFGHJKLMNPQRTUVWXYZ';

    /** @return object{on:bool,rate:int,value:int,min:int,months:?int} */
    public static function prefs(?Team $t): object
    {
        return (object) (($t?->settings['points'] ?? []) + ['on' => false, 'rate' => 1, 'value' => 100, 'min' => 100, 'months' => 12]);
    }

    public static function save(Team $t, array $p): void
    {
        DB::transaction(function () use ($t, $p) {
            $row = Team::lockForUpdate()->find($t->id);
            $row->update(['settings' => ['points' => $p] + ($row->settings ?? [])]);
        });
        $t->refresh();
    }

    private static function team(): ?Team
    {
        return Team::find(app(Tenant::class)->id);
    }

    /** Nilai mata dalam sen. */
    public static function worth(int $points, object $p): int
    {
        return $points > 0 ? intdiv($points * 100, $p->value) : 0;
    }

    /** Berapa RM bulat yang pelanggan boleh tukar sekarang. */
    public static function most(int $points, object $p): int
    {
        return $p->on && $points >= $p->min ? intdiv(max(0, $points), $p->value) : 0;
    }

    /** Paling sedikit RM bulat yang boleh ditukar. */
    public static function least(object $p): int
    {
        return max(1, (int) ceil($p->min / $p->value));
    }

    /** Harga barang selepas diskaun. Pos tak dapat mata. */
    public static function due(Order $o, int $rate, int $refunded = 0): int
    {
        return in_array($o->status, Order::VOID, true) ? 0 : intdiv(max(0, $o->subtotal - $o->discount - $refunded) * $rate, 100);
    }

    // ---------- dapat ----------

    /** Order dah selesai. Order marketplace tak dikira, sebab pembelinya tak boleh guna kod kedai. */
    public static function earn(Collection|array $orders, ?User $by = null): void
    {
        $p = self::prefs(self::team());
        if (! $p->on) {
            return;
        }
        $all = Order::whereIn('id', $orders)->where('status', 'done')->whereNull('ext')->whereNotNull('customer_id')
            ->whereNotIn('id', PointMove::where('kind', 'earn')->whereIn('order_id', $orders)->select('order_id'))
            ->withSum(['returns as refunded' => fn ($q) => $q->whereNotNull('refunded_at')], 'refund')->orderBy('id')->get();
        $rows = $all->map(fn ($o) => ['team_id' => $o->team_id, 'customer_id' => $o->customer_id, 'order_id' => $o->id, 'user_id' => $by?->id, 'kind' => 'earn',
            'points' => self::due($o, $p->rate, (int) $o->refunded), 'rate' => $p->rate, 'created_at' => now()])->filter(fn ($x) => $x['points'] > 0);
        PointMove::insert($rows->values()->all());
        foreach ($rows->groupBy('customer_id')->map->sum('points')->sortKeys() as $id => $n) {
            Customer::whereKey($id)->increment('points', $n);
        }
    }

    /** Barang atau duit dipulangkan: mata order tu dikira semula dan lebihannya ditarik balik. */
    public static function settle(Order $o, ?User $by = null): void
    {
        $old = PointMove::where('order_id', $o->id)->whereIn('kind', ['earn', 'take'])->orderBy('id')->get();
        if (! $first = $old->firstWhere('kind', 'earn')) {
            return;
        }
        $n = self::due($o->fresh(), $first->rate, (int) $o->returns()->whereNotNull('refunded_at')->sum('refund')) - (int) $old->sum('points');
        $n < 0 && self::move(Customer::lockForUpdate()->findOrFail($first->customer_id), 'take', $n, ['order_id' => $o->id, 'user_id' => $by?->id]);
    }

    // ---------- tukar ----------

    /** Kod daripada mata yang belum digunakan. */
    public static function codes(Customer $c): Builder
    {
        return self::unused(Coupon::running()->where('customer_id', $c->id))->orderByDesc('id');
    }

    private static function unused(Builder $q): Builder
    {
        return $q->whereDoesntHave('orders', fn ($o) => $o->where('status', '!=', 'cancelled'));
    }

    /** Tukar mata kepada kod diskaun. Kod lama yang belum digunakan boleh dipulangkan dulu supaya semua mata ada dalam satu kod. */
    public static function swap(Customer $c, int $rm, ?User $by = null, bool $fresh = false): Coupon
    {
        return DB::transaction(function () use ($c, $rm, $by, $fresh) {
            $p = self::prefs(self::lock());
            $c = Customer::lockForUpdate()->findOrFail($c->id);
            $p->on || self::no(__('Reward points are turned off.'));
            if ($fresh) {
                self::codes($c)->get()->each(fn ($k) => self::giveBack($k, $c, $by));
            }
            $most = self::most($c->points, $p);
            $most || self::no(__('There are not enough points to exchange yet.'));
            $rm >= self::least($p) || self::no(__('Exchange at least RM:n.', ['n' => number_format(self::least($p))]));
            $rm <= $most || self::no(__('The points are only enough for RM:n.', ['n' => number_format($most)]));
            do {
                $code = 'MATA'.collect(range(1, 6))->map(fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)])->implode('');
            } while (Coupon::where('code', $code)->exists());
            // Belian minimum sama dengan nilai kod, supaya tiada mata yang terbuang.
            $k = Coupon::create(['customer_id' => $c->id, 'code' => $code, 'off_kind' => 'rm', 'off_value' => $rm * 100, 'min_spend' => $rm * 100, 'max_uses' => 1,
                'starts_on' => today(), 'ends_on' => today()->addDays(self::DAYS)]);
            self::move($c, 'spend', -$rm * $p->value, ['coupon_id' => $k->id, 'user_id' => $by?->id]);

            return $k;
        }, 3);
    }

    /** Pelanggan ubah fikiran sebelum kod digunakan. */
    public static function undo(Coupon $k, ?User $by = null): void
    {
        DB::transaction(function () use ($k, $by) {
            self::lock();
            $c = Customer::lockForUpdate()->findOrFail($k->customer_id);
            $k = self::unused(Coupon::whereKey($k->id)->where('active', true))->first() ?? self::no(__('This code has already been used.'));
            self::giveBack($k, $c, $by);
        }, 3);
    }

    private static function giveBack(Coupon $k, Customer $c, ?User $by): void
    {
        $k->update(['active' => false]);
        $n = -(int) PointMove::where('coupon_id', $k->id)->sum('points');
        $n > 0 && self::move($c, 'back', $n, ['coupon_id' => $k->id, 'user_id' => $by?->id]);
    }

    /** Apa yang pembeli nampak di halaman ordernya. Baki hanya ditunjuk selepas order tu selesai, supaya orang yang sekadar tahu nombor telefon tak boleh melihat atau menukarnya. */
    public static function card(Order $o, Team $t): ?object
    {
        $p = self::prefs($t);
        $c = $p->on && ! in_array($o->status, Order::VOID, true) ? $o->customer()->first() : null;
        $done = $o->status === 'done';
        $gain = $done ? (int) PointMove::where('order_id', $o->id)->sum('points') : self::due($o, $p->rate);

        return $c && ($done || $gain) ? (object) ['p' => $p, 'c' => $c, 'done' => $done, 'gain' => $gain, 'codes' => $done ? self::codes($c)->limit(5)->get() : collect(), 'most' => self::most($c->points, $p)] : null;
    }

    /** Untuk borang order dan kaunter. Mata dalam kod yang belum digunakan turut dikira, sebab kod tu diganti bila ditukar semula. */
    public static function brief(Customer $c, ?Team $t): ?array
    {
        $p = self::prefs($t);
        if (! $p->on) {
            return null;
        }
        $n = $c->points - (int) PointMove::whereIn('coupon_id', self::codes($c)->reorder()->pluck('id'))->sum('points');

        return ['n' => $n, 'worth' => self::worth($n, $p), 'most' => self::most($n, $p), 'least' => self::least($p), 'min' => $p->min, 'url' => route('points.swap', $c)];
    }

    // ---------- lain-lain ----------

    public static function adjust(Customer $c, int $n, ?string $note, User $by): void
    {
        DB::transaction(function () use ($c, $n, $note, $by) {
            $c = Customer::lockForUpdate()->findOrFail($c->id);
            $n < 0 && $c->points + $n < 0 && self::no(__('This customer only has :n points.', ['n' => number_format($c->points)]), 'points');
            self::move($c, 'adjust', $n, ['note' => $note, 'user_id' => $by->id]);
        }, 3);
    }

    /** Pulangkan mata daripada kod yang tamat tanpa digunakan, dan luputkan mata pelanggan yang dah lama tak membeli. */
    public static function tidy(Team $t): int
    {
        $n = 0;
        foreach (self::unused(Coupon::whereNotNull('customer_id')->where('active', true)->whereDate('ends_on', '<', today()))->orderBy('id')->get() as $k) {
            self::undo($k);
            $n++;
        }
        $p = self::prefs($t);
        if ($p->on && $p->months) {
            $old = fn (Builder $q) => $q->where('points', '>', 0)->whereNotIn('id', PointMove::whereIn('kind', ['earn', 'adjust', 'back'])->where('created_at', '>=', now()->subMonths($p->months))->select('customer_id'));
            foreach ($old(Customer::query())->orderBy('id')->pluck('id') as $id) {
                DB::transaction(function () use ($id, $old, &$n) {
                    if ($c = $old(Customer::whereKey($id))->lockForUpdate()->first()) {
                        self::move($c, 'expire', -$c->points);
                        $n++;
                    }
                }, 3);
            }
        }

        return $n;
    }

    private static function move(Customer $c, string $kind, int $n, array $x = []): void
    {
        PointMove::create($x + ['customer_id' => $c->id, 'kind' => $kind, 'points' => $n]);
        $c->points += $n;
        Customer::whereKey($c->id)->increment('points', $n);
        $c->syncOriginalAttribute('points');
    }

    /** Kunci yang sama dengan order baru, supaya kod tak boleh digunakan dan dipulangkan serentak. */
    private static function lock(): Team
    {
        return Team::lockForUpdate()->findOrFail(app(Tenant::class)->id);
    }

    private static function no(string $why, string $key = 'rm'): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
