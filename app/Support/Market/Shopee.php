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
use Illuminate\Support\Str;

/**
 * Klien Shopee Open Platform v2. Dokumentasi: https://open.shopee.com/documents
 *
 * HTTP 200 tak bermaksud berjaya: medan error dalam jawapan yang menentukan.
 */
class Shopee extends Client
{
    public const MARKET = 'shopee';

    public const CHAT = true;

    private const LIVE = ['https://partner.shopeemobile.com', 'https://open.shopee.com/auth'];

    private const SANDBOX = ['https://openplatform.sandbox.test-stable.shopee.sg', 'https://open.sandbox.test-stable.shopee.com/auth'];

    private const DETAIL = 'buyer_user_id,buyer_username,recipient_address,item_list,pay_time,buyer_cancel_reason,cancel_by,cancel_reason,package_list,shipping_carrier,payment_method,total_amount';

    public static function configured(): bool
    {
        return self::demo() || (config('services.shopee.id') && config('services.shopee.key'));
    }

    public static function loginUrl(string $state): string
    {
        return self::host(1).'?'.http_build_query(['partner_id' => config('services.shopee.id'), 'auth_type' => 'seller', 'redirect_uri' => route('market.callback'), 'response_type' => 'code', 'state' => $state]);
    }

    public static function connect(string $code, array $query, Closure $free): array
    {
        $id = $query['shop_id'] ?? null;
        if (! is_string($id) || ! preg_match('/^\d{1,20}$/', $id)) {
            throw new MarketError(__('Connect with the seller account of one shop, not a main account.'));
        }
        $free($id);
        $t = self::token('auth/token/get', ['code' => $code, 'shop_id' => (int) $id]);
        try {
            $path = '/api/v2/shop/get_shop_info';
            $time = time();
            $r = Http::acceptJson()->withoutRedirecting()->connectTimeout(8)->timeout(20)->get(self::host(0).$path, ['partner_id' => config('services.shopee.id'), 'timestamp' => $time, 'access_token' => $t['access_token'], 'shop_id' => $id, 'sign' => self::sign($path, $time, $t['access_token'].$id)]);
            $name = self::text($r->json('shop_name') ?? $r->json('response.shop_name'), 110);
        } catch (ConnectionException) {
            $name = null;
        }

        return [$id => $t + ['name' => $name ?? "Shopee $id"]];
    }

    public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array
    {
        if ($status === 'ON_HOLD') {
            return [[], null];
        }
        $r = $this->call('get', 'order/get_order_list', array_filter(['time_range_field' => $field, 'time_from' => $from, 'time_to' => $to, 'page_size' => 100, 'cursor' => $cursor, 'order_status' => $status]))['response'] ?? [];

        return [array_column($r['order_list'] ?? [], 'order_sn'), ($r['more'] ?? false) ? (string) $r['next_cursor'] : null];
    }

    public function details(array $sn): array
    {
        return array_map(self::order(...), $this->call('get', 'order/get_order_detail', ['order_sn_list' => implode(',', $sn), 'response_optional_fields' => self::DETAIL], 45)['response']['order_list'] ?? []);
    }

