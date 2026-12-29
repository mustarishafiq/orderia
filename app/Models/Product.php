<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'on_hand' => 0, 'reserved' => 0, 'low_at' => 0, 'grams' => 0, 'cost' => 0, 'bundle' => false];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'bundle' => 'boolean'];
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

    /** Isi satu bundle. Bundle tak ada stok sendiri. */
    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'bundle_parts', 'bundle_id', 'product_id')->withPivot('qty')->orderBy('bundle_parts.id');
    }

    /** "Rak A-03", tapi tempat yang ditulis penuh macam "Gudang 2 rak bawah" dibiarkan. */
    public function shelfName(): string
    {
        return mb_strlen((string) $this->shelf) > 7 ? $this->shelf : __('Shelf :s', ['s' => $this->shelf]);
    }

    /** Boleh dijual: yang ada di rak tolak yang dah ditempah order. Bundle ikut barang yang paling sikit. */
    public function free(): int
    {
        if ($this->bundle) {
            return (int) $this->loadMissing('parts')->parts->map(fn ($p) => intdiv(max(0, $p->on_hand - $p->reserved), max(1, $p->pivot->qty)))->min();
        }

        return $this->on_hand - $this->reserved;
    }

    /** Kos seunit sekarang. Kos bundle ialah jumlah kos isinya. */
    public function unitCost(): int
    {
        return $this->bundle ? (int) $this->loadMissing('parts')->parts->sum(fn ($p) => $p->cost * $p->pivot->qty) : $this->cost;
    }

    /** Berat seunit dalam gram, guna berat biasa kedai untuk yang belum diisi. */
    public function weight(int $usual): int
    {
        return $this->grams ?: ($this->bundle ? (int) $this->loadMissing('parts')->parts->sum(fn ($p) => ($p->grams ?: $usual) * $p->pivot->qty) : $usual);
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
            'out' => $q->where(fn ($w) => $w->where(fn ($a) => $a->where('bundle', false)->whereColumn('on_hand', '<=', 'reserved'))->orWhere(fn ($b) => $b->where('bundle', true)->whereExists(self::short('1')))),
            'low' => $q->where(fn ($w) => $w->where(fn ($a) => $a->where('bundle', false)->whereColumn('on_hand', '>', 'reserved')->whereRaw('on_hand <= reserved + low_at'))
                ->orWhere(fn ($b) => $b->where('bundle', true)->whereNotExists(self::short('1'))->whereExists(self::short('(products.low_at + 1)')))),
            default => null,
        };
    }

    /** Ada isi yang tak cukup untuk membuat sebanyak $n bundle. $n ialah SQL daripada kod, bukan input. */
    public static function short(string $n): \Closure
    {
        return fn ($q) => $q->select(DB::raw(1))->from('bundle_parts as bp')->join('products as bc', 'bc.id', '=', 'bp.product_id')->whereColumn('bp.bundle_id', 'products.id')->whereRaw("bc.on_hand < bc.reserved + bp.qty * $n");
    }

    /** Barang yang betul-betul ada di rak. */
    public function scopePhysical(Builder $q): void
    {
        $q->where('bundle', false);
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $s === '' || $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")->orWhereLike('variant', "%$s%")->orWhereLike('shelf', "$s%")->orWhere('barcode', $s));
    }
}
