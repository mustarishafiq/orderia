<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu perubahan pada mata ganjaran seorang pelanggan. Baris tak pernah diubah, hanya ditambah. */
class PointMove extends Model
{
    use BelongsToTeam;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function says(): string
    {
        $n = $this->order ? "#{$this->order->number}" : '';

        return match ($this->kind) {
            'earn' => __('Order :n', ['n' => $n]),
            'take' => __('Return for order :n', ['n' => $n]),
            'spend' => __('Exchanged for code :c', ['c' => $this->coupon?->code]),
            'back' => __('Code :c not used', ['c' => $this->coupon?->code]),
            'expire' => __('Expired'),
            default => $this->note ?: __('Changed by the shop'),
        };
    }
}
