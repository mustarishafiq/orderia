<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tunai yang masuk atau keluar laci selain daripada jualan. */
class TillMove extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ret(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'order_return_id');
    }

    public function kindName(): string
    {
        return ['in' => __('Cash put in'), 'out' => __('Cash taken out'), 'refund' => __('Refund')][$this->kind];
    }

    public function signed(): int
    {
        return $this->kind === 'in' ? $this->amount : -$this->amount;
    }
}
