<?php

namespace App\Support\Pay;

use App\Models\Order;
use App\Models\Payment;
use App\Support\PayDesk;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** CHIP Collect. Rujukan: docs.chip-in.asia */
class Chip extends Gateway
{
    private const DONE = ['paid', 'cleared', 'settled'];

    protected function host(): string
    {
        return 'https://gate.chip-in.asia';
    }

    protected function sign(PendingRequest $h): PendingRequest
    {
        return $h->withToken($this->link->secret);
    }

    public function check(): void
    {
        // RM10 melepasi jumlah minimum semua cara bayar.
        $this->call('get', '/api/v1/payment_methods/', ['brand_id' => $this->link->account, 'currency' => 'MYR', 'amount' => 1000]);
        // Jawapannya teks PEM dalam bentuk JSON.
        $key = json_decode($this->call('get', '/api/v1/public_key/')->body(), true);
        if (! is_string($key) || ! str_contains($key, 'PUBLIC KEY')) {
            throw new GatewayError(__(':g gave an answer Orderia does not understand.', ['g' => 'CHIP']));
        }
        $this->link->sign = $key;
    }

    public function needsEmail(Order $o): bool
    {
        return ! $o->email;
    }

    public function create(Payment $p, Order $o, string $back, ?string $hook): array
    {
        $end = PayDesk::deadline($o, $this->link);
        $r = $this->call('post', '/api/v1/purchases/', array_filter([
            'brand_id' => $this->link->account, 'reference' => "#$o->number", 'creator_agent' => 'Orderia',
            'client' => array_filter(['email' => $o->email, 'full_name' => Str::limit($o->name, 120, ''), 'phone' => preg_match('/^60\d{8,11}$/', (string) $o->phone) ? '+60 '.substr($o->phone, 2) : null]),
            'purchase' => ['currency' => 'MYR', 'language' => app()->getLocale(), 'products' => [['name' => __('Order #:n', ['n' => $o->number]), 'price' => $p->amount]]] + ($end ? ['due_strict' => true] : []),
            'due' => $end?->isFuture() ? $end->getTimestamp() : null,
            'success_callback' => $hook, 'success_redirect' => $back, 'failure_redirect' => $back, 'cancel_redirect' => route('pay.show', $o->pay_key),
        ]), ['Idempotency-Key' => hash('sha256', "{$this->link->hook}|$p->id")])->json();
        if (! is_string($r['id'] ?? null) || ($r['purchase']['total'] ?? null) !== $p->amount) {
            throw new GatewayError(__(':g gave an answer Orderia does not understand.', ['g' => 'CHIP']));
        }

        return ['ref' => $r['id'], 'url' => $this->page($r['checkout_url'] ?? null), 'test' => (bool) ($r['is_test'] ?? false)];
    }

    public function find(string $ref): Fact
    {
        return $this->fact($this->call('get', '/api/v1/purchases/'.rawurlencode($ref).'/')->json() ?? []);
    }

    public function close(string $ref): void
    {
        $this->call('post', '/api/v1/purchases/'.rawurlencode($ref).'/cancel/');
    }

    public function news(Request $r): ?Fact
    {
        $x = base64_decode((string) $r->header('X-Signature'), true);
        $key = $this->link->sign ? @openssl_pkey_get_public($this->link->sign) : false;

        return $x && $key && openssl_verify($r->getContent(), $x, $key, OPENSSL_ALGO_SHA256) === 1 ? $this->fact($r->json()->all()) : null;
    }

    public function refIn(Request $r): ?string
    {
        return is_string($r->json('id')) ? $r->json('id') : null;
    }

    private function fact(array $d): Fact
    {
        $s = $d['status'] ?? '';
        $m = $d['transaction_data']['payment_method'] ?? '';
        $myr = ($d['purchase']['currency'] ?? 'MYR') === 'MYR';

        return new Fact((string) ($d['id'] ?? ''), paid: in_array($s, self::DONE, true), busy: in_array($s, ['pending_execute', 'pending_charge', 'pending_capture', 'hold'], true),
            shut: in_array($s, ['cancelled', 'expired'], true), failed: in_array($s, ['error', 'blocked'], true),
            // Mata wang lain tak pernah sepadan dengan jumlah order.
            amount: $myr && is_int($d['purchase']['total'] ?? null) ? $d['purchase']['total'] : -1, test: isset($d['is_test']) ? (bool) $d['is_test'] : null,
            method: match (true) {
                ! is_string($m) || $m === '' => null,
                str_starts_with($m, 'fpx') => 'fpx',
                in_array($m, ['visa', 'mastercard', 'maestro', 'mpgs_google_pay', 'mpgs_apple_pay'], true) => 'card',
                str_contains($m, 'duitnow') => 'qr',
                (bool) preg_match('/razer|shopee|grab|tng|boost|wallet|atome/', $m) => 'wallet',
                default => 'other',
            },
            at: Fact::time($d['payment']['paid_on'] ?? null));
    }
}
