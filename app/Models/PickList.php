<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Barang untuk banyak order yang diambil dari rak sekali jalan. */
class PickList extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Kod yang dicetak sebagai QR pada helaian. */
    public function code(): string
    {
        return "PL-$this->number";
    }

    /** Belum habis diambil, dan masih ada order yang menunggu barangnya. */
    public function scopeOpen(Builder $q): void
    {
        $q->whereNull('done_at')->whereHas('orders', fn ($o) => $o->where('status', 'processing'));
    }
}