    /** Satu order dalam bentuk yang MarketDesk faham. */
    public static function order(array $d): array
    {
        $a = $d['recipient_address'] ?? [];
        $p = $d['package_list'][0] ?? [];

        return ['sn' => (string) ($d['order_sn'] ?? ''), 'status' => (string) ($d['order_status'] ?? ''), 'at' => (int) ($d['create_time'] ?? 0), 'paid' => (int) ($d['pay_time'] ?? 0), 'due' => (int) ($d['ship_by_date'] ?? 0), 'buyer' => $d['buyer_user_id'] ?? null,
            'name' => self::text($a['name'] ?? null, 100) ?? $d['buyer_username'] ?? null, 'phone' => $a['phone'] ?? null, 'address' => $a['full_address'] ?? null, 'postcode' => $a['zipcode'] ?? null, 'city' => $a['city'] ?? null, 'state' => $a['state'] ?? null,
            'carrier' => ($d['shipping_carrier'] ?? '') ?: ($p['shipping_carrier'] ?? null), 'package' => $p['package_number'] ?? null, 'note' => $d['message_to_seller'] ?? null, 'asked' => $d['buyer_cancel_reason'] ?? null, 'why' => $d['cancel_reason'] ?? null,
            'items' => array_map(fn ($i) => ['item_id' => $i['item_id'] ?? 0, 'model_id' => $i['model_id'] ?? 0, 'name' => $i['item_name'] ?? null, 'variant' => $i['model_name'] ?? null, 'sku' => ($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? null),
                'photo' => $i['image_info']['image_url'] ?? null, 'price' => sen($i['model_original_price'] ?? 0), 'paid' => sen(($i['model_discounted_price'] ?? 0) ?: ($i['model_original_price'] ?? 0)),
                'qty' => max(0, (int) ($i['active_qty'] ?? $i['model_quantity_purchased'] ?? 0)), 'grams' => (int) round((float) ($i['weight'] ?? 0) * 1000)], $d['item_list'] ?? [])];
    }

    /** @return array<int,array> kunci id order => order_sn dan package_number */
    private static function refs(Collection $orders): array
    {
        return $orders->mapWithKeys(fn ($o) => [$o->id => array_filter(['order_sn' => $o->ext, 'package_number' => $o->ext_package])])->all();
    }

    public function ways(Collection $orders): array
    {
        return array_map(fn ($r) => self::way(is_array($r) ? ($r['response'] ?? []) : $r), $this->many('get', 'logistics/get_shipping_parameter', self::refs($orders)));
    }

    private static function way(array|string $r): array
    {
        if (is_string($r)) {
            return ['pickup' => null, 'drop' => false, 'fixed' => false, 'why' => $r];
        }
        $need = $r['info_needed'] ?? [];
        $list = $r['pickup']['address_list'] ?? [];
        $a = collect($list)->first(fn ($x) => in_array('pickup_address', $x['address_flag'] ?? [], true)) ?? $list[0] ?? null;
        $pickup = null;
        if (isset($need['pickup']) && $a && ! array_diff($need['pickup'], ['address_id', 'pickup_time_id'])) {
            $at = ['address_id' => (int) $a['address_id']];
            $slots = [];
            foreach ($a['time_slot_list'] ?? [] as $t) {
                $day = Carbon::createFromTimestamp((int) ($t['date'] ?? 0), config('app.timezone'))->toDateString();
                if (! isset($slots[$day]) || in_array('recommended', $t['flags'] ?? [], true)) {
                    $slots[$day] = ['pickup' => $at + ['pickup_time_id' => (string) $t['pickup_time_id']]];
                }
            }
            $pickup = ['slots' => $slots, 'any' => $slots ? null : ['pickup' => $at]];
        }
        // Sesetengah courier minta pilih cawangan atau nombor tracking sendiri. Itu masih perlu dibuat di Seller Centre.
        $drop = isset($need['dropoff']) && ! $need['dropoff'] ? ['dropoff' => []] : false;

        return ['pickup' => $pickup, 'drop' => $drop, 'fixed' => false, 'why' => $pickup || $drop ? null : __('Arrange this one in :m.', ['m' => 'Shopee Seller Centre'])];
    }

    public function ship(Collection $orders, array $send): array
    {
        $of = [];
        foreach (self::refs($orders) as $id => $ref) {
            // Shopee mahu objek kosong, bukan senarai kosong.
            $of[$id] = $ref + (isset($send[$id]['dropoff']) ? ['dropoff' => (object) []] : $send[$id]);
        }

        return array_map(fn ($r) => is_string($r) ? $r : null, $this->many('post', 'logistics/ship_order', $of));
    }

    public function tracking(Collection $orders): array
    {
        return array_filter(array_map(fn ($r) => is_array($r) ? (string) ($r['response']['tracking_number'] ?? '') : '', $this->many('get', 'logistics/get_tracking_number', self::refs($orders))));
    }

