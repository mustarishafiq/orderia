<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Models\Concerns\RunsByDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Kod diskaun yang pembeli sebut masa order. Potongan dikira daripada harga barang, tanpa pos. */
class Coupon extends Model
{
    use BelongsToTeam, RunsByDate;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'min_spend' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public static function clean(mixed $code): string
    {
        return is_string($code) ? Str::upper(preg_replace('/\s+/', '', $code)) : '';
    }

    /** Pelanggan yang menukar mata untuk kod ni, kalau ia bukan kod promosi biasa. */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Kod promosi biasa, tanpa kod daripada mata ganjaran. */
    public function scopeShared(Builder $q): void
    {
        $q->whereNull('customer_id');
    }

    /** Order yang dibatalkan memulangkan kodnya, jadi tak dikira. */
    public function used(?string $phone = null): int
    {
        return $this->orders()->where('status', '!=', 'cancelled')->when($phone, fn (Builder $q) => $q->where('phone', $phone))->count();
    }

    /** Potongan dalam sen. app.js guna kiraan yang sama. */
    public function off(int $sub): int
    {
        $off = $this->off_kind === 'percent' ? (int) round($sub * $this->off_value / 10000) : $this->off_value;

        return min($off, $this->max_off ?? PHP_INT_MAX, $sub);
    }

    /** Syarat dalam ayat pendek. @return array<int,string> */
    public function says(): array
    {
        return array_values(array_filter([
            $this->min_spend ? __('Spend at least :rm', ['rm' => rm($this->min_spend)]) : null,
            $this->max_off ? __('Up to :rm off', ['rm' => rm($this->max_off)]) : null,
            $this->per_buyer ? trans_choice('Once per buyer|:n times per buyer', $this->per_buyer, ['n' => $this->per_buyer]) : null,
        ]));
    }
}
