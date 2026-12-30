<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pelan langganan. Semua fungsi ada dalam setiap pelan, bezanya cuma had. */
class Plan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => 'integer', 'year' => 'integer', 'orders' => 'integer', 'staff' => 'integer', 'shops' => 'integer', 'open' => 'boolean'];
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SubBill::class);
    }

    public function scopeOpen(Builder $q): void
    {
        $q->where('open', true)->orderBy('month')->orderBy('id');
    }

    /** Harga untuk 1 atau 12 bulan. Kosong kalau tak ditawarkan. */
    public function price(int $months): ?int
    {
        return $months === 12 ? $this->year : $this->month * $months;
    }

    /** Peratus jimat kalau bayar setahun. */
    public function saves(): int
    {
        return $this->year && $this->month ? max(0, (int) floor(100 - $this->year / ($this->month * 12) * 100)) : 0;
    }

    /** @return list<string> had dalam ayat, untuk kad pelan */
    public function lines(): array
    {
        return [
            $this->orders === null ? __('Unlimited orders') : trans_choice(':n order a month|:n orders a month', $this->orders, ['n' => number_format($this->orders)]),
            $this->staff === null ? __('Unlimited staff') : trans_choice(':n staff login|:n staff logins', $this->staff, ['n' => $this->staff]),
            $this->shops === null ? __('Unlimited marketplace shops') : ($this->shops === 0 ? __('No marketplace shops') : trans_choice(':n marketplace shop|:n marketplace shops', $this->shops, ['n' => $this->shops])),
        ];
    }
}