    /**
     * Label rasmi. Order yang Shopee tak dapat sediakan dipulangkan sebagai gagal, yang lain tetap dicetak.
     * Shopee hanya terima satu courier dan 50 order bagi setiap fail.
     */
    public function labels(Collection $orders): array
    {
        $files = $miss = [];
        foreach ($orders->groupBy('courier')->flatMap(fn ($g) => $g->chunk(50)) as $part) {
            try {
                [$got, $bad] = $this->print($part);
            } catch (MarketError $e) {
                report($e);
                [$got, $bad] = [[], $part->pluck('ext')->all()];
            }
            array_push($files, ...$got);
            array_push($miss, ...$bad);
        }

        return [$files, $miss];
    }

    private function print(Collection $orders): array
    {
        $of = $orders->keyBy('ext');
        $ref = fn (string $sn) => array_filter(['order_sn' => $sn, 'package_number' => $of[$sn]->ext_package]);
        // Tak semua courier ada label termal, jadi tanya dulu jenis yang ada.
        $types = collect($this->call('post', 'logistics/get_shipping_document_parameter', ['order_list' => $of->keys()->map($ref)->all()], 45)['response']['result_list'] ?? [])
            ->mapWithKeys(fn ($r) => [(string) ($r['order_sn'] ?? '') => in_array('THERMAL_AIR_WAYBILL', $r['selectable_shipping_document_type'] ?? [], true) ? 'THERMAL_AIR_WAYBILL' : ($r['suggest_shipping_document_type'] ?? null)])
            ->filter()->intersectByKeys($of);
        $files = $done = [];
        foreach ($types->keys()->groupBy(fn ($sn) => $types[$sn]) as $type => $sns) {
            $doc = ['shipping_document_type' => $type];
            $this->call('post', 'logistics/create_shipping_document', ['order_list' => $sns->map(fn ($sn) => $ref($sn) + array_filter(['tracking_number' => $of[$sn]->tracking]) + $doc)->all()], 45);
            [$wait, $ready] = [$sns, collect()];
            for ($i = 0; $i < 8 && $wait->isNotEmpty(); $i++) {
                $i && ! $this->shop->demo && usleep(700_000);
                $state = collect($this->call('post', 'logistics/get_shipping_document_result', ['order_list' => $wait->map(fn ($sn) => $ref($sn) + $doc)->values()->all()])['response']['result_list'] ?? [])->pluck('status', 'order_sn');
                $ready = $ready->merge($wait->filter(fn ($sn) => ($state[$sn] ?? '') === 'READY'));
                $wait = $wait->filter(fn ($sn) => ($state[$sn] ?? 'PROCESSING') === 'PROCESSING');
            }
            if ($ready->isEmpty()) {
                continue;
            }
            $ask = fn ($part) => $doc + ['order_list' => $part->map($ref)->values()->all()];
            $got = $this->many('post', 'logistics/download_shipping_document', [$ask($ready)], 60)[0];
            // Courier yang berlainan tak boleh dalam satu fail, jadi ambil satu-satu.
            $got = isset($got['file']) || $ready->count() === 1 ? [$ready->join(',') => $got] : $this->many('post', 'logistics/download_shipping_document', $ready->mapWithKeys(fn ($sn) => [$sn => $ask(collect([$sn]))])->all(), 60);
            foreach ($got as $sn => $r) {
                if (isset($r['file'])) {
                    $files[] = $r['file'];
                    array_push($done, ...explode(',', (string) $sn));
                }
            }
        }

        return [$files, $of->keys()->map(strval(...))->diff($done)->values()->all()];
    }

    public static function reasons(Order $o): array
    {
        return ['OUT_OF_STOCK' => __('Out of stock'), 'CUSTOMER_REQUEST' => __('The buyer asked for it'), 'UNDELIVERABLE_AREA' => __('Cannot deliver to this area')];
    }

    public function cancel(Order $o, string $why, Collection $listings): void
    {
        $this->call('post', 'order/cancel_order', ['order_sn' => $o->ext, 'cancel_reason' => $why] + ($why === 'OUT_OF_STOCK' ? ['item_list' => $listings->map(fn ($l) => ['item_id' => $l->item_id, 'model_id' => $l->model_id])->all()] : []));
    }

