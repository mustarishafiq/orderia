<?php

namespace App\Support;

use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\SubBill;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Keadaan langganan satu kedai sekarang.
 *
 * free: percuma tanpa had. trial: tempoh percuma. active: dah bayar. grace: baru tamat, semua masih jalan.
 * locked: tamat. Data masih boleh dibaca dan dimuat turun, tapi tiada yang baru boleh dibuat.
 */
final readonly class Sub
{
    /** @param Collection<int, SubBill> $live tempoh berbayar yang belum tamat, ikut susunan */
    private function __construct(public string $state, public ?Carbon $end, public ?SubBill $now, public Collection $live, public ?Plan $plan, public ?Carbon $lock = null) {}

    public static function of(Team $t): self
    {
        $none = collect();
        $p = Platform::mine();
        if ($t->blocked_at) {
            return new self('locked', null, null, $none, null);
        }
        if (! $p->on || $t->sub === 'free') {
            return new self('free', null, null, $none, null);
        }
        $bills = SubBill::withoutGlobalScope('team')->where('team_id', $t->id)->where('status', 'paid')->whereNotNull('until_at')->with('plan')->orderBy('from_at')->orderBy('id')->get();
        $live = $bills->filter(fn ($b) => $b->end()->isFuture())->values();
        if ($live->isNotEmpty()) {
            $now = $live->first();

            return new self('active', $live->max(fn ($b) => $b->end()), $now, $live, $now->plan);
        }
        if ($t->trial_ends_at?->isFuture()) {
            return new self('trial', $t->trial_ends_at, null, $none, null);
        }
        $last = $bills->sortBy(fn ($b) => $b->end())->last();
        $end = $last ? max($last->end(), $t->trial_ends_at ?? $last->end()) : $t->trial_ends_at;
        // Hari tambahan hanya untuk kedai yang pernah membayar.
        $lock = $last?->end()->copy()->addDays($p->grace_days);

        return new self($lock?->isFuture() ? 'grace' : 'locked', $end, $last, $none, $last?->plan, $lock ?? $end);
    }

    /** Keadaan kedai orang yang sedang log masuk. SetTenant dah kira untuk permintaan ni. */
    public static function here(): self
    {
        return request()->attributes->get('sub') ?? self::of(auth()->user()->team);
    }

    public function locked(): bool
    {
        return $this->state === 'locked';
    }

    /** Berapa hari lagi, termasuk hari ini. */
    public function days(): int
    {
        return $this->end ? max(0, (int) ceil(now()->diffInMinutes($this->end) / 1440)) : 0;
    }

    /** Hari terakhir. Tempoh tamat tepat tengah malam, jadi hari sebelumnya yang ditunjuk. */
    public static function last(Carbon $end): Carbon
    {
        return $end->copy()->subSecond();
    }

    public function name(): string
    {
        return ['free' => __('Free'), 'trial' => __('Free trial'), 'active' => __('Active'), 'grace' => __('Payment due'), 'locked' => __('Ended')][$this->state];
    }

    /** Bilangan yang dipakai sekarang: order 30 hari, staf dan kedai marketplace. @return array{orders:int,staff:int,shops:int} */
    public static function used(Team $t): array
    {
        return [
            'orders' => Order::withoutGlobalScope('team')->where('team_id', $t->id)->whereNotIn('status', Order::VOID)->where('created_at', '>=', now()->subDays(30))->count(),
            'staff' => User::where('team_id', $t->id)->where('active', true)->staff()->count(),
            'shops' => MarketShop::withoutGlobalScope('team')->where('team_id', $t->id)->open()->count(),
        ];
    }

    /** Kenapa pelan ni terlalu kecil untuk kedai. Kosong bermaksud muat. */
    public static function tooSmall(Plan $p, array $used): ?string
    {
        return match (true) {
            $p->orders !== null && $used['orders'] > $p->orders => __('You had :n orders in the last 30 days.', ['n' => number_format($used['orders'])]),
            $p->staff !== null && $used['staff'] > $p->staff => __('You have :n staff logins. Close some first.', ['n' => $used['staff']]),
            $p->shops !== null && $used['shops'] > $p->shops => __('You have :n marketplace shops. Disconnect some first.', ['n' => $used['shops']]),
            default => null,
        };
    }

    /** Ayat penolakan kalau had staf atau kedai marketplace dah penuh. @param string $what staff atau shops */
    public static function full(Team $t, string $what, int $more = 1): ?string
    {
        $p = self::of($t)->plan;
        if (! $p || $p->$what === null || self::used($t)[$what] + $more <= $p->$what) {
            return null;
        }

        return $what === 'staff' ? __('The :p plan covers :n staff logins. Move to a bigger plan to add more.', ['p' => $p->name, 'n' => $p->staff]) : __('The :p plan covers :n marketplace shops. Move to a bigger plan to add more.', ['p' => $p->name, 'n' => $p->shops]);
    }

    /** Untuk kerja berjadual dan halaman awam, bila hanya nombor kedai diketahui. */
    public static function shut(int $team): bool
    {
        return ($t = Team::find($team)) && self::of($t)->locked();
    }
}
