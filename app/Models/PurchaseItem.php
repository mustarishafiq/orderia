<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sentiasa dicapai melalui belian, jadi ikut had syarikat belian tu. */
class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = ['got' => 0, 'damaged' => 0];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function left(): int
    {
        return max(0, $this->qty - $this->got);
    }
}