    public function answerCancel(Order $o, bool $yes): void
    {
        $this->call('post', 'order/handle_buyer_cancellation', ['order_sn' => $o->ext, 'operation' => $yes ? 'ACCEPT' : 'REJECT']);
    }

    public function payouts(array $sn): array
    {
        $out = [];
        foreach (array_chunk($sn, 20) as $part) {
            $r = $this->call('post', 'payment/get_escrow_detail_batch', ['order_sn_list' => $part], 45)['response'] ?? [];
            $out += collect($r)->pluck('escrow_detail')->filter(fn ($d) => isset($d['order_sn'], $d['order_income']['escrow_amount']))->mapWithKeys(fn ($d) => [$d['order_sn'] => sen($d['order_income']['escrow_amount'])])->all();
        }

        return $out;
    }

    /** Penanda halaman: status, kemudian offset. */
    public function items(string $cursor): array
    {
        [$status, $at] = explode('|', $cursor ?: 'NORMAL|0');
        $r = $this->call('get', 'product/get_item_list', ['offset' => (int) $at, 'page_size' => 100, 'item_status' => $status])['response'] ?? [];

        return [array_column($r['item'] ?? [], 'item_id'), ($r['has_next_page'] ?? false) ? "$status|{$r['next_offset']}" : ($status === 'NORMAL' ? 'UNLIST|0' : null)];
    }

    public function products(array $ids): array
    {
        $info = collect($this->call('get', 'product/get_item_base_info', ['item_id_list' => implode(',', $ids)], 45)['response']['item_list'] ?? [])->reject(fn ($i) => $i['is_fulfillment_by_shopee'] ?? false)->keyBy('item_id');
        $models = $this->many('get', 'product/get_model_list', $info->where('has_model', true)->map(fn ($i) => ['item_id' => $i['item_id']])->all());
        $out = [];
        foreach ($info as $id => $i) {
            if (is_string($got = $models[$id] ?? null)) {
                throw new MarketError($got);
            }
            $got = $got['response'] ?? null;
            foreach ($got === null ? [$i + ['model_id' => 0]] : collect($got['model'] ?? [])->reject(fn ($m) => $m['is_fulfillment_by_shopee'] ?? false) as $m) {
                $opt = collect($m['tier_index'] ?? [])->map(fn ($n, $t) => $got['tier_variation'][$t]['option_list'][$n] ?? []);
                $out[] = ['item_id' => $id, 'model_id' => $m['model_id'], 'name' => $i['item_name'] ?? null, 'variant' => $opt->pluck('option')->implode(', '), 'sku' => ($m['model_sku'] ?? '') ?: ($i['item_sku'] ?? null),
                    'photo' => $opt->pluck('image.image_url')->filter()->first() ?? $i['image']['image_url_list'][0] ?? null, 'price' => sen($m['price_info'][0]['original_price'] ?? 0),
                    'stock' => max(0, (int) ($m['stock_info_v2']['summary_info']['total_available_stock'] ?? 0)), 'grams' => (int) round((float) (($m['weight'] ?? 0) ?: ($i['weight'] ?? 0)) * 1000)];
            }
        }

        return $out;
    }

    public function stock(array $sets): array
    {
        $got = $this->many('post', 'product/update_stock', array_map(fn ($g) => ['item_id' => $g->first()->item_id, 'stock_list' => $g->map(fn ($l) => ['model_id' => $l->model_id, 'seller_stock' => [['stock' => $l->target()]]])->values()->all()], $sets));

        return array_map(fn ($r) => is_string($r) ? $r : array_column($r['response']['failure_list'] ?? [], 'failed_reason', 'model_id'), $got);
    }

    /** Tandatangan berita yang Shopee hantar kepada kita. */
    public static function genuine(string $url, string $body, string $sign): bool
    {
        $key = (string) (config('services.shopee.push_key') ?: config('services.shopee.key'));

        return $key !== '' && hash_equals(hash_hmac('sha256', "$url|$body", $key), strtolower($sign));
    }

