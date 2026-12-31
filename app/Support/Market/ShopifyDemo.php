<?php

namespace App\Support\Market;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\StoreOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Kedai Shopify contoh, dalam bentuk jawapan yang sama, supaya aliran penuh boleh dicuba tanpa akaun. */
class ShopifyDemo
{
    public const PLACE = ['domain' => 'kedai-contoh.myshopify.com', 'place' => '1', 'places' => ['1' => 'Stor utama', '2' => 'Kedai Bangi']];

    /** id variasi => nama, stok, variasi, SKU, harga RM, gram */
    private const ITEMS = [
        7001 => ['Sambal Garing Bilis Rumah', 1350, '240 g', 'SG-240', 18.90, 300],
        7002 => ['Serunding Daging Asli', 960, '200 g', 'SD-200', 24.50, 260],
        7003 => ['Kerepek Pisang Masin', 1280, '300 g', 'KP-300', 11.90, 340],
        7004 => ['Rendang Pes Segera', 940, '180 g', 'RP-180', 15.90, 220],
        7005 => ['Tart Nanas Gulung', 830, '40 biji', 'TN-040', 32.00, 700],
        7006 => ['Kotak Hadiah Raya', 24, null, 'SF-RAYA', 75.00, 1500],
    ];

    private const BUYERS = [['Nur Syafiqah', '12, Jalan Contoh 3', '43650', 'Bandar Baru Bangi', 'Selangor'], ['Lim Jia Hui', '8, Lorong Contoh 7', '11900', 'Bayan Lepas', 'Penang'], ['Ahmad Firdaus', '27, Jalan Contoh 15', '80300', 'Johor Bahru', 'Johor'],
        ['Kavitha Raman', '5, Taman Contoh', '31400', 'Ipoh', 'Perak'], ['Dayang Sofea', '19, Jalan Contoh 2', '93350', 'Kuching', 'Sarawak'], ['Hafiz Rahman', '3, Jalan Contoh 21', '55100', 'Kuala Lumpur', 'Kuala Lumpur']];

    public static function sn(CarbonInterface $t): string
    {
        return '5'.$t->format('ymdHis').'1';
    }

