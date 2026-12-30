<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\HookDesk;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'on_hand' => 0, 'reserved' => 0, 'low_at' => 0, 'grams' => 0, 'cost' => 0, 'bundle' => false, 'shop' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'bundle' => 'boolean', 'shop' => 'boolean'];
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

    protected static function booted(): void
    {
        static::updated(fn (self $p) => HookDesk::stock($p));
    }

    /** Isi satu bundle. Bundle tak ada stok sendiri. */
    public function parts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'bundle_parts', 'bundle_id', 'product_id')->withPivot('qty')->orderBy('bundle_parts.id');
    }

    /** Stok di setiap gudang. on_hand dan reserved pada produk ialah jumlah semuanya. */
    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function shelfAt(?int $warehouse): ?string
    {
        return $this->loadMissing('stocks')->stocks->firstWhere('warehouse_id', $warehouse)?->shelf;
    }

    /** "Rak A-03", tapi tempat yang ditulis penuh macam "Bilik sejuk bawah" dibiarkan. */
    public static function shelfName(string $shelf): string
    {
        return mb_strlen($shelf) > 7 ? $shelf : __('Shelf :s', ['s' => $shelf]);
    }

    /** Boleh dijual: yang ada di rak tolak yang dah ditempah order. */
    public function free(): int
    {
        if (! $this->bundle) {
            return $this->on_hand - $this->reserved;
        }

        // Isi satu bundle mesti keluar dari gudang yang sama.
        return $this->loadMissing('parts.stocks')->parts->flatMap(fn ($p) => $p->stocks->pluck('warehouse_id'))->unique()->sum(fn ($w) => $this->freeAt($w));
    }

    /** Boleh dijual dari satu gudang. Bundle ikut barang yang paling sikit. */
    public function freeAt(int $warehouse): int
    {
        if ($this->bundle) {
            return (int) $this->loadMissing('parts.stocks')->parts->map(fn ($p) => intdiv(max(0, $p->freeAt($warehouse)), max(1, $p->pivot->qty)))->min();
        }

        return $this->loadMissing('stocks')->stocks->firstWhere('warehouse_id', $warehouse)?->free() ?? 0;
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
            'out' => $q->where(fn ($w) => $w->where(fn ($a) => $a->where('bundle', false)->whereColumn('on_hand', '<=', 'reserved'))->orWhereIn('id', self::bundles(fn ($n) => $n <= 0))),
            'low' => $q->where(fn ($w) => $w->where(fn ($a) => $a->where('bundle', false)->whereColumn('on_hand', '>', 'reserved')->whereRaw('on_hand <= reserved + low_at'))
                ->orWhereIn('id', self::bundles(fn ($n, $p) => $n > 0 && $n <= $p->low_at))),
            default => null,
        };
    }

    /** Bundle yang bilangannya memenuhi syarat. Dikira di sini, sebab ia bergantung pada isi di setiap gudang. */
    private static function bundles(callable $ok): array
    {
        return self::where('bundle', true)->with('parts.stocks')->get()->filter(fn ($p) => $ok($p->free(), $p))->modelKeys();
    }

    /** Senarai produk dengan bilangan di satu gudang sahaja. Untuk dibaca, bukan untuk disimpan. */
    public static function at(int $warehouse): Builder
    {
        $col = ['id', 'team_id', 'name', 'variant', 'sku', 'barcode', 'photo', 'active', 'bundle', 'price', 'cost', 'low_at', 'grams', 'supplier_id', 'shop', 'category', 'about', 'created_at', 'updated_at'];

        return self::fromSub(DB::table('products as x')->leftJoin('stocks as s', fn ($j) => $j->on('s.product_id', '=', 'x.id')->where('s.warehouse_id', $warehouse))
            ->where('x.team_id', app(Tenant::class)->id)->select([...array_map(fn ($c) => "x.$c", $col), DB::raw('coalesce(s.on_hand, 0) as on_hand'), DB::raw('coalesce(s.reserved, 0) as reserved'), 's.shelf']), 'products');
    }

    /** Barang yang betul-betul ada di rak. */
    public function scopePhysical(Builder $q): void
    {
        $q->where('bundle', false);
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $s === '' || $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")->orWhereLike('variant', "%$s%")->orWhereHas('stocks', fn ($x) => $x->whereLike('shelf', "$s%"))->orWhere('barcode', $s));
    }
}
