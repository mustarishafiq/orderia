<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** Satu dokumen e-Invois. Kandungannya disalin masa dibuat, jadi perubahan order kemudian tak mengubahnya. */
class Invoice extends Model
{
    use BelongsToTeam;

    /** Kod jenis dokumen LHDN dan huruf depan nombor. */
    public const KINDS = ['invoice' => ['01', 'INV'], 'group' => ['01', 'CON'], 'refund' => ['04', 'RN'], 'credit' => ['02', 'CN']];

    /** LHDN bagi 72 jam selepas pengesahan untuk batalkan. */
    public const CANCEL_HOURS = 72;

    /** Masih berjalan atau dah sah. */
    public const LIVE = ['waiting', 'sent', 'valid'];

    protected $table = 'einvoices';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'waiting', 'attempts' => 0, 'unsure' => false, 'discount' => 0, 'orders' => 1];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'month' => 'date', 'error' => 'array', 'unsure' => 'boolean'] + array_fill_keys(['next_at', 'issued_at', 'sent_at', 'seen_at', 'validated_at', 'cancelled_at'], 'datetime');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function ret(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'order_return_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Order dalam dokumen ni. */
    public function covers(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'einvoice_orders', 'einvoice_id')->withPivot('amount', 'live');
    }

    public function isNote(): bool
    {
        return in_array($this->kind, ['refund', 'credit'], true);
    }

    public static function kindNames(): array
    {
        return ['invoice' => __('Buyer e-Invoice'), 'group' => __('Monthly e-Invoice'), 'refund' => __('Refund note'), 'credit' => __('Credit note')];
    }

    public static function statusNames(): array
    {
        return ['waiting' => __('Waiting to send'), 'sent' => __('Being checked by LHDN'), 'valid' => __('Valid'), 'invalid' => __('Rejected'), 'cancelled' => __('Cancelled')];
    }

    public function kindName(): string
    {
        return self::kindNames()[$this->kind];
    }

    public function statusName(): string
    {
        return self::statusNames()[$this->status];
    }

    public function tone(): string
    {
        return ['waiting' => 's-low', 'sent' => 'o-new', 'valid' => 's-ok', 'invalid' => 's-out', 'cancelled' => ''][$this->status];
    }

    public function why(): string
    {
        return (string) ($this->error[app()->getLocale()] ?? $this->error['en'] ?? '');
    }

    public function buyer(string $k): string
    {
        return (string) ($this->data['buyer'][$k] ?? '');
    }

    public function monthName(): string
    {
        return $this->month->locale(app()->getLocale())->translatedFormat('F Y');
    }

    public function cancelUntil(): ?Carbon
    {
        return $this->status === 'valid' && $this->validated_at ? $this->validated_at->copy()->addHours(self::CANCEL_HOURS) : null;
    }

    public function canCancel(): bool
    {
        return $this->status === 'waiting' && ! $this->unsure || (bool) $this->cancelUntil()?->isFuture();
    }

    public function link(): ?string
    {
        return $this->uuid && $this->long_id && $this->status !== 'invalid' && $this->mode !== 'demo' ? config("einvoice.hosts.$this->mode.portal")."/$this->uuid/share/$this->long_id" : null;
    }

    /** Dokumen dalam sistem LHDN yang sedang digunakan sahaja. */
    public function scopeNow(Builder $q, ?InvoiceLink $l): void
    {
        $q->where('einvoices.mode', $l?->mode ?? '-');
    }

    public function scopeSearch(Builder $q, string $s): void
    {
        $s = trim($s);
        $s === '' || $q->where(fn ($w) => $w->where('number', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('uuid', $s)
            ->when(ctype_digit($n = ltrim($s, '#')) && strlen($n) < 10, fn ($x) => $x->orWhereHas('covers', fn ($o) => $o->where('orders.number', (int) $n))->orWhereHas('order', fn ($o) => $o->where('number', (int) $n)))
            ->orWhereHas('order', fn ($o) => $o->where('name', 'like', '%'.addcslashes($s, '%_\\').'%')));
    }
}
