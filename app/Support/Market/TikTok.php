<?php

namespace App\Support\Market;

use App\Models\Chat;
use App\Models\Order;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Klien TikTok Shop Open Platform. Dokumentasi: https://partner.tiktokshop.com/docv2
 *
 * Setiap permintaan ditulis sebagai laluan berpetak, contohnya packages/{id}/ship, dengan q untuk query dan b untuk isi JSON.
 * Jawapan berjaya bila code ialah 0, walaupun sebahagian barang di dalamnya mungkin gagal.
 */
class TikTok extends Client
{
    public const MARKET = 'tiktok';

    public const CHAT = true;

    public const FEE_GAP = 3300;

    private const API = 'https://open-api.tiktokglobalshop.com';

    private const AUTH = 'https://auth.tiktok-shops.com/api/v2/token/';

    /** Status kita => status TikTok Shop. */
    private const STATUS = ['UNPAID' => 'UNPAID', 'ON_HOLD' => 'ON_HOLD', 'READY_TO_SHIP' => 'AWAITING_SHIPMENT', 'RETRY_SHIP' => 'PARTIALLY_SHIPPING', 'PROCESSED' => 'AWAITING_COLLECTION',
        'SHIPPED' => 'IN_TRANSIT', 'TO_CONFIRM_RECEIVE' => 'DELIVERED', 'COMPLETED' => 'COMPLETED', 'CANCELLED' => 'CANCELLED'];

    private const TOPICS = ['ORDER_STATUS_CHANGE', 'CANCELLATION_STATUS_CHANGE', 'PACKAGE_UPDATE', 'RECIPIENT_ADDRESS_UPDATE', 'SELLER_DEAUTHORIZATION', 'NEW_MESSAGE'];

    /** Pembeli boleh batal tanpa tanya dalam sejam selepas bayar. */
    private const REGRET = 3600;

    public static function configured(): bool
    {
        return self::demo() || (config('services.tiktok.key') && config('services.tiktok.secret') && config('services.tiktok.service'));
    }

    public static function loginUrl(string $state): string
    {
        return 'https://services.tiktokshop.com/open/authorize?'.http_build_query(['service_id' => config('services.tiktok.service'), 'state' => $state]);
    }

    public static function connect(string $code, array $query, Closure $free): array
    {
        $t = self::token('get', ['auth_code' => $code, 'grant_type' => 'authorized_code']);
        try {
            $r = self::read(self::ask(Http::acceptJson(), 'get', 'authorization/202309/shops', [], $t['access_token'], null, 20));
        } catch (ConnectionException) {
            throw new MarketError(self::silent());
        }
        if (! is_array($r)) {
            throw $r === false ? self::refusedLogin() : new MarketError($r);
        }
        // Orderia kira semuanya dalam ringgit.
        $shops = array_filter($r['data']['shops'] ?? [], fn ($s) => ($s['region'] ?? '') === 'MY' && preg_match('/^\d{1,20}$/', (string) ($s['id'] ?? '')));
        $shops || throw new MarketError(__('This account has no TikTok Shop in Malaysia.'));
        $out = [];
        foreach ($shops as $s) {
            $free((string) $s['id']);
            $out[(string) $s['id']] = $t + ['name' => self::text($s['name'] ?? null, 110) ?? "TikTok Shop {$s['id']}", 'cipher' => (string) ($s['cipher'] ?? '')];
        }

        return $out;
    }

    public function listen(): void
    {
        $to = route('webhooks.tiktok');
        if (! $this->shop->demo && str_starts_with($to, 'https://')) {
            $this->many('put', 'event/202309/webhooks', array_map(fn ($e) => ['b' => ['address' => $to, 'event_type' => $e]], self::TOPICS));
        }
    }

    public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array
    {
        if ($status !== null && ! isset(self::STATUS[$status])) {
            return [[], null];
        }

        return $this->find(["{$field}_ge" => $from, "{$field}_lt" => $to] + ($status ? ['order_status' => self::STATUS[$status]] : []), ['sort_field' => $field], $cursor);
    }

