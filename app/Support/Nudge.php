<?php

namespace App\Support;

use App\Mail\AlertMail;
use App\Models\Order;
use App\Models\User;
use App\Support\Push\WebPush;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Notis yang dihantar ke telefon dan email, untuk orang yang memintanya sahaja.
 *
 * Isinya sama seperti loceng. "told" mengingat apa yang dah dihantar, dengan masa, supaya
 * perkara sama tak dihantar berulang kali walaupun order masuk beribu.
 */
class Nudge
{
    /** Apa yang boleh dihantar melalui setiap cara. */
    public const WAYS = ['push' => ['urgent', 'new', 'daily'], 'mail' => ['urgent', 'daily']];

    /** Jarak paling dekat antara dua notis untuk perkara yang sama, dalam minit. */
    private const GAP = 180;

    private const GAP_NEW = 30;

    /** @return array{push:list<string>,mail:list<string>,quiet:bool} */
    public static function prefs(User $u): array
    {
        return ($u->bell['send'] ?? []) + ['push' => self::WAYS['push'], 'mail' => [], 'quiet' => true];
    }

    public static function quiet(): bool
    {
        return now()->hour >= 23 || now()->hour < 7;
    }

    public static function run(bool $daily = false): int
    {
        $n = 0;
        $was = app()->getLocale();
        $on = User::where('active', true)->whereIn('role', User::ROLES)->with(['team', 'devices'])
            ->where(fn ($q) => $q->has('devices')->orWhereJsonContains('bell->send->mail', 'urgent')->orWhereJsonContains('bell->send->mail', 'daily'));
        foreach ($on->lazyById(100) as $u) {
            app(Tenant::class)->id = $u->team_id;
            app()->setLocale($u->preferredLocale());
            try {
                if (! Sub::of($u->team)->locked()) {
                    $n += $daily ? self::morning($u) : self::one($u);
                }
            } catch (\Throwable $e) {
                // Satu orang yang gagal tak patut menahan yang lain.
                report($e);
            }
        }
        app(Tenant::class)->id = null;
        app()->setLocale($was);

        return $n;
    }

    private static function one(User $u): int
    {
        $p = self::prefs($u);
        if ($p['quiet'] && self::quiet()) {
            return 0;
        }
        $told = $u->told;
        $rows = self::rows($u);
        // Kali pertama: apa yang dah sedia ada dianggap diketahui.
        if ($told === null) {
            self::keep($u, self::all($rows));

            return 0;
        }
        $at = now()->timestamp;
        $free = fn (string $k, int $gap) => $at - ($told[$k][2] ?? 0) >= $gap * 60;
        [$in, $todo] = $rows->partition('past');
        $go = $todo->filter(fn ($x) => $x['tone'] === 'me' && $x['new'] && Bell::isNew($x, $told[$x['key']] ?? null) && (str_starts_with($x['key'], 'cut.') || $free($x['key'], self::GAP)));
        $in = $free('_in', self::GAP_NEW) ? $in : collect();
        $next = [];
        foreach ($todo as $x) {
            $s = $told[$x['key']] ?? null;
            $next[$x['key']] = match (true) {
                $go->contains('key', $x['key']) => [$x['n'], $x['m'], $at],
                // Dah dilihat dalam loceng, atau tak cukup penting untuk dihantar.
                ! $x['new'] || $x['tone'] !== 'me' => [$x['n'], $x['m'], $s[2] ?? 0],
                default => [...($s ? Bell::settle($x, $s) : [0, 0]), $s[2] ?? 0],
            };
        }
        foreach ($told as $k => $s) {
            // Yang dah selesai disimpan sekejap, supaya stok yang naik turun tak menghantar notis setiap kali.
            isset($next[$k]) || (self::steady($k) ? $next[$k] = $s : ($free($k, self::GAP) || $next[$k] = [0, 0, $s[2]]));
        }
        foreach ($in as $x) {
            $next[$x['key']] = [$x['n'], $x['m'], $at];
        }
        $in->isNotEmpty() && $next['_in'] = [0, 0, $at];
        ksort($next);
        ksort($told);
        // Disimpan dulu: lebih baik terlepas satu daripada terhantar berulang kali.
        $next === $told || self::keep($u, $next);
        $n = 0;
        if ($go->isNotEmpty()) {
            in_array('urgent', $p['push'], true) && $n += self::push($u, self::sum($go, __(':n things need action', ['n' => $go->count()]), 'urgent'));
            in_array('urgent', $p['mail'], true) && $n += self::mail($u, $go->count() === 1 ? $go->first()['title'] : __(':n things need action', ['n' => $go->count()]), null, $go);
        }
        if ($in->isNotEmpty() && in_array('new', $p['push'], true)) {
            $orders = $in->where('key', '!=', 'pay.in')->sum('n');
            $n += self::push($u, self::sum($in, trans_choice('1 new order|:n new orders', $orders, ['n' => number_format($orders)]), 'new'), false);
        }

        return $n;
    }

