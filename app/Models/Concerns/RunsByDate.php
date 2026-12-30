<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Diskaun yang berjalan antara dua tarikh. Kedua-dua hari dikira, ikut waktu kedai. */
trait RunsByDate
{
    /** Yang sedang berjalan hari ini. */
    public function scopeRunning(Builder $q): void
    {
        $day = today()->toDateString();
        $q->where('active', true)->whereDate('starts_on', '<=', $day)->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day));
    }

    /** live, soon, ended atau off. */
    public function state(): string
    {
        return match (true) {
            ! $this->active => 'off',
            $this->ends_on?->lt(today()) ?? false => 'ended',
            $this->starts_on->gt(today()) => 'soon',
            default => 'live',
        };
    }

    /** "10%" atau "RM5". */
    public function offText(): string
    {
        return $this->off_kind === 'percent' ? rtrim(rtrim(number_format($this->off_value / 100, 2), '0'), '.').'%' : preg_replace('/\.00$/', '', rm($this->off_value));
    }

    public function dates(): string
    {
        $f = fn ($d) => $d->translatedFormat('j M Y');

        return $this->ends_on ? ($this->starts_on->eq($this->ends_on) ? $f($this->starts_on) : __(':a to :b', ['a' => $f($this->starts_on), 'b' => $f($this->ends_on)])) : __('From :a', ['a' => $f($this->starts_on)]);
    }
}
