<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use App\Support\ShipDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita parcel terus daripada EasyParcel. Mereka tunggu 3 saat dan hanya terima jawapan 200. */
class EasyParcelWebhook extends Controller
{
    public function __invoke(Request $r): Response
    {
        abort_unless(self::genuine($r), 401);
        $d = $r->json()->all();
        $no = $d['shipment_number'] ?? null;
        $s = is_string($no) ? Shipment::withoutGlobalScope('team')->where('number', $no)->where('status', 'booked')->first() : null;
        if (! $s) {
            return response('', 200);
        }
        app(Tenant::class)->id = $s->team_id;
        $text = fn ($k) => is_string($d[$k] ?? null) ? $d[$k] : null;
        match ($d['topic'] ?? '') {
            'shipment.awb.update' => ShipDesk::awb($s, $text('awb_number'), $text('awb_url_a6') ?? $text('awb_url'), $text('tracking_url')),
            'shipment.tracking.update' => is_numeric($d['latest_shipment_status_code'] ?? null) && ShipDesk::moved($s, (int) $d['latest_shipment_status_code'], $text('latest_tracking_status'), ShipDesk::time($text('event_date'))),
            'shipment.status.update' => is_numeric($d['shipment_status_code'] ?? null) && ShipDesk::moved($s, (int) $d['shipment_status_code'], $text('shipment_status'), ShipDesk::time($text('event_date'))),
            default => null,
        };

        return response('', 200);
    }

    private static function genuine(Request $r): bool
    {
        $key = (string) config('services.easyparcel.secret');
        if ($key === '' || ! preg_match('/^t=(\d{9,11}),v1=([0-9a-f]{64})$/', (string) $r->header('Easyparcel-Signature'), $m)) {
            return false;
        }

        return abs(time() - (int) $m[1]) <= 300 && hash_equals(hash_hmac('sha256', $m[1].'.'.$r->getContent(), $key), $m[2]);
    }
}
