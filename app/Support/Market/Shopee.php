<?php

namespace App\Support\Market;

use App\Models\MarketShop;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien Shopee Open Platform v2. Dokumentasi: https://open.shopee.com/documents
 *
 * HTTP 200 tak bermaksud berjaya: medan error dalam jawapan yang menentukan.
 */
class Shopee
{
    private const LIVE = ['https://partner.shopeemobile.com', 'https://open.shopee.com/auth'];

    private const SANDBOX = ['https://openplatform.sandbox.test-stable.shopee.sg', 'https://open.sandbox.test-stable.shopee.com/auth'];

    private const DETAIL = 'buyer_username,recipient_address,item_list,pay_time,buyer_cancel_reason,cancel_by,cancel_reason,package_list,shipping_carrier,payment_method,total_amount';

    private const POOL = 10;

    public function __construct(private MarketShop $shop)
    {
        if (! $shop->works()) {
            throw new MarketError(self::expired());
        }
    }

    /** Mod cuba: kedai contoh dengan order rekaan. Tak pernah hidup di server sebenar. */
    public static function demo(): bool
    {
        return config('services.shopee.demo') && ! app()->isProduction();
    }

    public static function configured(): bool
    {
        return self::demo() || (config('services.shopee.id') && config('services.shopee.key'));
    }

    public static function loginUrl(string $state): string
    {
        return self::host(1).'?'.http_build_query(['partner_id' => config('services.shopee.id'), 'auth_type' => 'seller', 'redirect_uri' => route('market.callback'), 'response_type' => 'code', 'state' => $state]);
    }

    /** @return array{access_token:string,refresh_token:string,expires_at:Carbon} */
    public static function exchange(string $code, int $shop): array
    {
        return self::token('auth/token/get', ['code' => $code, 'shop_id' => $shop]);
    }

    public function name(): string
    {
        $r = $this->call('get', 'shop/get_shop_info');

        return (string) ($r['shop_name'] ?? $r['response']['shop_name'] ?? '');
    }

    /** @return array{0:array<int,string>,1:?string} nombor order dan penanda halaman seterusnya */
    public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array
    {
        $r = $this->call('get', 'order/get_order_list', array_filter(['time_range_field' => $field, 'time_from' => $from, 'time_to' => $to, 'page_size' => 100, 'cursor' => $cursor, 'order_status' => $status]))['response'] ?? [];

        return [array_column($r['order_list'] ?? [], 'order_sn'), ($r['more'] ?? false) ? (string) $r['next_cursor'] : null];
    }

    /** @param array<int,string> $sn paling banyak 50 */
    public function details(array $sn): array
    {
        return $this->call('get', 'order/get_order_detail', ['order_sn_list' => implode(',', $sn), 'response_optional_fields' => self::DETAIL], 45)['response']['order_list'] ?? [];
    }

    /**
     * @param  array<int|string,array>  $of  kunci => order_sn dan package_number
     * @return array<int|string,array|string> jawapan, atau sebab gagal
     */
    public function shipOptions(array $of): array
    {
        return $this->many('get', 'logistics/get_shipping_parameter', $of);
    }

    public function ship(array $of): array
    {
        return $this->many('post', 'logistics/ship_order', $of);
    }

    public function tracking(array $of): array
    {
        return $this->many('get', 'logistics/get_tracking_number', $of);
    }