    public function asking(): ?array
    {
        return $this->find(['is_buyer_request_cancel' => true])[0];
    }

    private function find(array $by, array $q = [], string $cursor = ''): array
    {
        $r = $this->call('post', 'order/202309/orders/search', ['q' => array_filter(['page_size' => 100, 'page_token' => $cursor]) + $q, 'b' => $by])['data'] ?? [];

        return [array_map(strval(...), array_column($r['orders'] ?? [], 'id')), ($r['next_page_token'] ?? '') ?: null];
    }

    public function details(array $sn): array
    {
        // Order yang TikTok simpan, pack dan hantar sendiri tak guna stok kedai ni.
        return array_map(self::order(...), array_values(array_filter($this->raw($sn), fn ($d) => ! in_array($d['fulfillment_type'] ?? '', ['FULFILLMENT_BY_TIKTOK', 'FULFILLMENT_BY_DILAYANI_TOKOPEDIA'], true) && ($d['shipping_type'] ?? '') !== 'TIKTOK_DIGITAL')));
    }

    private function raw(array $sn): array
    {
        return $this->call('get', 'order/202507/orders', ['q' => ['ids' => implode(',', $sn)]], 45)['data']['orders'] ?? [];
    }

    /** Satu order dalam bentuk yang MarketDesk faham. */
    public static function order(array $d): array
    {
        $a = $d['recipient_address'] ?? [];
        $area = array_column($a['district_info'] ?? [], 'address_name', 'address_level');
        $status = array_search($d['status'] ?? '', self::STATUS, true) ?: (string) ($d['status'] ?? '');
        $paid = (int) ($d['paid_time'] ?? 0);
        if ($status === 'READY_TO_SHIP' && ($d['is_on_hold_order'] ?? null) === false && $paid > time() - self::REGRET) {
            $status = 'ON_HOLD';
        }
        if (($d['is_buyer_request_cancel'] ?? false) && in_array($status, ['READY_TO_SHIP', 'RETRY_SHIP', 'PROCESSED'], true)) {
            $status = 'IN_CANCEL';
        }
        $lines = $d['line_items'] ?? [];
        $live = array_filter($lines, fn ($i) => ($i['display_status'] ?? '') !== 'CANCELLED');
        $packs = array_unique(array_filter(array_column($live, 'package_id'))) ?: array_filter(array_column($d['packages'] ?? [], 'id'));

        return ['sn' => (string) ($d['id'] ?? ''), 'status' => $status, 'at' => (int) ($d['create_time'] ?? 0), 'paid' => $paid, 'due' => (int) ($d['rts_sla_time'] ?? 0), 'buyer' => $d['user_id'] ?? null,
            'name' => $a['name'] ?? null, 'phone' => $a['phone_number'] ?? null, 'address' => $a['full_address'] ?? null, 'postcode' => $a['postal_code'] ?? null, 'city' => $area['L2'] ?? null, 'state' => $area['L1'] ?? null,
            'carrier' => $d['shipping_provider'] ?? null, 'note' => $d['buyer_message'] ?? null, 'asked' => ($d['cancel_reason'] ?? '') ?: null, 'why' => $d['cancel_reason'] ?? null,
            // Beberapa parcel, atau courier sendiri, hanya boleh diatur di Seller Center.
            'package' => count($packs) === 1 && ($d['shipping_type'] ?? 'TIKTOK') === 'TIKTOK' ? (string) reset($packs) : '',
            // Satu baris bermaksud satu unit. Diskaun TikTok sendiri dibayar balik kepada penjual, jadi hanya diskaun penjual ditolak.
            'items' => array_map(fn ($i) => ['item_id' => $i['product_id'] ?? 0, 'model_id' => $i['sku_id'] ?? 0, 'name' => $i['product_name'] ?? null, 'variant' => $i['sku_name'] ?? null, 'sku' => $i['seller_sku'] ?? null, 'photo' => $i['sku_image'] ?? null,
                'price' => sen($i['original_price'] ?? 0), 'paid' => max(0, sen($i['original_price'] ?? 0) - sen($i['seller_discount'] ?? 0)), 'qty' => ($i['display_status'] ?? '') === 'CANCELLED' ? 0 : 1, 'grams' => 0], $lines)];
    }