    /** Ringkasan pagi: jualan semalam, kerja yang menunggu, dan perkara yang perlu tindakan. */
    private static function morning(User $u): int
    {
        $p = self::prefs($u);
        $ways = array_filter(['push', 'mail'], fn ($w) => in_array('daily', $p[$w], true));
        $told = $u->told ?? [];
        $today = (int) today()->format('Ymd');
        if (! $ways || ($told['_day'][0] ?? 0) === $today) {
            return 0;
        }
        $rows = self::rows($u);
        $todo = $rows->where('past', false)->values();
        $facts = self::facts($u);
        self::keep($u, ['_day' => [$today, 0, 0]] + self::all($rows) + array_filter($told, fn ($k) => self::steady($k), ARRAY_FILTER_USE_KEY));
        if (! $facts['any'] && $todo->isEmpty()) {
            return 0;
        }
        $n = 0;
        $act = $todo->isEmpty() ? __('Nothing needs your attention.') : trans_choice('1 thing needs action|:n things need action', $todo->count(), ['n' => $todo->count()]).': '.Bell::brief($todo->pluck('title'));
        in_array('push', $ways, true) && $n += self::push($u, ['title' => $facts['title'], 'body' => implode("\n", array_filter([$facts['wait'], $act])), 'url' => route('home').'#p-loceng', 'tag' => 'daily'], false);
        in_array('mail', $ways, true) && $n += self::mail($u, __('Good morning, :n', ['n' => $u->name]), $facts, $todo);

        return $n;
    }

    /** @return array{title:string,wait:?string,tiles:list<array{string,string}>,any:bool} */
    private static function facts(User $u): array
    {
        $day = fn (int $ago) => Order::whereNotIn('status', Order::VOID)->where('created_at', '>=', today()->subDays($ago))->where('created_at', '<', today()->subDays($ago - 1))->toBase()->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first();
        $y = $day(1);
        $c = Dashboard::counts();
        $sales = $u->isAdmin() || $u->role === 'sales';
        $n = trans_choice('1 order|:n orders', (int) $y->n, ['n' => number_format($y->n)]);

        return [
            'title' => __('Yesterday: :what', ['what' => $sales ? "$n, ".rm((int) $y->rm) : $n]),
            'wait' => $c['new'] + $c['ready'] ? __(':a new orders to process, :b waiting for pickup', ['a' => number_format($c['new']), 'b' => number_format($c['ready'])]) : null,
            'tiles' => array_values(array_filter([[__('Orders yesterday'), number_format($y->n)], $sales ? [__('Sales yesterday'), rm((int) $y->rm)] : null, [__('To process'), number_format($c['new'])], [__('Waiting pickup'), number_format($c['ready'])]])),
            'any' => $y->n || $c['new'] || $c['ready'],
        ];
    }

    private static function rows(User $u): Collection
    {
        $since = [];
        foreach ([$u->bell['seen'] ?? [], $u->told ?? []] as $a) {
            foreach ($a as $k => $x) {
                $since[$k] = max($since[$k] ?? 0, $x[1]);
            }
        }

        return Bell::away($u, $since)->rows();
    }

    /** Tanda order dan bayaran masuk kekal, sebab ia menentukan dari mana kiraan seterusnya bermula. */
    private static function steady(string $k): bool
    {
        return str_starts_with($k, 'in.') || in_array($k, ['pay.in', '_in', '_day'], true);
    }

    private static function all(Collection $rows): array
    {
        return $rows->mapWithKeys(fn ($x) => [$x['key'] => [$x['n'], $x['m'], 0]])->all();
    }

    private static function keep(User $u, array $told): void
    {
        ksort($told);
        User::whereKey($u->id)->toBase()->update(['told' => json_encode($told ?: (object) [])]);
        $u->setRawAttributes(['told' => json_encode($told)] + $u->getAttributes(), true);
    }

    /** Satu perkara guna ayatnya sendiri, beberapa perkara digabung jadi satu notis. */
    private static function sum(Collection $rows, string $many, string $tag): array
    {
        $x = $rows->first();
        $one = $rows->count() === 1;

        return ['title' => $one ? $x['title'] : $many, 'body' => $one ? (string) $x['text'] : Bell::brief($rows->pluck('title')), 'url' => $one ? $x['url'] : route('home').'#p-loceng', 'tag' => $one ? $x['key'] : $tag];
    }

    public static function push(User $u, array $msg, bool $now = true): int
    {
        return $u->devices->filter(fn ($d) => $d->exists && WebPush::send($d, $msg, $now))->count();
    }

    /** Satu email tentang satu perkara, tak kira pilihan notis orang tu. Hanya untuk yang wajib dijawab. */
    public static function note(User $u, string $title, string $text, string $url): int
    {
        return self::mail($u, $title, null, collect([['title' => $title, 'text' => $text, 'url' => $url, 'tone' => 'me']]));
    }

    private static function mail(User $u, string $title, ?array $facts, Collection $rows): int
    {
        try {
            Mail::to($u->email)->send(new AlertMail($u, $title, $facts, $rows->take(12)->all()));

            return 1;
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }
}
