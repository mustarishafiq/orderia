<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Satu bayaran komisen kepada seorang penjual, untuk banyak order. */
class CommissionPayout extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => 'date'];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(Seller::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paidOrders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'commission_lines')->withPivot('amount');
    }

    public function total(): int
    {
        return $this->amount + $this->extra;
    }

    public function code(): string
    {
        return 'KM-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
