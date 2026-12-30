<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Harga borong: seunit jadi price bila satu order ambil min_qty atau lebih. */
class PriceTier extends Model
{
    use BelongsToTeam;

    /** Bilangan tangga harga paling banyak untuk satu produk. */
    public const MAX = 6;

    public $timestamps = false;

    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