    /** Penanda halaman: masa mesej terakhir dalam nanosaat. "older" bermula dari yang terbaru. */
    public function chats(string $cursor = ''): array
    {
        $r = $this->call('get', 'sellerchat/get_conversation_list', ['direction' => 'older', 'type' => 'all', 'page_size' => 50] + ($cursor === '' ? [] : ['next_timestamp_nano' => $cursor]))['response'] ?? [];
        $page = $r['page_result'] ?? [];
        $next = (string) (is_array($page['next_cursor'] ?? null) ? self::any($page['next_cursor'], 'next_message_time_nano') : ($page['next_cursor'] ?? ''));

        return [array_map(fn ($c) => ['ext' => (string) ($c['conversation_id'] ?? ''), 'buyer' => isset($c['to_id']) ? (string) $c['to_id'] : null, 'name' => $c['to_name'] ?? null, 'photo' => $c['to_avatar'] ?? null,
            'at' => self::secs($c['last_message_timestamp'] ?? 0), 'unread' => (int) ($c['unread_count'] ?? 0), 'last' => (string) ($c['latest_message_id'] ?? ''), 'open' => true], $r['conversations'] ?? []),
            ($page['more'] ?? false) && ! in_array($next, ['', '0', $cursor], true) ? $next : null];
    }

    public function chatMessages(Chat $c, string $cursor = ''): array
    {
        $r = $this->call('get', 'sellerchat/get_message', ['conversation_id' => $c->ext, 'page_size' => 25] + ($cursor === '' ? [] : ['offset' => $cursor]))['response'] ?? [];
        $next = (string) ($r['page_result']['next_offset'] ?? '');

        return [array_map(function ($m) use ($c) {
            $in = is_array($m['content'] ?? null) ? $m['content'] : [];
            $type = (string) ($m['message_type'] ?? '');
            $kind = ['text' => 'text', 'image' => 'image', 'image_with_text' => 'image', 'video' => 'video', 'sticker' => 'sticker', 'order' => 'order', 'item' => 'product'][$type] ?? 'other';

            return self::note(['ext' => (string) ($m['message_id'] ?? ''), 'from' => match (true) {
                $type === 'notification' => 'system',
                (string) ($m['from_id'] ?? '') === $c->buyer => 'buyer',
                default => 'shop',
            }, 'kind' => in_array($m['status'] ?? '', ['recalled', 'deleted'], true) ? 'gone' : $kind, 'text' => self::any($in, 'text'), 'url' => self::any($in, 'url', 'image_url', 'video_url', 'thumb_url'),
                'ref' => $kind === 'order' ? self::any($in, 'order_sn') : ($kind === 'product' ? self::any($in, 'item_id') : null), 'at' => self::secs($m['created_timestamp'] ?? 0)]);
        }, $r['messages'] ?? []), in_array($next, ['', '0', $cursor], true) ? null : $next];
    }

    public function say(Chat $c, string $kind, string $what): array
    {
        $url = null;
        if ($kind === 'image') {
            $url = (string) ($this->call('post', 'sellerchat/upload_image', ['_file' => $what], 45)['response']['url'] ?? '');
            $url === '' && throw new MarketError(self::silent());
        }
        $r = $this->call('post', 'sellerchat/send_message', ['to_id' => (int) $c->buyer, 'message_type' => $kind, 'content' => match ($kind) {
            'image' => ['image_url' => $url], 'order' => ['order_sn' => $what], default => ['text' => $what],
        }])['response'] ?? [];

        return ['ext' => (string) ($r['message_id'] ?? ''), 'chat' => isset($r['conversation_id']) ? (string) $r['conversation_id'] : null, 'url' => $url];
    }

    public function readChat(Chat $c): void
    {
        $this->call('post', 'sellerchat/read_conversation', ['conversation_id' => (int) $c->ext, 'last_read_message_id' => (string) $c->last_ext]);
    }

    /** Shopee tiada langkah buka chat. Mesej pertama kepada pembeli yang memulakannya. */
    public function openChat(Order $o): array
    {
        return ['ext' => null, 'buyer' => $o->ext_buyer ?? throw new MarketError(__('Update this order first, then try again.'))];
    }

    protected function pretend(string $path, array $data): array
    {
        return ShopeeDemo::answer($path, $data, $this->shop);
    }