    public function ways(Collection $orders): array
    {
        $of = $orders->filter(fn ($o) => $o->ext_package);
        $got = $this->many('get', 'fulfillment/202309/packages/{id}/handover_time_slots', $of->map(fn ($o) => ['id' => $o->ext_package])->all());

        return $orders->map(fn ($o) => self::way($got[$o->id] ?? null))->all();
    }

    private static function way(array|string|null $r): array
    {
        if (is_string($r)) {
            return ['pickup' => null, 'drop' => false, 'fixed' => true, 'why' => $r];
        }
        $d = $r['data'] ?? [];
        $slots = [];
        foreach (($d['can_pickup'] ?? false) ? ($d['pickup_slots'] ?? []) : [] as $t) {
            // "avaliable" memang ejaan TikTok.
            if ($t['avaliable'] ?? $t['available'] ?? false) {
                $slots[Carbon::createFromTimestamp((int) $t['start_time'], config('app.timezone'))->toDateString()] ??= ['handover_method' => 'PICKUP', 'pickup_slot' => ['start_time' => (int) $t['start_time'], 'end_time' => (int) $t['end_time']]];
            }
        }
        ksort($slots);
        $drop = ($d['can_drop_off'] ?? false) ? ['handover_method' => 'DROP_OFF'] : false;

        // Sejak Oktober 2024, cara kutipan di Asia Tenggara ikut tetapan gudang di Seller Center, bukan pilihan di sini.
        return ['pickup' => $slots ? ['slots' => $slots, 'any' => null] : null, 'drop' => $drop, 'fixed' => true, 'why' => $slots || $drop ? null : __('Arrange this one in :m.', ['m' => 'TikTok Shop Seller Center'])];
    }

    public function ship(Collection $orders, array $send): array
    {
        // Beberapa order pembeli yang sama boleh digabung dalam satu parcel, dan parcel hanya boleh dihantar sekali.
        $of = $orders->keyBy('ext_package')->map(fn ($o) => ['id' => $o->ext_package, 'b' => $send[$o->id]])->all();
        $got = $this->many('post', 'fulfillment/202309/packages/{id}/ship', $of);

        return $orders->map(fn ($o) => is_string($r = $got[$o->ext_package]) ? $r : null)->all();
    }

    public function tracking(Collection $orders): array
    {
        $out = [];
        foreach ($orders->chunk(50) as $part) {
            $got = array_column($this->raw($part->pluck('ext')->all()), null, 'id');
            foreach ($part as $o) {
                $d = $got[$o->ext] ?? [];
                $out[$o->id] = (string) (($d['tracking_number'] ?? '') ?: (collect($d['line_items'] ?? [])->pluck('tracking_number')->filter()->first() ?? ''));
            }
        }

        return array_filter($out);
    }

    public function labels(Collection $orders): array
    {
        $url = [];
        $wait = $orders->pluck('ext_package')->filter()->unique()->mapWithKeys(fn ($id) => [$id => ['id' => $id, 'q' => ['document_type' => 'SHIPPING_LABEL', 'document_size' => 'A6']]])->all();
        for ($i = 0; $i < 4 && $wait; $i++) {
            $i && usleep(900_000);
            foreach ($this->many('get', 'fulfillment/202309/packages/{id}/shipping_documents', $wait, 45) as $id => $r) {
                if (is_array($r)) {
                    $url[$id] = $r['data']['doc_url'] ?? '';
                }
                // Label yang masih disediakan ditanya semula, sebab lain tak akan berubah.
                if (is_array($r) || ! preg_match('/generat|timeout|time out/i', $r)) {
                    unset($wait[$id]);
                }
            }
        }
        $url = array_filter($url, self::safe(...));
        $files = $this->shop->demo ? array_map(TikTokDemo::label(...), $url) : self::download($url);

        return [array_values($files), $orders->reject(fn ($o) => isset($files[$o->ext_package]))->pluck('ext')->values()->all()];
    }

