<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends Model
{
    use BelongsToTeam;

    /** Kod daripada EasyParcel. */
    public const CANCELLED = 0;

    public const COLLECTED = 3;

    public const MOVING = 4;

    public const DELIVERED = 5;

    public const RETURNED = 6;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['track_at' => 'datetime', 'checked_at' => 'datetime', 'track_code' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(CourierBatch::class, 'courier_batch_id');
    }

    public function courierInfo(): array
    {
        return config("orderia.couriers.$this->courier");
    }

    public function stage(): string
    {
        return match (true) {
            $this->status === 'pending' => __('Not sure yet'),
            $this->status === 'failed' => __('Not booked'),
            $this->status === 'cancelled' => __('Cancelled'),
            ! $this->awb => __('Waiting for tracking'),
            default => [self::COLLECTED => __('Collected'), self::MOVING => __('On the way'), self::DELIVERED => __('Delivered'), self::RETURNED => __('Sent back'), 8 => __('On hold')][$this->track_code] ?? __('Booked'),
        };
    }

    public function tone(): string
    {
        return match (true) {
            in_array($this->status, ['failed', 'cancelled'], true), in_array($this->track_code, [self::RETURNED, 8], true) => 's-out',
            $this->status === 'pending', ! $this->awb => 's-low',
            in_array($this->track_code, [self::COLLECTED, self::MOVING], true) => 'o-ready',
            $this->track_code === self::DELIVERED => 's-ok',
            default => 'o-new',
        };
    }
}
