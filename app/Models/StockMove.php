<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMove extends Model
{
    use BelongsToTeam;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function kindName(): string
    {
        return ['in' => __('Stock added'), 'out' => __('Stock removed'), 'count' => __('Counted'), 'ship' => __('Shipped'), 'sale' => __('Sold at the counter'), 'return' => __('Returned'), 'buy' => __('From supplier'), 'move' => $this->qty < 0 ? __('Moved out') : __('Moved in')][$this->kind] ?? $this->kind;
    }
}