    public static function reasons(Order $o): array
    {
        return $o->ext_status === 'UNPAID'
            ? ['seller_cancel_unpaid_reason_out_of_stock' => __('Out of stock'), 'seller_cancel_unpaid_reason_wrong_price' => __('Wrong price'), 'seller_cancel_unpaid_reason_buyer_hasnt_paid_within_time_allowed' => __('The buyer did not pay in time')]
            : ['seller_cancel_reason_out_of_stock' => __('Out of stock'), 'seller_cancel_reason_wrong_price' => __('Wrong price'), 'seller_cancel_paid_reason_address_not_deliver' => __('Cannot deliver to this area')];
    }

    public function cancel(Order $o, string $why, Collection $listings): void
    {
        $r = $this->call('post', 'return_refund/202602/cancellations', ['b' => ['order_id' => $o->ext, 'cancel_reason' => $why]], 30)['data'] ?? [];
        if (! in_array($r['cancel_status'] ?? '', ['CANCELLATION_REQUEST_SUCCESS', 'CANCELLATION_REQUEST_COMPLETE'], true)) {
            throw new MarketError(__(':m has not confirmed the cancellation yet. The order changes here once it does.', ['m' => self::title()]));
        }
    }

    public function answerCancel(Order $o, bool $yes): void
    {
        $r = $this->call('post', 'return_refund/202602/cancellations/search', ['q' => ['page_size' => 20], 'b' => ['order_ids' => [$o->ext], 'cancel_types' => ['BUYER_CANCEL'], 'cancel_status' => ['CANCELLATION_REQUEST_PENDING']]])['data']['cancellations'] ?? [];
        $id = $r[0]['cancel_id'] ?? throw new MarketError(__('The buyer\'s request is no longer waiting for an answer. Update this order.'));
        if ($yes) {
            $this->call('post', 'return_refund/202309/cancellations/{id}/approve', ['id' => $id]);

            return;
        }
        // Sebab yang dibenarkan boleh berubah, jadi tanya dulu.
        $can = array_column($this->call('get', 'return_refund/202309/reject_reasons', ['q' => ['return_or_cancel_id' => $id]])['data']['reasons'] ?? [], 'name');
        $why = in_array('seller_reject_apply_product_has_been_packed', $can, true) ? 'seller_reject_apply_product_has_been_packed' : ($can[0] ?? throw new MarketError(__(':m does not allow this request to be refused.', ['m' => self::title()])));
        $this->call('post', 'return_refund/202309/cancellations/{id}/reject', ['id' => $id, 'b' => ['reject_reason' => $why]]);
    }

    public function payouts(array $sn): array
    {
        $got = $this->many('get', 'finance/202501/orders/{id}/statement_transactions', array_map(fn ($id) => ['id' => $id], array_combine($sn, $sn)), 30);

        // Sebelum duit dilepaskan, jawapan kosong atau tiada baris barang.
        return array_map(fn ($r) => sen($r['data']['settlement_amount']), array_filter($got, fn ($r) => is_array($r) && ! empty($r['data']['sku_transactions']) && isset($r['data']['settlement_amount'])));
    }

    /** Penanda halaman: status, kemudian token. */
    public function items(string $cursor): array
    {
        [$status, $at] = explode('|', $cursor ?: 'ACTIVATE|', 2);
        $r = $this->call('post', 'product/202502/products/search', ['q' => array_filter(['page_size' => 100, 'page_token' => $at]), 'b' => ['status' => $status]], 45)['data'] ?? [];

        return [array_column($r['products'] ?? [], 'id'), ($r['next_page_token'] ?? '') ? "$status|{$r['next_page_token']}" : ($status === 'ACTIVATE' ? 'SELLER_DEACTIVATED|' : null)];
    }

