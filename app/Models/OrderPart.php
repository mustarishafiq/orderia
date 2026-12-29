<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Satu jenis barang yang betul-betul keluar dari rak untuk satu baris order. */
class OrderPart extends Model
{
    /** Unit bagi satu baris: bilangan dalam satu bundle didarab bilangan yang dibeli. */
    public const UNITS = 'order_items.qty * order_parts.each';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Barang bersama order. Pemanggil wajib hadkan kepada order atau syarikat sendiri. */
    public static function rows(): Builder
    {
        return DB::table('order_parts')->join('order_items', 'order_items.id', '=', 'order_parts.order_item_id')->join('orders', 'orders.id', '=', 'order_items.order_id');
    }
}
