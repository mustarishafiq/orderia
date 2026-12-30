<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pembeli minta e-Invois atas namanya, melalui halaman awam kedai. */
class InvoiceRequest extends Model
{
    use BelongsToTeam;

    /** Belum jadi e-Invois. */
    public const PENDING = ['open', 'ready'];

    protected $table = 'einvoice_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'asked_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Yang masih menunggu dalam sistem LHDN yang sedang digunakan. */
    public function scopePending(Builder $q, InvoiceLink $l): void
    {
        $q->where('mode', $l->mode)->whereIn('status', self::PENDING)->whereHas('order', fn ($o) => $o->whereNotIn('status', Order::VOID));
    }

    public function typeName(): string
    {
        return ['person' => __('Individual'), 'company' => __('Company'), 'foreign' => __('Foreigner')][$this->data['type']] ?? '';
    }
}
