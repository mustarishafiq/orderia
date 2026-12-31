<?php

namespace App\Support\Market;

use App\Models\MarketShop;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Kedai TikTok Shop contoh, dalam bentuk jawapan yang sama, supaya aliran penuh boleh dicuba tanpa akaun. */
class TikTokDemo
{
    /** id produk => nama, stok, variasi, SKU, harga RM */
    private const ITEMS = [
        8001 => ['Sambal Garing Bilis Viral TikTok', 1400, '240 g', 'SG-240', 19.90],
        8002 => ['Serunding Daging Kelantan', 980, '200 g', 'SD-200', 25.90],
        8003 => ['Kerepek Pisang Tanduk Rangup', 1300, 'Masin 300 g', 'KP-300', 12.90],
        8004 => ['Biskut Bangkit Kelapa', 800, 'Balang', 'BB-500', 22.90],
        8005 => ['Tart Nanas Gulung', 850, '40 biji', 'TN-040', 33.90],
        8006 => ['Combo Raya Sambal dan Serunding', 40, '1 set', 'TT-RAYA', 42.90],
    ];

    private const BUYERS = [['A***h', 'Shah Alam', 'Selangor', '40150'], ['W** J**', 'Cheras', 'Kuala Lumpur', '56100'], ['H***i', 'Seremban', 'Negeri Sembilan', '70300'], ['N***n', 'Alor Setar', 'Kedah', '05100'],
        ['P***a', 'Batu Pahat', 'Johor', '83000'], ['I***l', 'Kuala Terengganu', 'Terengganu', '20050'], ['C** M**', 'Kota Kinabalu', 'Sabah', '88300']];

    private const STATUS = ['UNPAID' => 'UNPAID', 'READY_TO_SHIP' => 'AWAITING_SHIPMENT', 'PROCESSED' => 'AWAITING_COLLECTION', 'SHIPPED' => 'IN_TRANSIT', 'COMPLETED' => 'COMPLETED', 'CANCELLED' => 'CANCELLED'];

    public static function sn(CarbonInterface $t): string
    {
        return '57'.$t->format('ymdHis').'01';
    }

    public static function answer(string $path, array $d, MarketShop $s): array
    {
        $id = (string) ($d['id'] ?? '');
        $b = $d['b'] ?? [];

        return match ($path) {
            'order/202309/orders/search' => ['orders' => array_map(fn ($sn) => ['id' => $sn], self::changed($b, $s)), 'next_page_token' => ''],
            'order/202507/orders' => ['orders' => array_map(fn ($sn) => self::detail($sn, Order::where('market_shop_id', $s->id)->where('ext', $sn)->first()), explode(',', $d['q']['ids']))],
            'fulfillment/202309/packages/{id}/handover_time_slots' => ['can_pickup' => true, 'can_drop_off' => true, 'pickup_slots' => array_map(fn ($n) => ['start_time' => today()->addDays($n)->addHours(10)->timestamp, 'end_time' => today()->addDays($n)->addHours(18)->timestamp, 'avaliable' => true], [1, 2, 3])],
            'fulfillment/202309/packages/{id}/shipping_documents' => ['doc_url' => "https://contoh.example/$id", 'tracking_number' => self::awb(substr($id, 2))],
            'return_refund/202602/cancellations' => ['cancel_id' => $b['order_id'], 'cancel_status' => 'CANCELLATION_REQUEST_SUCCESS'],
            'return_refund/202602/cancellations/search' => ['cancellations' => [['cancel_id' => $b['order_ids'][0], 'order_id' => $b['order_ids'][0]]]],
            'return_refund/202309/reject_reasons' => ['reasons' => [['name' => 'seller_reject_apply_product_has_been_packed']]],
            'finance/202501/orders/{id}/statement_transactions' => ($o = Order::where('market_shop_id', $s->id)->where('ext', $id)->first()) ? ['settlement_amount' => number_format($o->total * .92 / 100, 2, '.', ''), 'sku_transactions' => [[]]] : [],
            'product/202502/products/search' => ['products' => $b['status'] === 'ACTIVATE' ? array_map(fn ($i) => ['id' => (string) $i], array_keys(self::ITEMS)) : [], 'next_page_token' => ''],
            'product/202309/products/{id}' => self::item((int) $id),
            'customer_service/202309/conversations', 'customer_service/202309/conversations/{id}/messages', 'customer_service/202309/images/upload', 'customer_service/202606/conversations/{id}/messages' => ChatDemo::tiktok($path, $d, $s),
            default => [],
        };
    }

