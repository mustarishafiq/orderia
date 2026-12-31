<?php

namespace App\Support\Market;

use App\Models\MarketShop;
use App\Models\Order;
use Carbon\CarbonInterface;
use FPDF;
use Illuminate\Support\Carbon;

/** Kedai Shopee contoh, dalam bentuk jawapan yang sama, supaya aliran penuh boleh dicuba tanpa akaun. */
class ShopeeDemo
{
    /** id iklan => nama, SKU induk, stok, variasi (nama, SKU, harga RM) */
    private const ITEMS = [
        9001 => ['Sambal Garing Bilis Ikan Bilis Rangup', 1400, [['240 g', 'SG-240', 20.90]]],
        9002 => ['Serunding Daging Kelantan Asli', 980, [['200 g', 'SD-200', 26.90]]],
        9003 => ['Kerepek Pisang Tanduk', 1300, [['Masin 300 g', 'KP-300', 13.90], ['Manis 300 g', 'KP-300M', 13.90]]],
        9004 => ['Biskut Bangkit Kelapa Cair di Mulut', 800, [['Balang', 'BB-500', 23.90]]],
        9005 => ['Tart Nanas Gulung Homemade', 850, [['40 biji', 'TN-040', 34.90]]],
        9006 => ['Rendang Pes Segera', 950, [['180 g', 'RP-180', 16.90]]],
        9007 => ['Dodol Durian Tradisional', 60, [['500 g', 'DD-500', 18.90]]],
    ];

    private const BUYERS = [['Nor****ah', 'Kajang', 'Selangor', '43000'], ['Tan ****ng', 'Petaling Jaya', 'Selangor', '46000'], ['Muh****ul', 'Johor Bahru', 'Johor', '80100'], ['Siti ****na', 'Ipoh', 'Perak', '31400'],
        ['Kav****an', 'Klang', 'Selangor', '41000'], ['Faiz ****an', 'Kuantan', 'Pahang', '25200'], ['Lee ****in', 'George Town', 'Pulau Pinang', '10200'], ['Azl****di', 'Kota Bharu', 'Kelantan', '15200'], ['Jul****us', 'Kuching', 'Sarawak', '93050']];

    public static function sn(CarbonInterface $t): string
    {
        return $t->format('ymdHis').'DM';
    }

    public static function answer(string $path, array $d, MarketShop $s): array
    {
        return match ($path) {
            'shop/get_shop_info' => ['shop_name' => $s->name],
            'order/get_order_list' => ['response' => ['more' => false, 'next_cursor' => '', 'order_list' => array_map(fn ($sn) => ['order_sn' => $sn], self::changed($d, $s))]],
            'order/get_order_detail' => ['response' => ['order_list' => array_map(fn ($sn) => self::detail($sn, self::next(Order::where('market_shop_id', $s->id)->where('ext', $sn)->first())), explode(',', $d['order_sn_list']))]],
            'logistics/get_shipping_parameter' => ['response' => self::ways()],
            'logistics/get_tracking_number' => ['response' => ['tracking_number' => self::awb($d['order_sn'])]],
            'logistics/get_shipping_document_parameter' => ['response' => ['result_list' => array_map(fn ($o) => $o + ['suggest_shipping_document_type' => 'THERMAL_AIR_WAYBILL', 'selectable_shipping_document_type' => ['THERMAL_AIR_WAYBILL']], $d['order_list'])]],
            'logistics/create_shipping_document' => ['response' => ['result_list' => $d['order_list']]],
            'logistics/get_shipping_document_result' => ['response' => ['result_list' => array_map(fn ($o) => $o + ['status' => 'READY'], $d['order_list'])]],
            'logistics/download_shipping_document' => ['file' => self::label(array_column($d['order_list'], 'order_sn'))],
            'payment/get_escrow_detail_batch' => ['response' => Order::where('market_shop_id', $s->id)->whereIn('ext', $d['order_sn_list'])->get()->map(fn ($o) => ['escrow_detail' => ['order_sn' => $o->ext, 'order_income' => ['escrow_amount' => round($o->total * .905 / 100, 2)]]])->all()],
            'product/get_item_list' => ['response' => ['item' => $d['item_status'] === 'NORMAL' ? array_map(fn ($id) => ['item_id' => $id], array_keys(self::ITEMS)) : [], 'has_next_page' => false]],
            'product/get_item_base_info' => ['response' => ['item_list' => array_map(self::item(...), array_map('intval', explode(',', $d['item_id_list'])))]],
            'product/get_model_list' => ['response' => self::models($d['item_id'])],
            'sellerchat/get_conversation_list', 'sellerchat/get_message', 'sellerchat/upload_image', 'sellerchat/send_message' => ChatDemo::shopee($path, $d, $s),
            default => ['response' => []],
        };
    }