    protected function renew(Closure $refused): array
    {
        return self::token('auth/access_token/get', ['refresh_token' => $this->shop->refresh_token, 'shop_id' => (int) $this->shop->ext], $refused);
    }

    protected function send(string $method, string $path, array $part, int $wait): array
    {
        $token = $this->fresh();
        $path = "/api/v2/$path";
        $url = function (array $q) use ($path, $token) {
            $t = time();

            return self::host(0).$path.'?'.http_build_query(['partner_id' => config('services.shopee.id'), 'timestamp' => $t, 'access_token' => $token, 'shop_id' => $this->shop->ext, 'sign' => self::sign($path, $t, $token.$this->shop->ext)] + $q);
        };
        $got = Http::pool(fn (Pool $p) => array_map(function ($k, $d) use ($p, $method, $url, $wait) {
            $q = $p->as((string) $k)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(8)->timeout($wait);

            if (isset($d['_file'])) {
                return $p->as((string) $k)->acceptJson()->withoutRedirecting()->connectTimeout(8)->timeout($wait)->attach('file', $d['_file'], 'gambar.jpg')->post($url([]));
            }

            return $method === 'get' ? $q->get($url($d)) : $q->post($url([]), $d);
        }, array_keys($part), $part));

        return array_combine(array_keys($part), array_map(fn ($k) => $this->read($got[(string) $k] ?? null), array_keys($part)));
    }

    private function read(mixed $r): array|string|false
    {
        if (! $r instanceof Response) {
            return self::silent();
        }
        if ($r->successful() && str_starts_with($r->body(), '%PDF')) {
            return ['file' => $r->body()];
        }
        $j = $r->json();
        $code = is_array($j) ? (string) ($j['error'] ?? '') : '';
        // error_auth juga dipakai untuk app yang tiada kebenaran, jadi lihat mesejnya sebelum anggap token mati.
        if (preg_match('/^invalid_acc\w*_token$|^shop_no_linked$|^partner_shop_no_link$/', $code) || ($code === 'error_auth' && preg_match('/access_token|shop_?id/i', $j['message'] ?? ''))) {
            return false;
        }
        if (! is_array($j) || ($code === '' && ! $r->successful()) || $r->status() >= 500) {
            return self::silent();
        }
        if ($r->status() === 429 || str_contains($code, 'rate_limit')) {
            return self::busy();
        }

        return $code === '' ? $j : self::said((string) ($j['message'] ?? '') ?: $code);
    }

    private static function token(string $path, array $body, ?Closure $refused = null): array
    {
        $path = "/api/v2/$path";
        $t = time();
        try {
            $r = Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(8)->timeout(20)
                ->post(self::host(0).$path.'?'.http_build_query(['partner_id' => config('services.shopee.id'), 'timestamp' => $t, 'sign' => self::sign($path, $t)]), $body + ['partner_id' => (int) config('services.shopee.id')]);
        } catch (ConnectionException) {
            throw new MarketError(self::silent());
        }
        if ($r->status() >= 500 || $r->status() === 429 || ! is_array($r->json())) {
            throw new MarketError(self::silent());
        }
        if ($r->json('error') || ! is_string($r->json('access_token')) || ! is_string($r->json('refresh_token'))) {
            // Hanya token yang ditolak bermaksud kena log masuk semula. Kunci server yang salah bukan salah kedai.
            $refused && preg_match('/refresh|token|auth_expire/i', $r->json('error').' '.$r->json('message')) && ! str_contains(Str::lower((string) $r->json('message')), 'sign') && $refused();
            throw self::refusedLogin();
        }

        return ['access_token' => $r->json('access_token'), 'refresh_token' => $r->json('refresh_token'), 'expires_at' => now()->addSeconds((int) $r->json('expire_in', 14400))];
    }

    private static function sign(string $path, int $time, string $rest = ''): string
    {
        return hash_hmac('sha256', config('services.shopee.id').$path.$time.$rest, (string) config('services.shopee.key'));
    }

    private static function host(int $i): string
    {
        return (config('services.shopee.sandbox') ? self::SANDBOX : self::LIVE)[$i];
    }
}