    /**
     * Label rasmi. Order yang Shopee tak dapat sediakan dipulangkan sebagai gagal, yang lain tetap dicetak.
     *
     * @param  array<int,array{order_sn:string,package_number:?string,tracking:?string}>  $orders  paling banyak 50
     * @return array{0:array<int,string>,1:array<int,string>} fail PDF dan nombor order yang gagal
     */
    public function labels(array $orders): array
    {
        $of = collect($orders)->keyBy('order_sn');
        $ref = fn (string $sn) => array_filter(['order_sn' => $sn, 'package_number' => $of[$sn]['package_number']]);
        // Tak semua courier ada label termal, jadi tanya dulu jenis yang ada.
        $types = collect($this->call('post', 'logistics/get_shipping_document_parameter', ['order_list' => $of->keys()->map($ref)->all()], 45)['response']['result_list'] ?? [])
            ->mapWithKeys(fn ($r) => [(string) ($r['order_sn'] ?? '') => in_array('THERMAL_AIR_WAYBILL', $r['selectable_shipping_document_type'] ?? [], true) ? 'THERMAL_AIR_WAYBILL' : ($r['suggest_shipping_document_type'] ?? null)])
            ->filter()->intersectByKeys($of);
        $files = $done = [];
        foreach ($types->keys()->groupBy(fn ($sn) => $types[$sn]) as $type => $sns) {
            $doc = ['shipping_document_type' => $type];
            $this->call('post', 'logistics/create_shipping_document', ['order_list' => $sns->map(fn ($sn) => $ref($sn) + array_filter(['tracking_number' => $of[$sn]['tracking']]) + $doc)->all()], 45);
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
            $got = $this->many('post', 'logistics/download_shipping_document', [$ask($ready)], 60, false)[0];
            // Courier yang berlainan tak boleh dalam satu fail, jadi ambil satu-satu.
            $got = isset($got['file']) || $ready->count() === 1 ? [$ready->join(',') => $got] : $this->many('post', 'logistics/download_shipping_document', $ready->mapWithKeys(fn ($sn) => [$sn => $ask(collect([$sn]))])->all(), 60, false);
            foreach ($got as $sn => $r) {
                if (isset($r['file'])) {
                    $files[] = $r['file'];
                    array_push($done, ...explode(',', (string) $sn));
                }
            }
        }

        return [$files, $of->keys()->map(strval(...))->diff($done)->values()->all()];
    }

    public function cancel(string $sn, string $why, array $items): void
    {
        $this->call('post', 'order/cancel_order', ['order_sn' => $sn, 'cancel_reason' => $why] + ($why === 'OUT_OF_STOCK' ? ['item_list' => $items] : []));
    }

    public function answerCancel(string $sn, bool $yes): void
    {
        $this->call('post', 'order/handle_buyer_cancellation', ['order_sn' => $sn, 'operation' => $yes ? 'ACCEPT' : 'REJECT']);
    }

    /** @return array<string,int> nombor order => duit yang penjual terima, dalam sen */
    public function payouts(array $sn): array
    {
        $r = $this->call('post', 'payment/get_escrow_detail_batch', ['order_sn_list' => $sn], 45)['response'] ?? [];

        return collect($r)->pluck('escrow_detail')->filter(fn ($d) => isset($d['order_sn'], $d['order_income']['escrow_amount']))->mapWithKeys(fn ($d) => [$d['order_sn'] => sen($d['order_income']['escrow_amount'])])->all();
    }

    /** @return array{0:array<int,int>,1:?int} id iklan dan offset seterusnya */
    public function items(int $offset, string $status): array
    {
        $r = $this->call('get', 'product/get_item_list', ['offset' => $offset, 'page_size' => 100, 'item_status' => $status])['response'] ?? [];

        return [array_column($r['item'] ?? [], 'item_id'), ($r['has_next_page'] ?? false) ? (int) $r['next_offset'] : null];
    }

    /** @param array<int,int> $ids paling banyak 50 */
    public function itemInfo(array $ids): array
    {
        return $this->call('get', 'product/get_item_base_info', ['item_id_list' => implode(',', $ids)], 45)['response']['item_list'] ?? [];
    }

    public function models(array $of): array
    {
        return $this->many('get', 'product/get_model_list', $of);
    }

    /** @param array<int,int> $stock id variasi => bilangan */
    public function stock(array $of): array
    {
        return $this->many('post', 'product/update_stock', array_map(fn ($x) => ['item_id' => $x['item_id'], 'stock_list' => array_map(fn ($m, $n) => ['model_id' => $m, 'seller_stock' => [['stock' => $n]]], array_keys($x['stock']), $x['stock'])], $of));
    }

