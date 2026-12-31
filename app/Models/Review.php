<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ulasan pembeli untuk satu produk dalam satu order. "shown" kosong selagi kedai belum semak. */
class Review extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['shown' => 'boolean', 'sent_at' => 'datetime', 'stars' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeShown(Builder $q): void
    {
        $q->where('shown', true);
    }

    public function scopeWaiting(Builder $q): void
    {
        $q->whereNull('shown');
    }

    public function who(): string
    {
        return $this->name ?? __('Buyer');
    }

    /** @return array{string,string} nama dan warna */
    public function stage(): array
    {
        return match ($this->shown) {
            null => [__('To check'), 's-low'], true => [__('In the shop'), 's-ok'], false => [__('Hidden'), ''],
        };
    }
}
