<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sentiasa dicapai melalui order, jadi ikut had syarikat order tu. */
class OrderItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Barang sebenar: produk tu sendiri, atau isi bundle masa order dibuat. */
    public function parts(): HasMany
    {
        return $this->hasMany(OrderPart::class)->orderBy('id');
    }

    /** Isi bundle untuk dibaca, contohnya "2 x Sambal 240 g, 1 x Serunding 200 g". Kosong kalau bukan bundle. */
    public function contents(): ?string
    {
        return $this->product?->bundle ? $this->parts->map(fn ($p) => $p->each.' x '.trim($p->product->name.' '.$p->product->variant))->implode(', ') : null;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
