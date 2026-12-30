<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Models\Concerns\RunsByDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Harga turun sendiri antara dua tarikh, untuk semua produk atau yang dipilih. */
class Promo extends Model
{
    use BelongsToTeam, RunsByDate;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'everything' => false];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'everything' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'promo_products');
    }

    /** Harga seunit. Barang yang lebih murah daripada potongannya tak ikut promosi, supaya tak jadi percuma. */
    public function price(int $price): int
    {
        $now = $this->off_kind === 'percent' ? $price - (int) round($price * $this->off_value / 10000) : $price - $this->off_value;

        return $now > 0 ? $now : $price;
    }
}
