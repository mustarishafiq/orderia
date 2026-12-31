<?php

namespace App\Support\Courier;

use App\Models\CourierLink;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien EasyParcel Open API. Dokumentasi: https://github.com/easyparcel/OpenAPI
 *
 * HTTP 200 tak bermaksud berjaya. Kod sebenar ada dalam status_code, dan setiap parcel ada status sendiri.
 */
class EasyParcel
{
    private const URL = 'https://api.easyparcel.com';

    private const VERSION = '2026-12';

    private const SCOPES = 'rate:read shipment:read shipment:write wallet:spend wallet:balance';

    public function __construct(private CourierLink $link) {}

    /** Sambungan kedai yang sedang dilayan. */
    public static function mine(): self
    {
        $l = CourierLink::first() ?? throw new CourierError(__('EasyParcel is not connected yet. Ask an admin to connect it in Settings.'));
        if ($l->broken_at) {
            throw new CourierError(self::expired(), blocked: true);
        }

        return new self($l);
    }

    /** Mod cuba: jawapan contoh, tiada wang dan tiada courier sebenar. Tak pernah hidup di server sebenar. */
    public static function demo(): bool
    {
        return config('services.easyparcel.demo') && ! app()->isProduction();
    }

    public static function configured(): bool
    {
        return self::demo() || (config('services.easyparcel.id') && config('services.easyparcel.secret'));
    }

    public static function loginUrl(string $state): string
    {
        return self::URL.'/oauth/login?'.http_build_query(['client_id' => config('services.easyparcel.id'), 'redirect_uri' => route('courier.callback'), 'state' => $state, 'scope' => self::SCOPES]);
    }

    /** @return array{access_token:string,refresh_token:?string,expires_at:Carbon} */
    public static function exchange(string $code): array
    {
        return self::token(['grant_type' => 'authorization_code', 'code' => $code]);
    }

    /** @param array<int,array> $parcels paling banyak 50 */
    public function quotes(array $parcels): array
    {
        return $this->call('post', 'shipment/quotations', ['shipment' => $parcels], 45)['data'] ?? [];
    }

    public function submit(array $body, string $key): array
    {
        return $this->call('post', 'shipment/submit_orders', $body, 90, ['Idempotency-Key' => $key])['data'] ?? [];
    }

    public function details(string $number): array
    {
        return $this->call('post', 'shipment/details', ['shipment_number' => $number])['data'][0] ?? [];
    }

    /** @param array<int,string> $awbs paling banyak 50 */
    public function track(array $awbs): array
    {
        return $this->call('post', 'shipment/tracking_status', ['awb_numbers' => $awbs], 45)['data']['results'] ?? [];
    }

    public function cancel(string $number, string $why): array
    {
        return $this->call('post', 'shipment/cancel', ['cancel_list' => [['shipment_number' => $number, 'remark' => $why]]], 45)['data'][0] ?? [];
    }

    /** Baki dompet dalam sen, termasuk kredit percuma. */
    public function balance(): int
    {
        $d = $this->call('get', 'wallet')['data'] ?? [];

        return collect(['wallet', 'free_credit_wallet'])->flatMap(fn ($k) => $d[$k] ?? [])->where('currency', 'MYR')->sum(fn ($w) => sen($w['balance'] ?? 0));
    }

    private function call(string $method, string $path, array $body = [], int $wait = 20, array $head = [], bool $again = false): array
    {
        if ($this->link->demo) {
            app()->isProduction() && throw new CourierError(self::expired(), blocked: true);

            return EasyParcelDemo::answer($path, $body);
        }
        $token = $this->fresh();
        try {
            $r = Http::withToken($token)->acceptJson()->asJson()->withHeaders($head)->withoutRedirecting()->connectTimeout(8)->timeout($wait)
                ->$method(self::URL.'/open_api/'.self::VERSION.'/'.$path, $body);
        } catch (ConnectionException) {
            throw new CourierError(__('EasyParcel did not answer. Try again in a moment.'), true);
        }
        $j = $r->json();
        $code = is_array($j) ? (int) ($j['status_code'] ?? $r->status()) : ($r->successful() ? 502 : $r->status());
        if ($code === 401 && ! $again) {
            $this->fresh($token);

            return $this->call($method, $path, $body, $wait, $head, true);
        }

        return $code === 200 ? $j : throw self::error($code, $r, is_array($j) ? $j : []);
    }

