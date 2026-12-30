<?php

namespace App\Support\Pay;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Billplz API v3. Rujukan: support.billplz.com/api */
class Billplz extends Gateway
{
    protected function host(): string
    {
        return $this->link->test ? 'https://www.billplz-sandbox.com' : 'https://www.billplz.com';
    }

    protected function sign(PendingRequest $h): PendingRequest
    {
        return $h->withBasicAuth($this->link->secret, '');
    }

    public function check(): void
    {
        // Billplz hanya terima alamat https untuk berita dan untuk pembeli balik.
        if (! self::hook($this->link)) {
            throw new GatewayError(__('Billplz needs Orderia to be on a public https address first.'));
        }
        try {
            $this->call('get', '/api/v3/collections/'.rawurlencode($this->link->account));
        } catch (GatewayError $e) {
            throw $e->gone ? new GatewayError(__('Billplz has no collection with this ID.')) : $e;
        }
    }

    public function needsEmail(Order $o): bool
    {
        return ! $o->email && ! self::mobile($o->phone);
    }

    public function create(Ask $a): array
    {
        $r = $this->call('post', '/api/v3/bills', array_filter([
            'collection_id' => $this->link->account, 'email' => $a->email, 'mobile' => self::mobile($a->phone), 'name' => Str::limit($a->name, 250, ''), 'amount' => $a->amount,
            'description' => Str::limit("$a->title, $a->detail", 190),
            'callback_url' => $a->hook, 'redirect_url' => $a->back, 'reference_1_label' => 'Order', 'reference_1' => ltrim($a->code, '#'),
        ]) + ['deliver' => false])->json();
        if (! is_string($r['id'] ?? null) || ($r['amount'] ?? null) !== $a->amount) {
            throw new GatewayError(__(':g gave an answer Orderia does not understand.', ['g' => 'Billplz']));
        }

        return ['ref' => $r['id'], 'url' => $this->page($r['url'] ?? null), 'test' => $this->link->test];
    }

    public function find(string $ref): Fact
    {
        return $this->fact($this->call('get', '/api/v3/bills/'.rawurlencode($ref))->json() ?? []);
    }

    public function close(string $ref): void
    {
        $this->call('delete', '/api/v3/bills/'.rawurlencode($ref));
    }

    public function method(string $ref): ?string
    {
        $all = $this->call('get', '/api/v3/bills/'.rawurlencode($ref).'/transactions', ['status' => 'completed'])->json('transactions') ?? [];
        $k = $all[0]['payment_channel'] ?? null;

        return match (true) {
            ! is_string($k) => null,
            str_starts_with($k, 'FPX') => 'fpx',
            in_array($k, ['BOOST', 'TOUCHNGO', 'RAZERPAYWALLET', 'TWOCTWOPWALLET'], true) => 'wallet',
            in_array($k, ['BILLPLZ', 'ISUPAYPAL', 'BANKISLAM', 'SENANGPAY'], true) => 'other',
            default => 'card',
        };
    }

    public function news(Request $r): ?Fact
    {
        // Diambil daripada badan mentah, sebab Laravel membuang jarak di hujung nilai dan itu merosakkan tandatangan.
        parse_str($r->getContent(), $d);

        return $this->genuine($d, '') ? $this->fact($d) : null;
    }

    public function refIn(Request $r): ?string
    {
        parse_str($r->getContent(), $d);

        return is_string($d['id'] ?? null) ? $d['id'] : null;
    }

    public function returned(Request $r): ?Fact
    {
        parse_str((string) $r->server('QUERY_STRING'), $q);
        $d = is_array($q['billplz'] ?? null) ? $q['billplz'] : [];

        return $this->genuine($d, 'billplz') ? $this->fact($d) : null;
    }

    private function fact(array $d): Fact
    {
        $paid = in_array($d['paid'] ?? false, [true, 'true'], true);
        $tx = $d['transaction_status'] ?? null;

        return new Fact((string) ($d['id'] ?? ''), paid: $paid, busy: ! $paid && $tx === 'pending', shut: ($d['state'] ?? '') === 'deleted', failed: ! $paid && $tx !== 'pending' && ! isset($d['state']),
            amount: is_numeric($d['amount'] ?? null) ? (int) $d['amount'] : null, test: $this->link->test, at: Fact::time($d['paid_at'] ?? null));
    }

    /** Setiap pasangan kunci dan nilai, disusun tanpa mengira huruf besar, dicantum dengan "|", kemudian HMAC-SHA256. */
    private function genuine(array $d, string $under): bool
    {
        $x = $d['x_signature'] ?? null;
        unset($d['x_signature']);
        if (! is_string($x) || ! $d || ! $this->link->sign || array_filter($d, 'is_array')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', self::source($d, $under), $this->link->sign), $x);
    }

    public static function source(array $d, string $under = ''): string
    {
        $all = array_map(fn ($k, $v) => $under.$k.$v, array_keys($d), $d);
        usort($all, 'strcasecmp');

        return implode('|', $all);
    }

    private static function mobile(?string $phone): ?string
    {
        return preg_match('/^601\d{8,9}$/', (string) $phone) ? "+$phone" : null;
    }
}