    public function products(array $ids): array
    {
        $out = [];
        foreach ($this->many('get', 'product/202309/products/{id}', array_map(fn ($id) => ['id' => $id], $ids), 30) as $r) {
            $p = is_string($r) ? throw new MarketError($r) : ($r['data'] ?? []);
            $kg = (float) ($p['package_weight']['value'] ?? 0) * (['KILOGRAM' => 1000, 'GRAM' => 1, 'POUND' => 453.6][$p['package_weight']['unit'] ?? ''] ?? 0);
            foreach ($p['skus'] ?? [] as $s) {
                $opt = collect($s['sales_attributes'] ?? []);
                $bins = collect($s['inventory'] ?? []);
                $out[] = ['item_id' => $p['id'], 'model_id' => $s['id'], 'name' => $p['title'] ?? null, 'variant' => $opt->pluck('value_name')->filter()->implode(', '), 'sku' => $s['seller_sku'] ?? null,
                    'photo' => $opt->pluck('sku_img.thumb_urls.0')->filter()->first() ?? $p['main_images'][0]['thumb_urls'][0] ?? null,
                    'price' => sen(($s['price']['sale_price'] ?? 0) ?: ($s['price']['tax_exclusive_price'] ?? 0)), 'stock' => max(0, (int) $bins->sum('quantity')), 'grams' => (int) round($kg),
                    // Kosong bermaksud lebih dari satu gudang.
                    'warehouse' => $bins->count() > 1 ? '' : ($bins[0]['warehouse_id'] ?? null)];
            }
        }

        return $out;
    }

    public function stock(array $sets): array
    {
        $many = __('This listing is kept in several warehouses. Set its stock at :m.', ['m' => self::title()]);
        $of = array_filter(array_map(fn ($g) => $g->reject(fn ($l) => $l->warehouse === ''), $sets), fn ($g) => $g->isNotEmpty());
        $got = $this->many('post', 'product/202309/products/{id}/inventory/update', array_map(fn ($g) => ['id' => $g->first()->item_id, 'b' => ['skus' => $g->map(fn ($l) => ['id' => (string) $l->model_id, 'inventory' => [array_filter(['warehouse_id' => $l->warehouse]) + ['quantity' => min(999999, $l->target())]]])->values()->all()]], $of));

        return array_map(function ($g, $k) use ($got, $many) {
            $r = $got[$k] ?? [];
            if (is_string($r)) {
                return $r;
            }
            // code 0 di atas tak bermaksud setiap SKU berjaya.
            $bad = collect($r['data']['errors'] ?? [])->mapWithKeys(fn ($e) => [$e['detail']['sku_id'] ?? 0 => ($e['detail']['extra_errors'][0]['message'] ?? '') ?: ($e['message'] ?? '-')])->all();

            return $bad + $g->filter(fn ($l) => $l->warehouse === '')->mapWithKeys(fn ($l) => [$l->model_id => $many])->all();
        }, $sets, array_keys($sets));
    }

    /** Tandatangan berita yang TikTok Shop hantar kepada kita. */
    public static function genuine(string $body, string $sign): bool
    {
        $key = (string) config('services.tiktok.secret');

        return $key !== '' && hash_equals(hash_hmac('sha256', config('services.tiktok.key').$body, $key), strtolower($sign));
    }

    public function chats(string $cursor = ''): array
    {
        $r = $this->call('get', 'customer_service/202309/conversations', ['q' => array_filter(['page_size' => 20, 'page_token' => $cursor])])['data'] ?? [];

        return [array_map(function ($c) {
            $who = collect($c['participants'] ?? [])->firstWhere('role', 'BUYER') ?? [];
            $m = $c['latest_message'] ?? [];

            return ['ext' => (string) ($c['id'] ?? ''), 'buyer' => isset($who['user_id']) ? (string) $who['user_id'] : null, 'name' => $who['nickname'] ?? null, 'photo' => $who['avatar'] ?? null,
                'at' => self::secs($m['create_time'] ?? $c['create_time'] ?? 0), 'unread' => (int) ($c['unread_count'] ?? 0), 'last' => (string) ($m['id'] ?? ''), 'open' => (bool) ($c['can_send_message'] ?? true)];
        }, $r['conversations'] ?? []), ($r['next_page_token'] ?? '') ?: null];
    }