    /** Order baharu setiap pusingan, dan order yang bergerak di pihak courier. */
    private static function changed(array $b, MarketShop $s): array
    {
        $now = now();
        $mine = fn () => Order::where('market_shop_id', $s->id);
        if ($b['is_buyer_request_cancel'] ?? false) {
            return $mine()->asking()->pluck('ext')->all();
        }
        if ($status = $b['order_status'] ?? null) {
            return match ($status) {
                'AWAITING_SHIPMENT' => array_map(fn ($i) => self::sn($now->copy()->subMinutes(64 + $i * 37)), range(0, 5)),
                'ON_HOLD' => array_slice(array_filter(array_map(fn ($i) => self::sn($now->copy()->subSeconds(90 + $i)), range(0, 60)), self::fresh(...)), 0, 1),
                default => [],
            };
        }

        return [...($now->minute % 2 ? [self::sn($now->copy()->subSeconds(20))] : []), ...$mine()->whereNotIn('ext_status', ['COMPLETED', 'CANCELLED'])->latest('id')->limit(200)->get()->filter(fn ($o) => self::next($o->ext, $o) !== $o->ext_status)->pluck('ext')->all()];
    }

    /** Sebahagian order baru masih dalam tempoh sejam pembeli boleh batal. */
    private static function fresh(string $sn): bool
    {
        return crc32($sn) % 4 === 0 && self::made($sn)->gt(now()->subHour());
    }

    private static function made(string $sn): Carbon
    {
        return Carbon::createFromFormat('ymdHis', substr($sn, 2, 12), config('app.timezone'));
    }

    private static function next(string $sn, ?Order $o): string
    {
        return match (true) {
            ! $o, in_array($o->ext_status, ['UNPAID', 'ON_HOLD'], true) => self::fresh($sn) ? 'ON_HOLD' : 'READY_TO_SHIP',
            $o->ext_status === 'PROCESSED' && $o->status === 'ready' && $o->packed_at?->lt(now()->subMinute()) => 'SHIPPED',
            $o->ext_status === 'SHIPPED' && $o->shipped_at?->lt(now()->subMinute()) => 'COMPLETED',
            default => $o->ext_status,
        };
    }

    /** Kandungan order sentiasa sama untuk nombor yang sama. */
    private static function detail(string $sn, ?Order $o): array
    {
        $h = crc32($sn);
        $at = self::made($sn)->timestamp;
        $status = self::next($sn, $o);
        [$name, $city, $state, $zip] = self::BUYERS[$h % 7];
        $pick = [8001 + $h % 6, ...(($h >> 5) % 3 === 0 ? [8001 + ($h >> 7) % 5] : []), ...(($h >> 3) % 2 ? [8001 + $h % 6] : [])];
        $awb = $o?->arranged_at ? self::awb($sn) : '';

        return ['id' => $sn, 'user_id' => (string) $h, 'status' => self::STATUS[$status] ?? ($status === 'ON_HOLD' ? 'ON_HOLD' : ($o?->arranged_at ? 'AWAITING_COLLECTION' : 'AWAITING_SHIPMENT')), 'is_buyer_request_cancel' => $status === 'IN_CANCEL', 'cancel_reason' => $status === 'IN_CANCEL' ? 'Jumpa harga lebih murah' : '',
            'create_time' => $at, 'paid_time' => $at + 40, 'rts_sla_time' => $at + 2 * 86400, 'fulfillment_type' => 'FULFILLMENT_BY_SELLER', 'shipping_type' => 'TIKTOK', 'shipping_provider' => $h % 3 ? 'J&T Express' : 'Ninja Van', 'tracking_number' => $awb,
            'buyer_message' => $h % 9 === 0 ? 'Nak cepat sikit boleh?' : '', 'packages' => [['id' => "11$sn"]],
            // Semasa tempoh tunggu, TikTok belum beri alamat.
            'recipient_address' => $status === 'ON_HOLD' ? ['name' => $name] : ['name' => $name, 'phone_number' => '(+60)1******'.sprintf('%02d', $h % 100), 'postal_code' => $zip, 'full_address' => "*** $zip $city, $state", 'district_info' => [['address_level' => 'L1', 'address_name' => $state], ['address_level' => 'L2', 'address_name' => $city]]],
            'line_items' => array_map(function ($id) use ($sn) {
                [$n, , $v, $sku, $rm] = self::ITEMS[$id];

                return ['product_id' => (string) $id, 'sku_id' => "{$id}1", 'product_name' => $n, 'sku_name' => $v, 'seller_sku' => $sku, 'original_price' => (string) $rm, 'seller_discount' => '0', 'package_id' => "11$sn"];
            }, $pick)];
    }

    private static function item(int $id): array
    {
        [$n, $stock, $v, $sku, $rm] = self::ITEMS[$id];

        return ['id' => (string) $id, 'title' => $n, 'package_weight' => ['unit' => 'KILOGRAM', 'value' => '0.3'],
            'skus' => [['id' => "{$id}1", 'seller_sku' => $sku, 'price' => ['sale_price' => (string) $rm], 'sales_attributes' => [['value_name' => $v]], 'inventory' => [['warehouse_id' => '1', 'quantity' => $stock]]]]];
    }

    private static function awb(string $sn): string
    {
        return 'DEMOTT'.sprintf('%010d', crc32($sn));
    }

    public static function label(string $url): string
    {
        return ShopeeDemo::label([substr(basename($url), 2)], 'TikTok Shop');
    }
}
