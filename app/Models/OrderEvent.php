<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function text(): string
    {
        return [
            'created' => __('Order created'), 'bought' => __('Ordered by the buyer in the online shop'), 'api' => __('Order came in through the API'), 'proof' => __('Buyer sent the payment receipt'), 'sold' => __('Sold at the counter'), 'processing' => __('Moved to processing'), 'ready' => __('Packed, waiting for pickup'),
            'shipped' => __('Handed to the courier'), 'done' => __('Delivered'), 'cancelled' => __('Order cancelled'),
            'paid' => __('Payment confirmed'), 'edited' => __('Details changed'), 'rehomed' => __('Warehouse changed'), 'stocked' => __('Stock is enough now'),
            'returning' => __('Return started'), 'received' => __('Returned parcel checked in'), 'refunded' => __('Money refunded'), 'norefund' => __('Closed without a refund'), 'unreturned' => __('Return cancelled'),
            'listed' => __('Added to a pick list'), 'unlisted' => __('Taken off the pick list'),
            'courier' => __('Courier chosen'), 'booked' => __('Courier booked'), 'unbooked' => __('Courier booking cancelled'),
            'arranged' => __('Shipment arranged'), 'linked' => __('Product matched'), 'resized' => __('Marketplace changed the quantity'), 'refused' => __('Cancellation request refused'), 'asked' => __('Buyer asked to cancel'), 'askback' => __('Buyer asked for a return'),
            'seller' => __('Seller changed'),
            'invoiced' => __('e-Invoice created'), 'wanted' => __('Buyer asked for an e-Invoice'),
            'paidonline' => __('Paid online'), 'payodd' => __('Online payment needs attention'), 'payback' => __('Online payment settled with the buyer'),
            'codpaid' => __('COD money received'), 'codundone' => __('COD payment undone'),
        ][$this->kind] ?? $this->kind;
    }
}
