<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Tempat stok disimpan. Yang paling atas dalam susunan ialah gudang utama. */
class Warehouse extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'rank' => 0];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    /** Gudang yang masih dipakai, ikut susunan pilihan kedai. */
    public function scopeOpen(Builder $q): void
    {
        $q->where('active', true)->orderBy('rank')->orderBy('id');
    }

    public static function main(): self
    {
        return self::open()->firstOrFail();
    }

    /** Pilihan gudang untuk borang. Kosong bila kedai hanya ada satu, supaya skrin kekal ringkas. */
    public static function choices(): Collection
    {
        $all = self::open()->get();

        return $all->count() > 1 ? $all->keyBy('id') : collect();
    }

    /** Gudang yang diminta kalau masih dipakai, atau gudang utama. */
    public static function pick(?int $id): self
    {
        return ($id ? self::open()->find($id) : null) ?? self::main();
    }

    /** Gudang yang dipilih staf pada skrin stok dan pack. Pilihannya diingat sampai ditukar. */
    public static function here(Request $r): ?self
    {
        $all = self::choices();
        $me = $r->user();
        if ($r->has('warehouse')) {
            $id = $all[$r->integer('warehouse')]->id ?? null;
            $me->warehouse_id === $id || $me->update(['warehouse_id' => $id]);
        }

        return $all[$me->warehouse_id] ?? null;
    }

    public function place(): string
    {
        return implode(', ', array_unique(array_filter([$this->city, $this->state])));
    }

    public function fullAddress(): string
    {
        return implode(', ', array_filter([$this->address, trim("$this->postcode $this->city"), $this->state]));
    }

    /** Alamat cukup untuk courier datang ambil. */
    public function ready(): bool
    {
        return $this->contact && $this->phone && $this->address && $this->postcode && $this->city && $this->state;
    }
}