    /** Tandatangan berita yang Shopee hantar kepada kita. */
    public static function genuine(string $url, string $body, string $sign): bool
    {
        $key = (string) (config('services.shopee.push_key') ?: config('services.shopee.key'));

        return $key !== '' && hash_equals(hash_hmac('sha256', "$url|$body", $key), strtolower($sign));
    }

    private function call(string $method, string $path, array $data = [], int $wait = 20): array
    {
        $r = $this->many($method, $path, [$data], $wait, false)[0];

        return is_array($r) ? $r : throw new MarketError($r);
    }

    /** Banyak permintaan serentak. $inner bermaksud hanya medan response dipulangkan. */
    private function many(string $method, string $path, array $of, int $wait = 20, bool $inner = true): array
    {
        $out = [];
        foreach (array_chunk($of, self::POOL, true) as $part) {
            $got = $this->shop->demo ? $this->pretend($path, $part) : $this->send($method, $path, $part, $wait);
            $dead = array_filter($got, fn ($x) => $x === false);
            if ($dead) {
                $this->fresh($this->shop->access_token);
                $got = array_replace($got, $this->send($method, $path, array_intersect_key($part, $dead), $wait));
                array_filter($got, fn ($x) => $x === false) && $this->giveUp();
            }
            $out += array_map(fn ($x) => $inner && is_array($x) ? ($x['response'] ?? []) : $x, $got);
        }

        return $out;
    }

    private function pretend(string $path, array $part): array
    {
        app()->isProduction() && throw new MarketError(self::expired());

        return array_map(fn ($d) => ShopeeDemo::answer($path, $d, $this->shop), $part);
    }

    /** @return array<int|string,array|string|false> false bermaksud token ditolak */
    private function send(string $method, string $path, array $part, int $wait): array
    {
        $token = $this->fresh();
        $path = "/api/v2/$path";
        $url = function (array $q) use ($path, $token) {
            $t = time();

            return self::host(0).$path.'?'.http_build_query(['partner_id' => config('services.shopee.id'), 'timestamp' => $t, 'access_token' => $token, 'shop_id' => $this->shop->ext, 'sign' => self::sign($path, $t, $token.$this->shop->ext)] + $q);
        };
        $got = Http::pool(fn (Pool $p) => array_map(function ($k, $d) use ($p, $method, $url, $wait) {
            $q = $p->as((string) $k)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(8)->timeout($wait);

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
            return __('Too many requests to Shopee. Try again in a minute.');
        }

        return $code === '' ? $j : __('Shopee: :why', ['why' => Str::limit((string) ($j['message'] ?? '') ?: $code, 220)]);
    }

    /** Token yang masih hidup. $dead ialah token yang baru ditolak. Token pembaharuan hanya boleh dipakai sekali, jadi satu proses sahaja boleh menukarnya. */
    private function fresh(?string $dead = null): string
    {
        $ok = fn () => $this->shop->access_token && $this->shop->access_token !== $dead && $this->shop->expires_at?->gt(now()->addMinutes(3));
        if (! $ok()) {
            try {
                Cache::lock("shopee-token-{$this->shop->id}", 40)->block(20, function () use ($ok) {
                    $this->shop->refresh();
                    if (! $ok()) {
                        $this->shop->refresh_token || $this->giveUp();
                        $this->shop->update(self::token('auth/access_token/get', ['refresh_token' => $this->shop->refresh_token, 'shop_id' => (int) $this->shop->ext], fn () => $this->giveUp()));
                    }
                });
            } catch (LockTimeoutException) {
                throw new MarketError(self::silent());
            }
        }

        return $this->shop->access_token;
    }

    private function giveUp(): never
    {
        $this->shop->update(['broken_at' => now()]);
        throw new MarketError(self::expired());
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
            throw new MarketError(__('Shopee refused the connection. Try connecting again.'));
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

    private static function silent(): string
    {
        return __('Shopee did not answer. Try again in a moment.');
    }

    private static function expired(): string
    {
        return __('The Shopee connection has expired. Ask an admin to connect it again.');
    }
}