    private static function error(int $code, Response $r, array $j): CourierError
    {
        if ($code === 429) {
            $s = (int) ($r->header('Retry-After') ?: ($j['rate_limit']['retry_after'] ?? 60));

            return new CourierError(__('Too many requests to EasyParcel. Try again in :n seconds.', ['n' => max(1, $s)]), blocked: true);
        }
        if ($code === 401) {
            return new CourierError(self::expired(), blocked: true);
        }
        // 409: permintaan yang sama masih diproses. 5xx: mungkin gagal selepas tempahan dibuat.
        if ($code === 409 || $code >= 500) {
            return new CourierError(__('EasyParcel did not answer. Try again in a moment.'), true);
        }
        $why = collect(Arr::flatten([$j['data'] ?? [], $j['errors'] ?? []]))->filter(fn ($x) => is_string($x) && str_contains($x, ' '))->unique()->take(3)->implode(' ');

        return new CourierError(__('EasyParcel: :why', ['why' => Str::limit($why ?: (string) ($j['message'] ?? $code), 250)]));
    }

    /** Token akses yang masih hidup. $dead ialah token yang baru ditolak. Kunci sebab token kedua hanya boleh dipakai sekali. */
    private function fresh(?string $dead = null): string
    {
        $ok = fn () => $this->link->access_token !== $dead && $this->link->expires_at?->gt(now()->addMinutes(2));
        if ($ok()) {
            return $this->link->access_token;
        }

        $get = function () use ($ok) {
            $this->link->refresh();
            if (! $ok()) {
                $this->link->refresh_token || $this->giveUp();
                $this->link->update(self::token(['grant_type' => 'refresh_token', 'refresh_token' => $this->link->refresh_token], fn () => $this->giveUp()) + ['broken_at' => null]);
            }

            return $this->link->access_token;
        };
        try {
            return Cache::lock("easyparcel-{$this->link->id}", 40)->block(20, $get);
        } catch (LockTimeoutException) {
            throw new CourierError(__('EasyParcel did not answer. Try again in a moment.'), blocked: true);
        }
    }

    private function giveUp(): never
    {
        $this->link->update(['broken_at' => now()]);
        throw new CourierError(self::expired(), blocked: true);
    }

    private static function token(array $body, ?callable $refused = null): array
    {
        try {
            $r = Http::asForm()->acceptJson()->withBasicAuth((string) config('services.easyparcel.id'), (string) config('services.easyparcel.secret'))->withoutRedirecting()->connectTimeout(8)->timeout(20)
                ->post(self::URL.'/oauth/token', $body + ['redirect_uri' => route('courier.callback')]);
        } catch (ConnectionException) {
            throw new CourierError(__('EasyParcel did not answer. Try again in a moment.'), blocked: true);
        }
        if ($r->status() >= 500 || $r->status() === 429) {
            throw new CourierError(__('EasyParcel did not answer. Try again in a moment.'), blocked: true);
        }
        if (! $r->successful() || ! is_string($r->json('access_token'))) {
            $refused && $refused();
            throw new CourierError(__('EasyParcel refused the connection. Try connecting again.'), blocked: true);
        }

        return ['access_token' => $r->json('access_token'), 'expires_at' => now()->addSeconds((int) $r->json('expires_in', 3600))]
            + (is_string($r->json('refresh_token')) ? ['refresh_token' => $r->json('refresh_token')] : []);
    }

    private static function expired(): string
    {
        return __('The EasyParcel connection has expired. Ask an admin to connect it again in Settings.');
    }
}
