<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sentiasa dicapai melalui pulangan, jadi ikut had syarikat pulangan tu. */
class ReturnItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function missing(): int
    {
        return $this->qty - $this->good - $this->damaged;
    }
}