    /** Order baharu setiap pusingan, dan order yang bergerak di pihak courier. */
    private static function changed(array $d, MarketShop $s): array
    {
        $now = now();
        if ($d['order_status'] ?? null) {
            return $d['order_status'] === 'READY_TO_SHIP' ? array_map(fn ($i) => self::sn($now->copy()->subMinutes(7 + $i * 23)), range(0, 8)) : [];
        }
        $new = array_map(fn ($i) => self::sn($now->copy()->subSeconds($i * 41 + 5)), range(0, $now->minute % 3));

        return [...$new, ...Order::where('market_shop_id', $s->id)->whereNotIn('ext_status', ['COMPLETED', 'CANCELLED'])->latest('id')->limit(200)->get()->filter(fn ($o) => self::next($o) !== $o->ext_status)->pluck('ext')->all()];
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

    /** Kandungan order sentiasa sama untuk nombor yang sama. */
    public static function detail(string $sn, string $status): array
    {
        $h = crc32($sn);
        $made = Carbon::createFromFormat('ymdHis', substr($sn, 0, 12), config('app.timezone'));
        [$name, $city, $state, $zip] = self::BUYERS[$h % 9];
        $pick = array_unique([[9001, 9002, 9003, 9001, 9005, 9006, 9004, 9003, 9002, 9001, 9007, 9006][$h % 12], ...(($h >> 5) % 3 === 0 ? [[9003, 9004, 9001][($h >> 7) % 3]] : [])]);

        return ['order_sn' => $sn, 'order_status' => $status, 'create_time' => $made->timestamp, 'pay_time' => $status === 'UNPAID' ? null : $made->timestamp + 60, 'ship_by_date' => $made->copy()->addDays(2)->endOfDay()->timestamp,
            'message_to_seller' => $h % 11 === 0 ? 'Tolong balut elok-elok ya.' : '', 'buyer_username' => 'pembeli'.$h % 1000, 'buyer_user_id' => $h, 'shipping_carrier' => ['SPX Express', 'J&T Express', 'SPX Express', 'Standard Delivery'][$h % 4],
            'buyer_cancel_reason' => $status === 'IN_CANCEL' ? 'Tersalah pilih variasi' : '',
            'recipient_address' => ['name' => $name, 'phone' => '******'.sprintf('%02d', $h % 100), 'city' => $city, 'state' => $state, 'zipcode' => $zip, 'full_address' => "****** $zip $city, $state"],
            'package_list' => [['package_number' => 'PKG'.$h]],
            'item_list' => array_values(array_map(function ($id) use ($h) {
                [$n, , $v] = self::ITEMS[$id];
                [$vn, $sku, $rm] = $v[0];

                return ['item_id' => $id, 'model_id' => count($v) > 1 ? $id * 10 + 1 : 0, 'item_name' => $n, 'model_name' => count($v) > 1 ? $vn : '', 'item_sku' => '', 'model_sku' => $sku,
                    'model_quantity_purchased' => 1 + ($h >> 3) % 2, 'model_original_price' => $rm, 'model_discounted_price' => $rm, 'weight' => .3];
            }, $pick))];
    }

    private static function item(int $id): array
    {
        [$n, $stock, $v] = self::ITEMS[$id];

        return ['item_id' => $id, 'item_name' => $n, 'item_sku' => count($v) > 1 ? '' : $v[0][1], 'has_model' => count($v) > 1, 'weight' => '0.3', 'image' => ['image_url_list' => []],
            'price_info' => [['original_price' => $v[0][2]]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => $stock]]];
    }

    private static function models(int $id): array
    {
        [, $stock, $v] = self::ITEMS[$id];

        return ['tier_variation' => [['name' => 'Perisa', 'option_list' => array_map(fn ($x) => ['option' => $x[0]], $v)]],
            'model' => array_map(fn ($x, $i) => ['model_id' => $id * 10 + $i + 1, 'tier_index' => [$i], 'model_sku' => $x[1], 'price_info' => [['original_price' => $x[2]]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => $stock]]], $v, array_keys($v))];
    }

    private static function ways(): array
    {
        $day = fn ($n) => ['date' => today()->addDays($n)->addHours(12)->timestamp, 'pickup_time_id' => 'demo-'.$n, 'flags' => $n === 1 ? ['recommended'] : []];

        return ['info_needed' => ['pickup' => ['address_id', 'pickup_time_id'], 'dropoff' => []], 'pickup' => ['address_list' => [['address_id' => 1, 'address_flag' => ['pickup_address'], 'time_slot_list' => [$day(1), $day(2), $day(3)]]]]];
    }

    public static function awb(string $sn): string
    {
        return 'DEMOSP'.sprintf('%010d', crc32($sn));
    }

    public static function label(array $sn, string $title = 'Shopee'): string
    {
        $p = new FPDF('P', 'mm', [100, 150]);
        $p->SetMargins(7, 7, 7);
        $p->SetAutoPageBreak(false);
        foreach (Order::with('items')->whereIn('ext', $sn)->orderBy('id')->get() as $o) {
            $p->AddPage();
            foreach ([[$title, 18, 'B'], [$o->tracking, 14, 'B'], ['CONTOH SAHAJA. Label ni tak sah untuk courier.', 9, ''], ['', 6, ''], [$o->name, 13, 'B'], [$o->fullAddress(), 11, ''], ['', 6, ''], ["$o->ext\nOrder #$o->number", 11, ''], [$o->items->map(fn ($i) => "$i->qty x $i->name")->implode("\n"), 10, '']] as [$t, $size, $w]) {
                $p->SetFont('Helvetica', $w, $size);
                $p->MultiCell(0, $size * .5, mb_convert_encoding((string) $t, 'ISO-8859-1', 'UTF-8'));
            }
        }

        return $p->Output('S');
    }
}
