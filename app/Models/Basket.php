<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\BasketDesk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Troli kedai online yang nombor telefonnya dah diisi tapi order belum dihantar. */
class Basket extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'seen_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Pembeli mungkin masih mengisi borang, jadi tunggu sejam dulu. */
    public function scopeLeft(Builder $q): void
    {
        $q->whereNull('order_id')->whereNotNull('phone')->whereBetween('seen_at', [now()->subDays(BasketDesk::KEEP), now()->subMinutes(BasketDesk::WAIT)]);
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->left()->whereNull('reminded_at');
    }

    public function scopeReminded(Builder $q): void
    {
        $q->left()->whereNotNull('reminded_at');
    }

    public function scopeWon(Builder $q): void
    {
        $q->whereHas('order', fn ($o) => $o->whereNotIn('status', Order::VOID));
    }
}
