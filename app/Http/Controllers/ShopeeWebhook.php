<?php

namespace App\Http\Controllers;

use App\Models\MarketShop;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
use App\Support\MarketDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita order terus daripada Shopee. Jawab dulu, kemudian baru ambil butiran order. */
class ShopeeWebhook extends Controller
{
    private const OFF = 2;

    private const ORDER = 3;

    private const TRACKING = 4;

    public function __invoke(Request $r): Response
    {
        abort_unless(Shopee::genuine(route('webhooks.shopee'), $r->getContent(), (string) $r->header('Authorization')), 401);
        $d = is_array($r->json('data')) ? $r->json('data') : [];
        $id = $r->json('shop_id') ?? $d['shop_id'] ?? null;
        $s = is_numeric($id) ? MarketShop::withoutGlobalScope('team')->where('claim', "shopee:$id")->first() : null;
        if (! $s) {
            return response('', 200);
        }
        app(Tenant::class)->id = $s->team_id;
        if ($r->json('code') === self::OFF) {
            $s->update(['broken_at' => now()]);
        }
        $sn = $d['ordersn'] ?? $d['order_sn'] ?? null;
        if (in_array($r->json('code'), [self::ORDER, self::TRACKING], true) && is_string($sn) && preg_match('/^\w{8,40}$/', $sn) && $s->works()) {
            app()->terminating(function () use ($s, $sn) {
                app(Tenant::class)->id = $s->team_id;
                try {
                    MarketDesk::fetch($s, [$sn]);
                } catch (MarketError) {
                    // Pusingan berjadual akan ambil order ni.
                }
            });
        }

        return response('', 200);
    }
}
