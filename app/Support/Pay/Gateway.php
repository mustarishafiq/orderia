<?php

namespace App\Support\Pay;

use App\Models\GatewayLink;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Satu penyedia bayaran. Akaun, kunci dan duit semuanya milik kedai. */
abstract class Gateway
{
    public function __construct(protected GatewayLink $link) {}

    public static function demoOn(): bool
    {
        return config('services.payments.demo') && ! app()->isProduction();
    }

    public static function for(GatewayLink $l): self
    {
        return $l->demo ? new DemoGateway($l) : match ($l->kind) {
            'billplz' => new Billplz($l),
            'chip' => new Chip($l),
        };
    }

    /** Semak kunci dan akaun. Boleh melengkapkan $link, tapi tak menyimpannya. */
    abstract public function check(): void;

    /** @return array{ref:string,url:string,test:bool} */
    abstract public function create(Payment $p, Order $o, string $back, ?string $hook): array;

    abstract public function find(string $ref): Fact;

    /** Tutup bil supaya tak boleh dibayar lagi. */
    abstract public function close(string $ref): void;

    /** Berita daripada server mereka. Kosong bermaksud tandatangannya tak sah. */
    abstract public function news(Request $r): ?Fact;

    /** Nombor bil dalam berita yang belum tentu sah. */
    abstract public function refIn(Request $r): ?string;

    /** Pembeli balik daripada halaman bayaran. Kosong bermaksud tiada bukti, jadi tanya mereka sendiri. */
    public function returned(Request $r): ?Fact
    {
        return null;
    }

    /** Cara pembeli bayar, kalau berita bayaran tak menyebutnya. */
    public function method(string $ref): ?string
    {
        return null;
    }

    /** Pembeli mesti beri email untuk penyedia ni. */
    public function needsEmail(Order $o): bool
    {
        return false;
    }

    /** Alamat berita mesti boleh dicapai dari internet. Kosong kalau tak boleh. */
    public static function hook(GatewayLink $l): ?string
    {
        $u = parse_url($url = route('webhooks.payments', $l->hook));

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['port']) && ! in_array($u['host'] ?? '', ['localhost', '127.0.0.1'], true) ? $url : null;
    }

    abstract protected function host(): string;

    abstract protected function sign(PendingRequest $h): PendingRequest;

    protected function call(string $method, string $path, array $d = [], array $head = []): Response
    {
        $name = $this->link->name();
        try {
            $h = $this->sign(Http::acceptJson()->asJson()->withoutRedirecting()->connectTimeout(6)->timeout(15)->withHeaders($head));
            // Tanpa data, badan pun kosong. "[]" boleh ditolak.
            $r = $d ? $h->$method($this->host().$path, $d) : $h->send(strtoupper($method), $this->host().$path);
        } catch (ConnectionException) {
            throw new GatewayError(__('Could not reach :g. Try again in a while.', ['g' => $name]));
        }
        if ($r->successful()) {
            return $r;
        }
        $why = self::reason($r->json());
        throw match (true) {
            in_array($r->status(), [401, 403], true) => new GatewayError(__(':g did not accept the secret key.', ['g' => $name]), dead: true),
            $r->status() === 404 => new GatewayError(__(':g could not find this record.', ['g' => $name]), gone: true),
            $r->status() === 429 => new GatewayError(__(':g is busy. Try again in a few minutes.', ['g' => $name])),
            $r->serverError() => new GatewayError(__(':g is having problems right now. Try again in a while.', ['g' => $name])),
            default => new GatewayError(__(':g refused: :why', ['g' => $name, 'why' => $why ?: $r->status()])),
        };
    }

    /** Pembeli hanya dihantar ke laman mereka sendiri. */
    protected function page(mixed $url): string
    {
        $u = is_string($url) ? parse_url($url) : [];
        if (($u['scheme'] ?? '') !== 'https' || ($u['host'] ?? '') !== parse_url($this->host(), PHP_URL_HOST)) {
            throw new GatewayError(__(':g gave an answer Orderia does not understand.', ['g' => $this->link->name()]));
        }

        return $url;
    }

    /** Ayat pertama yang menerangkan masalah, walau di mana ia diletak. */
    private static function reason(mixed $j): string
    {
        $out = [];
        $dig = function ($x, $k = '') use (&$dig, &$out) {
            if (is_array($x)) {
                foreach ($x as $i => $v) {
                    $dig($v, is_int($i) ? $k : $i);
                }
            } elseif (is_string($x) && ! in_array($k, ['type', 'code'], true)) {
                $out[] = $x;
            }
        };
        $dig($j);

        return Str::limit(Str::squish(implode(' ', array_slice(array_unique($out), 0, 3))), 200);
    }
}
