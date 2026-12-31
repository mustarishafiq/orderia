<?php

namespace App\Http\Controllers;

use App\Models\MarketShop;
use App\Support\ChatDesk;
use App\Support\Market\Lazada;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
use App\Support\Market\Shopify;
use App\Support\Market\TikTok;
use App\Support\MarketDesk;
use App\Support\StoreDesk;
use App\Support\Sub;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Berita order terus daripada marketplace. Jawab dulu, kemudian baru ambil butiran order. */
class MarketWebhook extends Controller
{
    private const SHOPEE_OFF = 2;

    private const SHOPEE_CHAT = 10;

    private const TIKTOK_OFF = 6;

    /** Perbualan baru dan mesej baru. */
    private const TIKTOK_CHAT = [13, 14];

    /** Order dan nombor tracking. */
    private const SHOPEE_ORDER = [3, 4];

    public function shopee(Request $r): Response
    {
        abort_unless(Shopee::genuine(route('webhooks.shopee'), $r->getContent(), (string) $r->header('Authorization')), 401);
        $d = is_array($r->json('data')) ? $r->json('data') : [];
        $code = $r->json('code');

        return $this->news('shopee', $r->json('shop_id') ?? $d['shop_id'] ?? null, $code === self::SHOPEE_OFF, in_array($code, self::SHOPEE_ORDER, true) ? ($d['ordersn'] ?? $d['order_sn'] ?? null) : null, $code === self::SHOPEE_CHAT);
    }

    public function tiktok(Request $r): Response
    {
        abort_unless(TikTok::genuine($r->getContent(), (string) $r->header('Authorization')), 401);
        $d = is_array($r->json('data')) ? $r->json('data') : [];
        // Berita parcel boleh melibatkan beberapa order yang digabung.
        $sn = $d['order_id'] ?? collect($d['package_list'] ?? [])->pluck('order_id_list')->flatten()->all();

        return $this->news('tiktok', $r->json('shop_id'), $r->json('type') === self::TIKTOK_OFF, $sn, in_array($r->json('type'), self::TIKTOK_CHAT, true));
    }

    public function lazada(Request $r): Response
    {
        abort_unless(Lazada::genuine($r->getContent(), (string) $r->header('Authorization')), 401);

        // Berita order dan parcel sahaja yang ada nombor order.
        return $this->news('lazada', $r->json('seller_id'), false, (string) $r->string('data.trade_order_id'));
    }

    public function shopify(Request $r): Response
    {
        abort_unless(Shopify::genuine($r->getContent(), (string) $r->header('X-Shopify-Hmac-Sha256')), 401);
        $all = MarketShop::withoutGlobalScope('team')->where('market', 'shopify')->where('domain', Str::lower((string) $r->header('X-Shopify-Shop-Domain')));
        $topic = Str::lower((string) $r->header('X-Shopify-Topic'));
        $ids = fn (string $k) => array_map(strval(...), array_filter((array) $r->json($k), is_numeric(...)));
        if (in_array($topic, ['customers/redact', 'shop/redact', 'customers/data_request'], true)) {
            // Kedai mungkin dah diputuskan, tapi ordernya masih ada di sini.
            foreach ($all->get() as $s) {
                app(Tenant::class)->id = $s->team_id;
                match ($topic) {
                    'customers/redact' => StoreDesk::forget($s, $ids('orders_to_redact')),
                    'shop/redact' => StoreDesk::forget($s, null),
                    default => StoreDesk::asked($s, $ids('orders_requested')),
                };
            }

            return response('', 200);
        }

        return $this->news('shopify', $all->whereNotNull('claim')->value('ext'), $topic === 'app/uninstalled', str_starts_with($topic, 'orders/') ? (string) $r->input('id') : null);
    }

    private function news(string $market, mixed $id, bool $off, mixed $sn, bool $chat = false): Response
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

        // Beberapa mesej serentak cukup dibaca sekali. Yang terlepas diambil oleh pusingan berjadual.
        if ($chat && $s->works() && ! Sub::shut($s->team_id) && Cache::add("chat-news-$s->id", 1, 8)) {
            app()->terminating(function () use ($s) {
                app(Tenant::class)->id = $s->team_id;
                try {
                    ChatDesk::pull($s);
                } catch (MarketError) {
                    // Sebabnya dah disimpan pada kedai.
                }
            });
        }

        return response('', 200);
    }
}
