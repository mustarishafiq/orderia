<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'on_hand' => 0, 'reserved' => 0, 'low_at' => 0, 'grams' => 0, 'cost' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** Kod yang diterima masa pack, ikut bentuk yang sama dengan kod() dalam app.js. */
    public function codes(): array
    {
        return array_values(array_filter([$this->sku, $this->barcode]));
    }

    public function moves(): HasMany
    {
        return $this->hasMany(StockMove::class);
    }

    /** Boleh dijual: yang ada di rak tolak yang dah ditempah order. */
    public function free(): int
    {
        return $this->on_hand - $this->reserved;
    }

    public function level(): string
    {
        return $this->free() <= 0 ? 'out' : ($this->free() <= $this->low_at ? 'low' : 'ok');
    }

    public function levelName(): string
    {
        return ['out' => __('Out of stock'), 'low' => __('Low stock'), 'ok' => __('Enough')][$this->level()];
    }

    public function scopeLevel(Builder $q, ?string $l): void
    {
        match ($l) {
            'out' => $q->whereColumn('on_hand', '<=', 'reserved'),
            'low' => $q->whereColumn('on_hand', '>', 'reserved')->whereRaw('on_hand <= reserved + low_at'),
            default => null,
        };
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $s === '' || $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")->orWhereLike('variant', "%$s%")->orWhereLike('shelf', "$s%")->orWhere('barcode', $s));
    }
}
