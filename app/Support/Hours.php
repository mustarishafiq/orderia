<?php

namespace App\Support;

use App\Models\Team;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Waktu kedai dibuka. Tempat tunggal yang tahu bila kedai buka, dan berapa lama antara dua masa kedai memang buka.
 *
 * Kedai yang belum menetapkannya dikira sentiasa buka, jadi semua kiraan kekal ikut jam biasa.
 */
final class Hours
{
    /** Isnin (1) hingga Ahad (7): [buka, tutup]. Tutup yang lebih awal daripada buka bermaksud hari esoknya. */
    public const WEEK = [1 => ['09:00', '18:00'], 2 => ['09:00', '18:00'], 3 => ['09:00', '18:00'], 4 => ['09:00', '18:00'], 5 => ['09:00', '18:00'], 6 => null, 7 => null];

    /** Hari paling jauh yang dicari, ke depan atau ke belakang. */
    private const FAR = 400;

    /** @var array<string,?array{int,int}> */
    private array $spans = [];

    public readonly bool $on;

    /** Pembeli boleh melihatnya di kedai online. */
    public readonly bool $shop;

    /** @var array<int,?array{string,string}> */
    public readonly array $days;

    /** @var list<array{from:string,to:string,name:?string}> hari tutup, ikut tarikh */
    public readonly array $off;

    private function __construct(array $p)
    {
        $this->days = array_replace(self::WEEK, $p['days'] ?? []);
        $this->on = ($p['on'] ?? false) && array_filter($this->days);
        $this->off = $p['off'] ?? [];
        $this->shop = $p['shop'] ?? true;
    }

    public static function of(?Team $t): self
    {
        return new self($t?->settings['hours'] ?? []);
    }

    /** Untuk halaman awam. Kosong bila kedai tak menetapkannya atau tak mahu ia ditunjuk. */
    public static function seen(Team $t): ?self
    {
        $h = self::of($t);

        return $h->on && $h->shop ? $h : null;
    }

    public static function save(Team $t, array $new): void
    {
        $t->update(['settings' => ['hours' => $new + ($t->settings['hours'] ?? [])] + ($t->settings ?? [])]);
    }

    public function open(?CarbonInterface $t = null): bool
    {
        return ! $this->on || $this->at($t ?? now()) !== null;
    }

    /** Saat kedai buka antara dua masa. */
    public function secs(int $a, int $b): int
    {
        if (! $this->on) {
            return max(0, $b - $a);
        }
        $n = 0;
        // Mula sehari lebih awal, sebab waktu malam semalam boleh terbawa ke hari ini.
        for ($d = $this->day($a)->subDay(); $a < $b && $d->timestamp < $b; $d->addDay()) {
            if (($s = $this->span($d)) && ($end = min($s[1], $b)) > ($from = max($s[0], $a))) {
                $n += $end - $from;
                $a = $end;
            }
        }

        return $n;
    }

    /** Masa yang tepat sekian jam waktu buka sebelum sekarang. Yang bertanya sebelum itu dah menunggu lebih lama. */
    public function ago(int $hours): Carbon
    {
        $need = $hours * 3600;
        $end = now()->timestamp;
        for ($i = 0, $d = $this->day($end); $this->on && $i < self::FAR; $i++, $d->subDay()) {
            if (! ($s = $this->span($d)) || ($to = min($s[1], $end)) <= $s[0]) {
                continue;
            }
            if ($to - $s[0] >= $need) {
                return $this->time($to - $need);
            }
            $need -= $to - $s[0];
            $end = $s[0];
        }

        return $this->on ? now()->subDays(self::FAR) : now()->subHours($hours);
    }

    /** Bila kedai buka semula selepas masa ni. */
    public function next(?CarbonInterface $t = null): ?Carbon
    {
        $t = ($t ?? now())->getTimestamp();
        for ($i = 0, $d = $this->day($t); $i < self::FAR; $i++, $d->addDay()) {
            if (($s = $this->span($d)) && $s[0] > $t) {
                return $this->time($s[0]);
            }
        }

        return null;
    }

    /** Bila kedai tutup kalau ia buka sekarang. Kosong bermaksud tak tutup dalam seminggu ni. */
    public function until(?CarbonInterface $t = null): ?Carbon
    {
        $now = $t = ($t ?? now())->getTimestamp();
        while ($end = $this->at($this->time($t))) {
            if ($end - $now > 7 * 86400) {
                return null;
            }
            $t = $end;
        }

        return $t > $now ? $this->time($t) : null;
    }

    /** Bila kedai terakhir ditutup. */
    public function since(?CarbonInterface $t = null): ?Carbon
    {
        $t = ($t ?? now())->getTimestamp();
        for ($i = 0, $d = $this->day($t); $i < self::FAR; $i++, $d->subDay()) {
            if (($s = $this->span($d)) && $s[1] <= $t) {
                return $this->time($s[1]);
            }
        }

        return null;
    }

