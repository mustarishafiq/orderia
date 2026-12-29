<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturn extends Model
{
    use BelongsToTeam;

    /** Ikon bagi setiap sebab. */
    public const REASONS = ['undelivered' => 'lori', 'damaged' => 'amaran', 'wrong' => 'kotak', 'changed' => 'pulang', 'other' => 'nota'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parcel' => 'boolean', 'received_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public static function reasonNames(): array
    {
        return ['undelivered' => __('Failed delivery'), 'damaged' => __('Damaged'), 'wrong' => __('Wrong item'), 'changed' => __('Changed their mind'), 'other' => __('Other reason')];
    }

    public static function statusNames(): array
    {
        return ['waiting' => __('Waiting for parcel'), 'refund' => __('To refund'), 'done' => __('Finished'), 'cancelled' => __('Cancelled')];
    }

    public function reasonName(): string
    {
        return self::reasonNames()[$this->reason];
    }

    public function statusName(): string
    {
        return self::statusNames()[$this->status];
    }

    /** Boleh dibatalkan selagi stok dan duit belum bergerak. */
    public function canCancel(): bool
    {
        return in_array($this->status, ['waiting', 'refund'], true) && ! $this->received_at;
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $s === '' || $q->where(fn ($w) => $w->whereLike('tracking', "%$s%")->orWhereHas('order', fn ($o) => $o->filter(['search' => $s])));
    }
}
