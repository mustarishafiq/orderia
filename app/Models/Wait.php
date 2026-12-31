<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\WaitDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembeli yang minta diberitahu bila satu produk ada stok semula. */
class Wait extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['asked_at' => 'datetime', 'told_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->whereNull('order_id')->whereNull('told_at')->where('asked_at', '>=', now()->subDays(WaitDesk::KEEP));
    }

    public function scopeTold(Builder $q): void
    {
        $q->whereNull('order_id')->where('told_at', '>=', now()->subDays(WaitDesk::AFTER));
    }

    public function scopeWon(Builder $q): void
    {
        $q->whereHas('order', fn ($o) => $o->whereNotIn('status', Order::VOID));
    }
}
