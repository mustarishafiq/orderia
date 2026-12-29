<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu iklan, atau satu variasi iklan, di marketplace. */
class Listing extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['live' => true, 'model_id' => 0];

    protected function casts(): array
    {
        return ['live' => 'boolean'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketShop::class, 'market_shop_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Bilangan yang patut ditawarkan di marketplace. */
    public function target(): int
    {
        return max(0, $this->product->free());
    }

    /** Iklan yang masih dijual di kedai yang masih disambung. */
    public function scopeShown(Builder $q): void
    {
        $q->where('live', true)->whereHas('shop', fn ($s) => $s->on());
    }

    /** Stok Orderia berbeza dengan stok terakhir di marketplace. */
    public function scopeStale(Builder $q): void
    {
        $q->where('live', true)->whereHas('product', fn ($p) => $p->whereRaw('(case when on_hand > reserved then on_hand - reserved else 0 end) != listings.stock'));
    }
}