    public function chatMessages(Chat $c, string $cursor = ''): array
    {
        $r = $this->call('get', 'customer_service/202309/conversations/{id}/messages', ['id' => $c->ext, 'q' => array_filter(['page_size' => 10, 'page_token' => $cursor, 'locale' => 'ms-MY'])])['data'] ?? [];

        return [array_map(self::message(...), array_values(array_filter($r['messages'] ?? [], fn ($m) => $m['is_visible'] ?? true))), ($r['next_page_token'] ?? '') ?: null];
    }

    private static function message(array $m): array
    {
        $in = json_decode((string) ($m['content'] ?? ''), true);
        $in = is_array($in) ? $in : [];
        $type = (string) ($m['type'] ?? '');
        $kind = ['TEXT' => 'text', 'IMAGE' => 'image', 'VIDEO' => 'video', 'EMOTICONS' => 'sticker', 'ORDER_CARD' => 'order', 'LOGISTICS_CARD' => 'order', 'RETURN_REFUND_CARD' => 'order', 'BUYER_ENTER_FROM_ORDER' => 'order',
            'PRODUCT_CARD' => 'product', 'BUYER_ENTER_FROM_PRODUCT' => 'product', 'ALLOCATED_SERVICE' => 'text', 'NOTIFICATION' => 'text', 'BUYER_ENTER_FROM_TRANSFER' => 'text'][$type] ?? 'other';

        return self::note(['ext' => (string) ($m['id'] ?? ''), 'from' => match (true) {
            // Pembeli hanya membuka chat dari halaman order atau produk, belum tulis apa-apa.
            str_starts_with($type, 'BUYER_ENTER'), in_array($type, ['ALLOCATED_SERVICE', 'NOTIFICATION'], true) => 'system',
            default => ['BUYER' => 'buyer', 'CUSTOMER_SERVICE' => 'shop', 'SHOP' => 'auto', 'ROBOT' => 'auto'][$m['sender']['role'] ?? ''] ?? 'system',
        }, 'kind' => $kind, 'text' => self::any($in, 'content'), 'url' => self::any($in, 'url'), 'ref' => $kind === 'order' ? self::any($in, 'order_id') : self::any($in, 'product_id'), 'at' => self::secs($m['create_time'] ?? 0)]);
    }

