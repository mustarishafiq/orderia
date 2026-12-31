<?php

namespace App\Support\Market;

use App\Models\MarketShop;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Kedai Lazada contoh, dalam bentuk jawapan yang sama, supaya aliran penuh boleh dicuba tanpa akaun. */
class LazadaDemo
{
    /** id produk => nama, stok, variasi, SKU, harga RM */
    private const ITEMS = [
        6001 => ['Sambal Garing Bilis Rumah', 1350, '240 g', 'SG-240', 21.90],
        6002 => ['Serunding Daging Asli', 960, '200 g', 'SD-200', 27.50],
        6003 => ['Kerepek Pisang Masin', 1280, '300 g', 'KP-300', 13.50],
        6004 => ['Rendang Pes Segera', 940, '180 g', 'RP-180', 17.50],
        6005 => ['Tart Nanas Gulung', 830, '40 biji', 'TN-040', 34.90],
        6006 => ['Set Hadiah Kampung', 30, 'Kotak', 'LZ-HADIAH', 68.00],
    ];

    private const BUYERS = [['F****a', 'Ampang', 'Selangor', '68000'], ['T****g', 'Georgetown', 'Pulau Pinang', '10050'], ['Z****i', 'Kota Bharu', 'Kelantan', '15000'], ['S****h', 'Ipoh', 'Perak', '30000'],
        ['D****l', 'Miri', 'Sarawak', '98000'], ['R****n', 'Kuantan', 'Pahang', '25000'], ['M****a', 'Muar', 'Johor', '84000']];

    private const STATUS = ['UNPAID' => 'unpaid', 'PROCESSED' => 'ready_to_ship', 'SHIPPED' => 'shipped', 'COMPLETED' => 'delivered', 'CANCELLED' => 'canceled'];

    public static function sn(CarbonInterface $t): string
    {
        return '4'.$t->format('ymdHis').'01';
    }

    public static function answer(string $path, array $d, MarketShop $s): array
    {
        $json = fn (string $k) => json_decode($d[$k] ?? '[]', true);
        $of = fn (string $sn) => Order::where('market_shop_id', $s->id)->where('ext', $sn)->first();

        return match ($path) {
            'orders/get' => ['data' => ['orders' => empty($d['offset']) ? array_map(fn ($sn) => self::head($sn), self::changed($d, $s)) : []]],
            'order/get' => ['data' => self::head($d['order_id'])],
            'orders/items/get' => ['data' => array_map(fn ($sn) => ['order_id' => (string) $sn, 'order_items' => self::lines((string) $sn, $of((string) $sn))], $json('order_ids'))],
            'reverse/getreverseordersforseller' => ['result' => ['success' => true, 'items' => Order::where('market_shop_id', $s->id)->asking()->pluck('ext')->map(fn ($sn) => ['trade_order_id' => $sn])->all()]],
            'order/shipment/providers/get' => ['result' => ['success' => true, 'data' => ['platform_default' => '1', 'shipping_allocate_type' => 'TFS']]],
            'order/fulfill/pack' => ['result' => ['success' => true, 'data' => ['pack_order_list' => array_map(fn ($o) => ['order_id' => $o['order_id'], 'order_item_list' => array_map(fn ($i) => ['order_item_id' => $i, 'item_err_code' => '0', 'package_id' => 'FP'.$o['order_id']], $o['order_item_list'])], $json('packReq')['pack_order_list'])]]],
            'order/package/rts' => ['result' => ['success' => true, 'data' => ['packages' => array_map(fn ($p) => $p + ['item_err_code' => '0'], $json('readyToShipReq')['packages'])]]],
            'order/package/document/get' => ['result' => ['success' => true, 'data' => ['doc_type' => 'PDF', 'file' => base64_encode(ShopeeDemo::label(array_map(fn ($p) => substr($p['package_id'], 2), $json('getDocumentReq')['packages']), 'Lazada'))]]],
            'order/reverse/cancel/validate' => ['data' => ['reason_options' => [['reason_id' => '1', 'reason_name' => 'Out of Stock'], ['reason_id' => '2', 'reason_name' => 'Wrong Price or Pricing Error']]]],
            // Diingat sebentar, supaya semakan selepas ini nampak order tu dah batal.
            'order/reverse/cancel/create', 'order/reverse/cancel/seller/decide' => self::drop($d, $s),
            'finance/transaction/details/get' => ['data' => ($o = $of($d['trade_order_id'])) ? [['amount' => number_format($o->total / 100, 2, '.', ''), 'paid_status' => 'Yes'], ['amount' => number_format(-$o->total * .07 / 100, 2, '.', ''), 'paid_status' => 'Yes']] : []],
            'products/get' => ['data' => ['products' => $d['filter'] === 'live' && empty($d['offset']) ? array_map(self::item(...), array_keys(self::ITEMS)) : []]],
            'im/session/list', 'im/message/list', 'im/message/send', 'im/session/open', 'image/upload' => ChatDemo::lazada($path, $d, $s),
            default => ['data' => []],
        };
    }

