<?php

namespace App\Support\Pay;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Bank contoh dalam Orderia sendiri, untuk mencuba tanpa akaun. Jawapan pembeli disimpan sekejap dalam cache. */
class DemoGateway extends Gateway
{
    public function check(): void {}

    public function create(Payment $p, Order $o, string $back, ?string $hook): array
    {
        return ['ref' => "DEMO$p->id", 'url' => route('pay.demo', [$o->pay_key, $p->id]), 'test' => true];
    }

    public function find(string $ref): Fact
    {
        $s = Cache::get(self::key($ref));

        return new Fact($ref, paid: isset(Payment::methodNames()[$s]), failed: $s === 'no', test: true, method: isset(Payment::methodNames()[$s]) ? $s : null, at: now());
    }

    /** @param string $how cara bayar, atau "no" kalau bank menolak */
    public static function answer(string $ref, string $how): void
    {
        Cache::put(self::key($ref), $how, 86400);
    }

    public function close(string $ref): void {}

    public function news(Request $r): ?Fact
    {
        return null;
    }

    public function refIn(Request $r): ?string
    {
        return null;
    }

    private static function key(string $ref): string
    {
        return "bayar:$ref";
    }

    protected function host(): string
    {
        return '';
    }

    protected function sign(PendingRequest $h): PendingRequest
    {
        return $h;
    }
}
