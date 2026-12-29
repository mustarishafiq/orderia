<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use BelongsToTeam;

    /** Langkah seterusnya bagi setiap status. */
    public const NEXT = ['new' => 'processing', 'processing' => 'ready', 'ready' => 'shipped', 'shipped' => 'done'];

    public const STAMP = ['processing' => 'processed_at', 'ready' => 'packed_at', 'shipped' => 'shipped_at', 'done' => 'done_at', 'cancelled' => 'cancelled_at'];

    /** Status yang tak dikira sebagai jualan. */
    public const VOID = ['cancelled', 'returned'];

    public const PAY = ['cod', 'bank', 'paid'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'new', 'stock_held' => false];

    protected function casts(): array
    {
        return ['stock_held' => 'boolean'] + array_fill_keys(['paid_at', 'printed_at', 'returned_at', ...array_values(self::STAMP)], 'datetime');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderByDesc('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderByDesc('id');
    }

    /** Tempahan courier yang masih berjalan. */
    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->where('live', 1);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class)->orderByDesc('id');
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(CodPayout::class, 'cod_payout_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public static function statusNames(): array
    {
        return ['new' => __('New orders'), 'processing' => __('Processing'), 'ready' => __('Waiting pickup'), 'shipped' => __('Shipped'), 'done' => __('Delivered'), 'returned' => __('Returned'), 'cancelled' => __('Cancelled')];
    }

    public static function holdNames(): array
    {
        return ['address' => __('Incomplete address'), 'stock' => __('Not enough stock'), 'unpaid' => __('Payment not confirmed')];
    }

    public static function shipNames(): array
    {
        return ['none' => __('Courier not booked'), 'booked' => __('Courier booked'), 'wait' => __('Waiting for tracking')];
    }

    public static function payNames(): array
    {
        return ['cod' => __('COD'), 'bank' => __('Bank transfer'), 'paid' => __('Paid')];
    }

    public function statusName(): string
    {
        return $this->status === 'new' ? __('New') : self::statusNames()[$this->status];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'processing', 'ready'], true);
    }

    public function canReturn(): bool
    {
        return in_array($this->status, ['shipped', 'done'], true);
    }

    public function channelInfo(): array
    {
        return config("orderia.channels.{$this->channel}");
    }

    public function courierInfo(): array
    {
        return config("orderia.couriers.{$this->courier}");
    }

    public function place(): string
    {
        return $this->city ?: ($this->state ?: __('No city yet'));
    }

    public function fullAddress(): string
    {
        return implode(', ', array_filter([$this->address, trim("$this->postcode $this->city"), $this->state]));
    }

    /** Tab dalam senarai: status biasa, 'hold' untuk semua masalah, atau 'all'. */
    public function scopeTab(Builder $q, string $tab, ?string $hold = null): void
    {
        match (true) {
            $tab === 'all' => null,
            $tab === 'hold' => $q->where('status', 'new')->when($hold, fn ($w) => $w->where('hold', $hold), fn ($w) => $w->whereNotNull('hold')),
            $tab === 'new' => $q->where('status', 'new')->whereNull('hold'),
            default => $q->where('status', $tab),
        };
    }

    public function scopeFilter(Builder $q, array $f): void
    {
        foreach (['channel', 'courier', 'pay'] as $k) {
            empty($f[$k]) || $q->where($k, $f[$k]);
        }
        match ($f['ship'] ?? null) {
            'none' => $q->whereDoesntHave('shipment'),
            'booked' => $q->whereHas('shipment', fn ($s) => $s->whereNotNull('awb')),
            'wait' => $q->whereHas('shipment', fn ($s) => $s->whereNull('awb')),
            default => null,
        };
        $s = trim((string) ($f['search'] ?? ''));
        if ($s === '') {
            return;
        }
        if (preg_match('/^#?(\d{1,9})$/', $s, $m)) {
            $q->where(fn ($w) => $w->where('number', (int) $m[1])->orWhereLike('phone', "%{$m[1]}%")->orWhere('tracking', $m[1]));

            return;
        }
        $n = telefon($s);
        $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('tracking', "%$s%")
            ->when(strlen($n) > 6, fn ($p) => $p->orWhereLike('phone', "%$n%"))
            ->orWhereHas('items', fn ($i) => $i->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")));
    }
}
