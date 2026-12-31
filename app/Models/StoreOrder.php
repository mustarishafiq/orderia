<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sebelah Shopify bagi satu order: nombornya di sana, dan apa yang Shopify dah tahu. */
class StoreOrder extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['tries' => 0, 'forget' => false];

    protected function casts(): array
    {
        return ['seen' => 'array', 'parcels' => 'array', 'forget' => 'boolean', 'fulfilled_at' => 'datetime', 'cancelled_at' => 'datetime', 'due_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(MarketShop::class, 'market_shop_id');
    }

    /** Halaman order ni di Shopify. */
    public function url(): ?string
    {
        return $this->shop && ! $this->shop->demo && $this->shop->domain ? "https://{$this->shop->domain}/admin/orders/$this->ref" : null;
    }
}