    private static function drop(array $d, MarketShop $s): array
    {
        ($d['agree_cancel'] ?? 'true') === 'true' && cache()->put("lazada-batal-$s->id-".($d['order_id'] ?? $d['reverse_order_id']), 1, 60);

        return ['data' => []];
    }

    /** Order baharu setiap pusingan, dan order yang bergerak di pihak courier. */
    private static function changed(array $d, MarketShop $s): array
    {
        $now = now();
        if (isset($d['status'])) {
            return $d['status'] === 'pending' ? array_map(fn ($i) => self::sn($now->copy()->subMinutes(25 + $i * 43)), range(0, 5)) : [];
        }

        return [...($now->minute % 3 === 0 ? [self::sn($now->copy()->subSeconds(30))] : []), ...Order::where('market_shop_id', $s->id)->whereNotIn('ext_status', ['COMPLETED', 'CANCELLED'])->latest('id')->limit(90)->get()->filter(fn ($o) => self::next($o) !== $o->ext_status)->pluck('ext')->all()];
    }

    private static function next(?Order $o): string
    {
        return match (true) {
            ! $o, $o->ext_status === 'UNPAID' => 'READY_TO_SHIP',
            $o->ext_status === 'PROCESSED' && $o->status === 'ready' && $o->packed_at?->lt(now()->subMinute()) => 'SHIPPED',
            $o->ext_status === 'SHIPPED' && $o->shipped_at?->lt(now()->subMinute()) => 'COMPLETED',
            default => $o->ext_status,
        };
    }

    private static function made(string $sn): Carbon
    {
        return Carbon::createFromFormat('ymdHis', substr($sn, 1, 12), config('app.timezone'));
    }

    private static function head(string $sn): array
    {
        $h = crc32($sn);
        [$name, $city, $state, $zip] = self::BUYERS[$h % 7];

        return ['order_id' => $sn, 'created_at' => self::made($sn)->toIso8601String(), 'updated_at' => now()->toIso8601String(), 'buyer_note' => $h % 8 === 0 ? 'Tolong balut elok-elok' : '',
            'address_shipping' => ['first_name' => $name, 'last_name' => '', 'phone' => '60*******'.sprintf('%02d', $h % 100), 'address1' => '***', 'post_code' => $zip, 'address4' => $city, 'address3' => $state]];
    }

    /** Kandungan order sentiasa sama untuk nombor yang sama. */
    private static function lines(string $sn, ?Order $o): array
    {
        $h = crc32($sn);
        $at = self::made($sn);
        $status = $o && cache()->has("lazada-batal-$o->market_shop_id-$sn") ? 'CANCELLED' : self::next($o);
        $pick = [6001 + $h % 6, ...(($h >> 5) % 3 === 0 ? [6001 + ($h >> 7) % 5] : []), ...(($h >> 3) % 2 ? [6001 + $h % 6] : [])];
        $real = self::STATUS[$status] ?? ($o?->arranged_at ? 'ready_to_ship' : 'pending');

        return array_map(function ($id, $n) use ($sn, $h, $at, $status, $real) {
            [$name, , $v, $sku, $rm] = self::ITEMS[$id];

            return ['order_item_id' => $sn.$n, 'order_id' => $sn, 'buyer_id' => $h, 'shop_sku' => "{$id}_MY-{$id}1", 'sku_id' => "{$id}1", 'sku' => $sku, 'name' => $name, 'variation' => $v, 'item_price' => $rm, 'voucher_seller' => 0, 'status' => $real,
                'payment_time' => $at->copy()->addMinute()->getTimestampMs(), 'sla_time_stamp' => $at->copy()->addDays(2)->toIso8601String(), 'shipment_provider' => $h % 3 ? 'LEX MY' : 'J&T Express',
                'package_id' => in_array($real, ['pending', 'unpaid'], true) ? '' : "FP$sn", 'tracking_code' => in_array($real, ['pending', 'unpaid'], true) ? '' : 'DEMOLZ'.sprintf('%010d', $h),
                'need_cancel_confirm' => $status === 'IN_CANCEL', 'reverse_order_id' => $status === 'IN_CANCEL' ? $sn : '', 'reason' => $status === 'IN_CANCEL' ? 'Tukar fikiran' : ''];
        }, $pick, array_keys($pick));
    }

    private static function item(int $id): array
    {
        [$n, $stock, $v, $sku, $rm] = self::ITEMS[$id];

        return ['item_id' => $id, 'attributes' => ['name' => $n], 'skus' => [['SkuId' => (int) "{$id}1", 'SellerSku' => $sku, 'Status' => 'active', 'price' => $rm, 'Available' => $stock, 'package_weight' => '0.3', 'saleProp' => ['saiz' => $v]]]];
    }
}
