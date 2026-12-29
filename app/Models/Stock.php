<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu produk di satu gudang. Hanya StockDesk yang patut mengubah bilangannya. */
class Stock extends Model
{
    use BelongsToTeam;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = ['on_hand' => 0, 'reserved' => 0];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function free(): int
    {
        return $this->on_hand - $this->reserved;
    }
}