    public static function answer(string $path, array $d, MarketShop $s): array
    {
        return match ($path) {
            'shop' => ['locations' => ['nodes' => array_map(fn ($id, $n) => ['id' => "gid://shopify/Location/$id", 'name' => $n, 'isActive' => true, 'fulfillsOnlineOrders' => $id === 1], array_keys(self::PLACE['places']), self::PLACE['places'])]],
            'orders' => ['orders' => self::page(array_map(fn ($sn) => ['id' => "gid://shopify/Order/$sn"], self::changed($d)))],
            'details' => ['nodes' => array_map(fn ($id) => self::order(Shopify::num($id), $s), $d['ids'])],
            'items' => ['productVariants' => self::page(array_map(self::item(...), array_keys(self::ITEMS)))],
            'levels' => ['nodes' => array_map(fn ($id) => ['id' => $id, 'inventoryItem' => ['id' => $id, 'tracked' => true, 'inventoryLevel' => ['quantities' => [['quantity' => (int) Listing::where('market_shop_id', $s->id)->where('model_id', Shopify::num($id))->value('stock')]]]]], $d['ids'])],
            'parcels' => ['order' => ['cancelledAt' => null, 'displayFulfillmentStatus' => 'UNFULFILLED', 'displayFinancialStatus' => 'PENDING', 'fulfillments' => [],
                'fulfillmentOrders' => ['nodes' => [['id' => $d['id'], 'status' => 'OPEN', 'supportedActions' => [['action' => 'CREATE_FULFILLMENT']], 'deliveryMethod' => ['methodType' => 'SHIPPING'], 'assignedLocation' => ['location' => ['id' => 'gid://shopify/Location/1']]]]]]],
            'fulfil' => ['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/'.random_int(100000, 999999)], 'userErrors' => []]],
            default => [],
        };
    }

    private static function page(array $rows): array
    {
        return ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => $rows];
    }

    /** Order baharu setiap beberapa minit. */
    private static function changed(array $d): array
    {
        if (str_contains($d['q'], 'status:open')) {
            return array_map(fn ($i) => self::sn(now()->subMinutes(18 + $i * 37)), range(0, 6));
        }

        return now()->minute % 3 === 0 ? [self::sn(now()->subSeconds(30))] : [];
    }

    private static function item(int $id): array
    {
        [$n, $stock, $v, $sku, $rm, $g] = self::ITEMS[$id];

        return ['id' => "gid://shopify/ProductVariant/$id", 'title' => $v ?? 'Default Title', 'sku' => $sku, 'price' => (string) $rm, 'product' => ['id' => "gid://shopify/Product/{$id}0", 'title' => $n, 'status' => 'ACTIVE', 'featuredMedia' => null],
            'inventoryItem' => ['measurement' => ['weight' => ['unit' => 'GRAMS', 'value' => $g]], 'inventoryLevel' => ['quantities' => [['quantity' => $stock]]]]];
    }

    /** Kandungan order sentiasa sama untuk nombor yang sama. */
    private static function order(string $sn, MarketShop $s): array
    {
        $h = crc32($sn);
        $x = StoreOrder::where('market_shop_id', $s->id)->where('ref', $sn)->first();
        [$name, $line, $zip, $city, $state] = self::BUYERS[$h % 6];
        $pick = array_values(array_unique([7001 + $h % 5, 7001 + ($h >> 4) % 6]));
        $rm = fn (float $n) => ['shopMoney' => ['amount' => number_format($n, 2, '.', '')]];
        $sub = array_sum(array_map(fn ($id, $k) => self::ITEMS[$id][4] * ($k ? 1 : 1 + ($h >> 8) % 2), $pick, array_keys($pick)));
        $how = ['Cash on Delivery (COD)', 'Bank Deposit', 'shopify_payments', 'shopify_payments'][($h >> 2) % 4];
        $money = $x->money ?? ($how === 'shopify_payments' ? 'PAID' : 'PENDING');

        return ['id' => "gid://shopify/Order/$sn", 'name' => '#'.(1000 + (int) (Carbon::createFromFormat('ymdHis', substr($sn, 1, 12), config('app.timezone'))->diffInMinutes('2026-01-01', true) % 9000)), 'createdAt' => Carbon::createFromFormat('ymdHis', substr($sn, 1, 12), config('app.timezone'))->toIso8601String(),
            'cancelledAt' => $x?->cancelled_at?->toIso8601String(), 'displayFinancialStatus' => $money, 'displayFulfillmentStatus' => $x?->fulfilled_at ? 'FULFILLED' : 'UNFULFILLED', 'paymentGatewayNames' => [$how],
            'note' => $h % 5 === 0 ? 'Tolong bungkus sebagai hadiah' : null, 'email' => 'pembeli'.($h % 900 + 100).'@example.test', 'phone' => null, 'sourceName' => 'web',
            'currentTotalPriceSet' => $rm($sub + 8), 'currentShippingPriceSet' => $rm(8), 'totalOutstandingSet' => $rm($money === 'PAID' ? 0 : $sub + 8),
            'shippingAddress' => ['name' => $name, 'company' => null, 'phone' => '6011000'.sprintf('%05d', 4000 + $h % 900), 'address1' => $line, 'address2' => null, 'city' => $city, 'zip' => $zip, 'province' => $state, 'country' => 'Malaysia', 'countryCodeV2' => 'MY'],
            'fulfillmentOrders' => ['nodes' => [['deliveryMethod' => ['methodType' => 'SHIPPING']]]],
            'fulfillments' => $x?->fulfilled_at ? [['id' => 'gid://shopify/Fulfillment/'.($x->parcels[0] ?? 1), 'status' => 'SUCCESS', 'displayStatus' => 'FULFILLED', 'trackingInfo' => [['number' => $x->tracking]]]] : [],
            'lineItems' => self::page(array_map(fn ($id, $k) => ['id' => "gid://shopify/LineItem/$sn$k", 'title' => self::ITEMS[$id][0], 'variantTitle' => self::ITEMS[$id][2], 'sku' => self::ITEMS[$id][3], 'currentQuantity' => $k ? 1 : 1 + ($h >> 8) % 2, 'unfulfilledQuantity' => $k ? 1 : 1 + ($h >> 8) % 2,
                'requiresShipping' => true, 'originalUnitPriceSet' => $rm(self::ITEMS[$id][4]), 'discountedUnitPriceSet' => $rm(self::ITEMS[$id][4]), 'variant' => ['id' => "gid://shopify/ProductVariant/$id"], 'product' => ['id' => "gid://shopify/Product/{$id}0"]], $pick, array_keys($pick)))];
    }
}