    /** Hari tutup dalam beberapa minggu akan datang. @return list<array{Carbon,Carbon}> */
    public function closing(int $days = 45): array
    {
        [$a, $b] = [today()->toDateString(), today()->addDays($days)->toDateString()];
        $near = array_filter($this->off, fn ($x) => $x['to'] >= $a && $x['from'] <= $b);

        return array_map(fn ($x) => [Carbon::parse($x['from']), Carbon::parse($x['to'])], array_values($near));
    }

    /** @param ?array{string,string} $d */
    public static function range(?array $d): string
    {
        return match (true) {
            ! $d => __('Closed all day'),
            $d[0] === $d[1] => __('24 hours'),
            default => "$d[0] - $d[1]",
        };
    }

    /** Ada masa kedai tutup lebih sehari berturut-turut, ikut minggu biasa. */
    public function longGap(): bool
    {
        $w = new self(['on' => true, 'days' => $this->days]);
        for ($i = 0, $t = $this->day(now()->timestamp); $i < 7; $i++, $t->addDay()) {
            if (($s = $w->span($t)) && ($n = $w->next($this->time($s[1] - 1))) && $n->timestamp - $s[1] > 86400) {
                return true;
            }
        }

        return false;
    }

    /** Ayat keadaan sekarang. */
    public function now(): string
    {
        if ($this->open()) {
            return ($u = $this->until()) ? __('Open now, until :t', ['t' => $u->isToday() ? $u->format('H:i') : self::when($u)]) : __('Open all the time');
        }

        return ($n = $this->next()) ? __('Closed now, opens :t', ['t' => self::when($n)]) : __('Closed now');
    }

    /** Ayat pendek untuk butang di kedai online. */
    public function brief(): string
    {
        $open = $this->open();
        $t = $open ? $this->until() : $this->next();

        return match (true) {
            ! $t => $this->now(),
            $open => __('Open until :t', ['t' => $t->isToday() ? $t->format('H:i') : self::when($t)]),
            default => __('Closed, opens :t', ['t' => self::when($t)]),
        };
    }

    /** Hari ini pukul 09:00, esok pukul 09:00, atau Isnin, 4 Januari pukul 09:00. */
    public static function when(CarbonInterface $t, ?string $lang = null): string
    {
        $lang ??= app()->getLocale();
        $at = ['t' => $t->format('H:i')];

        return match (true) {
            $t->isToday() => __('today at :t', $at, $lang),
            $t->isTomorrow() => __('tomorrow at :t', $at, $lang),
            default => __(':d at :t', $at + ['d' => $t->copy()->locale($lang)->translatedFormat('l, j F')], $lang),
        };
    }

    /** Isnin hingga Jumaat 09:00 - 18:00, Sabtu 09:00 - 13:00. */
    public function says(): string
    {
        return implode(', ', $this->lines());
    }

    /** @return list<string> */
    public function lines(): array
    {
        return array_map(fn ($x) => implode(' ', $x), $this->rows());
    }

    /** Hari yang sama waktunya dikumpul. @return list<array{string,string}> hari dan waktunya */
    public function rows(): array
    {
        $out = [];
        foreach ($this->days as $n => $d) {
            $k = count($out) - 1;
            if ($d && $k >= 0 && $out[$k][1] === $n - 1 && $out[$k][2] === $d) {
                $out[$k][1] = $n;
            } elseif ($d) {
                $out[] = [$n, $n, $d];
            }
        }

        return array_map(fn ($x) => [$x[0] === $x[1] ? self::name($x[0]) : __(':a to :b', ['a' => self::name($x[0]), 'b' => self::name($x[1])]), self::range($x[2])], $out);
    }

    public static function name(int $day): string
    {
        return Carbon::create(2024, 1, $day)->locale(app()->getLocale())->translatedFormat('l');
    }

    /** Bila waktu buka yang sedang berjalan tamat. */
    private function at(CarbonInterface $t): ?int
    {
        $t = $t->getTimestamp();
        $d = $this->day($t);
        $end = array_filter([$this->span($d), $this->span($d->copy()->subDay())], fn ($s) => $s && $s[0] <= $t && $t < $s[1]);

        return $end ? max(array_column($end, 1)) : null;
    }

    /** @return ?array{int,int} */
    private function span(Carbon $d): ?array
    {
        $k = $d->toDateString();
        if (! array_key_exists($k, $this->spans)) {
            $h = $this->days[$d->dayOfWeekIso];
            foreach ($this->off as $x) {
                $h = $x['from'] <= $k && $k <= $x['to'] ? null : $h;
            }
            $this->spans[$k] = $h ? [$d->copy()->setTimeFromTimeString($h[0])->timestamp, $d->copy()->addDays($h[1] <= $h[0] ? 1 : 0)->setTimeFromTimeString($h[1])->timestamp] : null;
        }

        return $this->spans[$k];
    }

    private function time(int $t): Carbon
    {
        return Carbon::createFromTimestamp($t, config('app.timezone'));
    }

    private function day(int $t): Carbon
    {
        return $this->time($t)->startOfDay();
    }
}
