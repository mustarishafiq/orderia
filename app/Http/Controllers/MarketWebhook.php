<?php

namespace App\Http\Controllers;

use App\Models\MarketShop;
use App\Support\Market\Lazada;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
use App\Support\Market\TikTok;
use App\Support\MarketDesk;
use App\Support\Sub;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Berita order terus daripada marketplace. Jawab dulu, kemudian baru ambil butiran order. */
class MarketWebhook extends Controller
{
    private const SHOPEE_OFF = 2;

    private const TIKTOK_OFF = 6;

    /** Order dan nombor tracking. */
    private const SHOPEE_ORDER = [3, 4];

    public function shopee(Request $r): Response
    {
        abort_unless(Shopee::genuine(route('webhooks.shopee'), $r->getContent(), (string) $r->header('Authorization')), 401);
        $d = is_array($r->json('data')) ? $r->json('data') : [];
        $code = $r->json('code');

        return $this->news('shopee', $r->json('shop_id') ?? $d['shop_id'] ?? null, $code === self::SHOPEE_OFF, in_array($code, self::SHOPEE_ORDER, true) ? ($d['ordersn'] ?? $d['order_sn'] ?? null) : null);
    }

    public function tiktok(Request $r): Response
    {
        abort_unless(TikTok::genuine($r->getContent(), (string) $r->header('Authorization')), 401);
        $d = is_array($r->json('data')) ? $r->json('data') : [];
        // Berita parcel boleh melibatkan beberapa order yang digabung.
        $sn = $d['order_id'] ?? collect($d['package_list'] ?? [])->pluck('order_id_list')->flatten()->all();

        return $this->news('tiktok', $r->json('shop_id'), $r->json('type') === self::TIKTOK_OFF, $sn);
    }

    public function lazada(Request $r): Response
    {
        abort_unless(Lazada::genuine($r->getContent(), (string) $r->header('Authorization')), 401);

        // Berita order dan parcel sahaja yang ada nombor order.
        return $this->news('lazada', $r->json('seller_id'), false, (string) $r->string('data.trade_order_id'));
    }

    private function news(string $market, mixed $id, bool $off, mixed $sn): Response
    {
        $s = is_numeric($id) ? MarketShop::withoutGlobalScope('team')->where('claim', "$market:$id")->first() : null;
        if (! $s) {
            return response('', 200);
        }
        app(Tenant::class)->id = $s->team_id;
        $off && $s->update(['broken_at' => now()]);
        $sn = array_values(array_filter(is_array($sn) ? $sn : [$sn], fn ($x) => is_string($x) && preg_match('/^\w{8,40}$/', $x)));
        if ($sn && $s->works() && ! Sub::shut($s->team_id)) {
            app()->terminating(function () use ($s, $sn) {
                app(Tenant::class)->id = $s->team_id;
                try {
                    MarketDesk::fetch($s, array_slice($sn, 0, 50));
                } catch (MarketError) {
                    // Pusingan berjadual akan ambil order ni.
                }
            });
        }

        return response('', 200);
    }
}
