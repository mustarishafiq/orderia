<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use Illuminate\Support\Carbon;

/**
 * Bentuk data yang sistem luar nampak, sama untuk API dan webhook.
 *
 * Ini janji kepada pembangun luar: medan boleh ditambah, tapi jangan tukar nama atau buang.
 */
class ApiShape
{
    /** Status dalam sistem => perkataan dalam API. */
    public const STATUS = ['new' => 'new', 'processing' => 'processing', 'ready' => 'packed', 'shipped' => 'shipped', 'done' => 'delivered', 'cancelled' => 'cancelled', 'returned' => 'returned'];

    private const HOLD = ['address' => 'address', 'stock' => 'stock', 'unpaid' => 'unpaid', 'link' => 'unmatched_product'];

    public const ORDER_WITH = ['items'];

    public const PRODUCT_WITH = ['parts.stocks', 'stocks'];

    /** Awalan token bagi order yang masuk melalui API, supaya tak bertembung dengan borang lain. */
    public const TOKEN = 'api:';

    public static function order(Order $o, ?Shopfront $f): array
    {
        $ref = $o->api_key_id && str_starts_with((string) $o->token, self::TOKEN) ? substr($o->token, strlen(self::TOKEN)) : null;

        return [
            'number' => $o->number,
            'reference' => $ref,
            'status' => self::STATUS[$o->status],
            'attention' => self::HOLD[$o->hold] ?? null,
            'channel' => $o->channel,
            'customer' => ['name' => $o->name, 'phone' => $o->phone ?: null, 'email' => $o->email],
            'address' => ['line' => $o->address, 'postcode' => $o->postcode, 'city' => $o->city, 'state' => $o->state],
            'items' => $o->items->map(fn ($i) => ['sku' => $i->sku, 'name' => $i->name, 'variant' => $i->variant, 'quantity' => $i->qty, 'price' => self::rm($i->price)])->all(),
            'subtotal' => self::rm($o->subtotal),
            'shipping' => self::rm($o->shipping),
            'discount' => self::rm($o->discount),
            'total' => self::rm($o->total),
            'payment' => $o->pay === 'paid' ? 'paid' : $o->pay,
            'paid_at' => self::at($o->paid_at),
            'courier' => $o->courier,
            'courier_name' => $o->courierInfo()['name'],
            'tracking' => $o->tracking ?: null,
            'note' => $o->note,
            'buyer_page' => $o->fromMarket() || ! $f ? null : ShopDesk::link($o, $f),
            'created_at' => self::at($o->created_at),
            'shipped_at' => self::at($o->shipped_at),
            'delivered_at' => self::at($o->done_at),
            'cancelled_at' => self::at($o->cancelled_at),
            'updated_at' => self::at($o->updated_at),
        ];
    }

    /** @param int|null $sale harga promosi semasa dalam sen */
    public static function product(Product $p, ?int $sale = null): array
    {
        return [
            'sku' => $p->sku,
            'name' => $p->name,
            'variant' => $p->variant,
            'barcode' => $p->barcode,
            'category' => $p->category,
            'description' => $p->about,
            'price' => self::rm($p->price),
            'sale_price' => $sale !== null && $sale < $p->price ? self::rm($sale) : null,
            'available' => max(0, $p->free()),
            'weight_grams' => $p->grams ?: null,
            'bundle' => (bool) $p->bundle,
            'active' => (bool) $p->active,
            'updated_at' => self::at($p->updated_at),
        ];
    }

    /** Sen kepada ringgit. */
    public static function rm(int $sen): float
    {
        return round($sen / 100, 2);
    }

    private static function at(?Carbon $t): ?string
    {
        return $t?->toIso8601String();
    }
}
