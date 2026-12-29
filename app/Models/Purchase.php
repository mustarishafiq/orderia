<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Purchase extends Model
{
    use BelongsToTeam;

    /** Dah dipesan dan masih ada barang yang ditunggu. */
    public const COMING = ['ordered', 'partial'];

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'shipping' => 0, 'recost' => true];

    protected function casts(): array
    {
        return ['recost' => 'boolean', 'expect_on' => 'date', 'paid_at' => 'datetime', 'ordered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->orderByDesc('id');
    }

    public function code(): string
    {
        return "PO-$this->number";
    }

    public function isComing(): bool
    {
        return in_array($this->status, self::COMING, true);
    }

    /** Barang dan harga boleh diubah selagi belum ada yang sampai. */
    public function canEdit(): bool
    {
        return in_array($this->status, ['draft', 'ordered'], true) && ! $this->paid_at;
    }

    public function isLate(): bool
    {
        return $this->isComing() && $this->expect_on?->lt(today());
    }

    /** @return array{string,string} nama dan warna */
    public function stage(): array
    {
        return $this->isLate() ? [__('Late'), 's-out'] : [
            'draft' => [__('Draft'), ''], 'ordered' => [__('On the way'), 'b-cod'], 'partial' => [__('Partly arrived'), 'b-low'],
            'done' => [__('Finished'), 'b-ok'], 'cancelled' => [__('Cancelled'), ''],
        ][$this->status];
    }

    public function scopeLate(Builder $q): void
    {
        $q->whereIn('status', self::COMING)->whereDate('expect_on', '<', today());
    }

    public function scopeTab(Builder $q, string $tab): void
    {
        match ($tab) {
            'coming' => $q->whereIn('status', self::COMING),
            'draft', 'done', 'cancelled' => $q->where('status', $tab),
            default => null,
        };
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        $n = preg_replace('/^(po)?[-#\s]*/i', '', $s);
        $s === '' || $q->where(fn ($w) => $w->when(ctype_digit($n) && strlen($n) < 10, fn ($x) => $x->orWhere('number', (int) $n))
            ->orWhereHas('supplier', fn ($x) => $x->whereLike('name', "%$s%"))
            ->orWhereHas('items.product', fn ($x) => $x->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")));
    }
}