    public function say(Chat $c, string $kind, string $what): array
    {
        $in = $kind === 'order' ? ['order_id' => $what] : ['content' => $what];
        if ($kind === 'image') {
            $d = $this->call('post', 'customer_service/202309/images/upload', ['_file' => $what], 45)['data'] ?? [];
            $in = ['url' => (string) ($d['url'] ?? ''), 'width' => (int) ($d['width'] ?? 0), 'height' => (int) ($d['height'] ?? 0)];
            $in['url'] === '' && throw new MarketError(self::silent());
        }
        $r = $this->call('post', 'customer_service/202606/conversations/{id}/messages', ['id' => $c->ext, 'b' => ['type' => ['text' => 'TEXT', 'image' => 'IMAGE', 'order' => 'ORDER_CARD'][$kind], 'content' => json_encode($in, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'sender_role' => 'CUSTOMER_SERVICE']])['data'] ?? [];

        return ['ext' => (string) ($r['message_id'] ?? ''), 'chat' => null, 'url' => $in['url'] ?? null];
    }

    public function readChat(Chat $c): void
    {
        $this->call('post', 'customer_service/202309/conversations/{id}/messages/read', ['id' => $c->ext]);
    }

    public function openChat(Order $o): array
    {
        $who = $o->ext_buyer ?? throw new MarketError(__('Update this order first, then try again.'));

        return ['ext' => (string) ($this->call('post', 'customer_service/202309/conversations', ['b' => ['buyer_user_id' => $who]])['data']['conversation_id'] ?? throw new MarketError(self::silent())), 'buyer' => $who];
    }

    protected function pretend(string $path, array $data): array
    {
        return ['code' => 0, 'data' => TikTokDemo::answer($path, $data, $this->shop)];
    }

    protected function send(string $method, string $path, array $part, int $wait): array
    {
        $token = $this->fresh();
        $got = Http::pool(fn (Pool $p) => array_map(fn ($k, $d) => self::ask($p->as("k$k")->acceptJson(), $method, $path, $d, $token, $this->shop->cipher, $wait), array_keys($part), $part));

        return array_combine(array_keys($part), array_map(fn ($k) => self::read($got["k$k"] ?? null), array_keys($part)));
    }

    private static function ask(mixed $http, string $method, string $path, array $d, string $token, ?string $cipher, int $wait): mixed
    {
        $path = '/'.str_replace('{id}', rawurlencode((string) ($d['id'] ?? '')), $path);
        $q = array_filter(['app_key' => config('services.tiktok.key'), 'timestamp' => time(), 'shop_cipher' => $cipher]) + ($d['q'] ?? []);
        $file = $d['_file'] ?? null;
        $body = $method === 'get' || $file !== null ? '' : json_encode(($d['b'] ?? []) ?: (object) [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $url = self::API.$path.'?'.http_build_query($q + ['sign' => self::sign($path, $q, $body)]);
        if ($file !== null) {
            // Isi fail tak ditandatangani.
            return $http->withHeaders(['x-tts-access-token' => $token])->withoutRedirecting()->connectTimeout(8)->timeout($wait)->attach('data', $file, 'gambar.jpg')->post($url);
        }
        $http = $http->withHeaders(['x-tts-access-token' => $token, 'Content-Type' => 'application/json'])->withoutRedirecting()->connectTimeout(8)->timeout($wait);

        return $body === '' ? $http->get($url) : $http->withBody($body, 'application/json')->{$method}($url);
    }

    public static function sign(string $path, array $q, string $body): string
    {
        $key = (string) config('services.tiktok.secret');
        ksort($q, SORT_STRING);

        return hash_hmac('sha256', $key.$path.implode('', array_map(fn ($k, $v) => $k.$v, array_keys($q), $q)).$body.$key, $key);
    }

    private static function read(mixed $r): array|string|false
    {
        $j = $r instanceof Response ? $r->json() : null;
        $code = is_array($j) ? (int) ($j['code'] ?? -1) : -1;
        $say = is_array($j) ? (string) ($j['message'] ?? '') : '';

        return match (true) {
            $code === 105002, $code === 36009004 && (bool) preg_match('/access.token/i', $say) => false,
            $code === 36009002, $r instanceof Response && $r->status() === 429 => self::busy(),
            ! is_array($j), $r->status() >= 500, in_array($code, [36009003, 36009007], true) => self::silent(),
            $code === 0 => $j,
            default => self::said($say ?: (string) $code),
        };
    }

    protected function renew(Closure $refused): array
    {
        return self::token('refresh', ['refresh_token' => $this->shop->refresh_token, 'grant_type' => 'refresh_token'], $refused);
    }

    private static function token(string $what, array $q, ?Closure $refused = null): array
    {
        try {
            $r = Http::acceptJson()->withoutRedirecting()->connectTimeout(8)->timeout(20)->get(self::AUTH.$what, ['app_key' => config('services.tiktok.key'), 'app_secret' => config('services.tiktok.secret')] + $q);
        } catch (ConnectionException) {
            throw new MarketError(self::silent());
        }
        if ($r->status() >= 500 || $r->status() === 429 || ! is_array($r->json())) {
            throw new MarketError(self::silent());
        }
        $d = $r->json('data') ?? [];
        if ($r->json('code') !== 0 || ! is_string($d['access_token'] ?? null) || ! is_string($d['refresh_token'] ?? null)) {
            // Hanya token yang ditolak bermaksud kena log masuk semula. Kunci server yang salah bukan salah kedai.
            $refused && preg_match('/refresh.?token|authoriz|expired/i', (string) $r->json('message')) && ! preg_match('/app.?(key|secret)/i', (string) $r->json('message')) && $refused();
            throw self::refusedLogin();
        }

        return ['access_token' => $d['access_token'], 'refresh_token' => $d['refresh_token'], 'expires_at' => Carbon::createFromTimestamp((int) ($d['access_token_expire_in'] ?? 0), config('app.timezone'))];
    }
}
