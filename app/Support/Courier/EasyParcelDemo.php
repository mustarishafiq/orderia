<?php

namespace App\Support\Courier;

use App\Models\Shipment;
use FPDF;

/** Jawapan contoh dalam bentuk yang sama dengan EasyParcel, supaya aliran penuh boleh dicuba tanpa akaun. */
class EasyParcelDemo
{
    /** nama, harga asas sen, tambahan setiap kg, had COD dalam RM */
    private const SERVICES = [
        'DEMO-JT' => ['J&T Express', 590, 160, 1000], 'DEMO-NV' => ['Ninja Van', 560, 180, 1500], 'DEMO-PL' => ['Pos Laju', 690, 170, 1000],
        'DEMO-SX' => ['SPX Express', 540, 190, 500], 'DEMO-DH' => ['DHL eCommerce', 640, 150, 0],
    ];

    public static function answer(string $path, array $b): array
    {
        return ['status_code' => 200, 'data' => match ($path) {
            'shipment/quotations' => array_map(self::quote(...), $b['shipment']),
            'shipment/submit_orders' => [['shipments' => array_map(self::book(...), $b['shipment'])]],
            'shipment/details' => [['shipment_number' => $b['shipment_number'], 'shipment_details' => ['shipment_status_code' => 7, 'shipment_status' => 'Schedule In Arrangement', 'awb_number' => self::awb($b['shipment_number']), 'awb_url' => 'demo', 'tracking_url' => null]]],
            'shipment/tracking_status' => ['results' => array_map(self::track(...), $b['awb_numbers'])],
            'shipment/cancel' => [['status' => 'success', 'message' => 'Shipment Cancelled', 'shipment_number' => $b['cancel_list'][0]['shipment_number']]],
            'wallet' => ['wallet' => [['balance' => 1250, 'currency' => 'MYR']]],
        }];
    }

    private static function price(string $id, array $to, float $kg): int
    {
        [, $base, $more] = self::SERVICES[$id];
        $far = in_array($to['subdivision_code'] ?? '', ['MY-12', 'MY-13', 'MY-15'], true);

        return (int) (($base + max(0, ceil($kg) - 1) * $more) * ($far ? 2.1 : 1));
    }

    private static function quote(array $p): array
    {
        $q = [];
        foreach (self::SERVICES as $id => [$n, , , $cod]) {
            $rm = self::price($id, $p['receiver'], $p['weight']) / 100;
            $q[] = ['courier' => ['service_id' => $id, 'service_name' => "$n (Pick Up)", 'courier_name' => $n, 'is_pickup' => true, 'is_dropoff' => false, 'is_deliver_to_point' => false],
                'pricing' => ['currency' => 'MYR', 'total_amount' => $rm],
                'features' => [['cod' => ['available' => $cod > 0, 'min_cod_amount' => 'MYR10.00', 'max_cod_amount' => "MYR$cod.00", 'min_cod_charges' => 'MYR2.00', 'cod_charging_rate' => '2.00%']]]];
        }

        return ['status' => 'success', 'input' => $p, 'quotations' => $q];
    }

    private static function book(array $p): array
    {
        $no = 'ES-DEMO-'.strtoupper(substr(md5($p['reference'].microtime().mt_rand()), 0, 8));
        $rm = self::price($p['service_id'], $p['receiver'], $p['weight']) / 100;
        $cod = $p['feature']['cod']['cod_amount'] ?? 0;
        // Sebahagian nombor tracking lambat sikit, macam keadaan sebenar.
        $slow = crc32($no) % 6 === 0;

        return ['status' => 'success', 'reference' => $p['reference'], 'shipment_number' => $no, 'awb_number' => $slow ? null : self::awb($no), 'awb_url' => $slow ? '' : 'demo', 'tracking_url' => null,
            'pricing_breakdown' => ['total_paid_amount' => number_format($rm + ($cod ? max(2, $cod * .02) : 0), 2, '.', '')]];
    }

    private static function awb(string $no): string
    {
        return 'DEMO'.sprintf('%010d', crc32($no));
    }

    /** Setiap kali disemak, parcel bergerak satu langkah. */
    private static function track(string $awb): array
    {
        $now = Shipment::where('awb', $awb)->value('track_code');
        [$code, $text] = [null => [3, 'Parcel has been collected'], 3 => [4, 'Departed from sorting hub'], 4 => [5, 'Delivered to recipient']][$now] ?? [5, 'Delivered to recipient'];

        return ['status' => 'success', 'awb_number' => $awb, 'latest_shipment_status_code' => $code, 'latest_tracking_status' => $text, 'latest_event_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d H:i:s')];
    }

    public static function label(Shipment $s): string
    {
        $t = fn (?string $x) => mb_convert_encoding((string) $x, 'ISO-8859-1', 'UTF-8');
        $o = $s->order;
        $p = new FPDF('P', 'mm', [105, 148]);
        $p->SetMargins(7, 7, 7);
        $p->SetAutoPageBreak(false);
        $p->AddPage();
        $line = function (string $x, float $size, string $w = '', float $h = 6) use ($p, $t) {
            $p->SetFont('Helvetica', $w, $size);
            $p->MultiCell(0, $h, $t($x));
        };
        $line($s->courierInfo()['name'], 18, 'B', 9);
        $line((string) $s->awb, 15, 'B', 8);
        $line('CONTOH SAHAJA. Label ni tak sah untuk courier.', 9);
        $p->Ln(3);
        $line($o->name, 14, 'B', 7);
        $line(nomborTelefon($o->phone)."\n$o->address\n$o->postcode $o->city, $o->state", 11);
        $p->Ln(3);
        $s->cod && $line('COD '.rm($s->cod), 16, 'B', 9);
        $line("Order #$o->number, ".number_format($s->grams / 1000, 2).' kg', 11);

        return $p->Output('S');
    }
}
