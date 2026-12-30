<?php

namespace App\Support\Invoice;

use App\Models\InvoiceLink;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** API MyInvois LHDN, log masuk sebagai kedai sendiri. Rujukan: sdk.myinvois.hasil.gov.my */
class MyInvois
{
    public function __construct(protected InvoiceLink $link) {}

    public static function demoOn(): bool
    {
        return config('einvoice.demo') && ! app()->isProduction();
    }

    public static function for(InvoiceLink $l): self
    {
        return $l->mode === 'demo' ? new MyInvoisDemo($l) : new self($l);
    }

    /** Pastikan client ID dan secret diterima. */
    public function check(): void
    {
        Cache::forget($this->key());
        $this->token();
    }

    /** TIN dan nombor pengenalan sepadan dalam rekod LHDN. */
    public function matches(string $tin, string $type, string $no): bool
    {
        $r = $this->call('get', '/api/v1.0/taxpayer/validate/'.rawurlencode($tin), ['idType' => $type, 'idValue' => $no], fine: [400, 404]);

        return $r->successful();
    }

    /**
     * @param  array<int,array{number:string,json:string}>  $docs
     * @return array{uid:?string,ok:array<string,string>,bad:array<string,array{en:string,ms:string}>} nombor => uuid, dan nombor => sebab
     */
    public function submit(array $docs): array
    {
        $r = $this->call('post', '/api/v1.0/documentsubmissions/', ['documents' => array_map(fn ($d) => [
            'format' => 'JSON', 'document' => base64_encode($d['json']), 'documentHash' => hash('sha256', $d['json']), 'codeNumber' => $d['number'],
        ], $docs)])->json();
        $bad = [];
        foreach ($r['rejectedDocuments'] ?? [] as $x) {
            $bad[$x['invoiceCodeNumber'] ?? ''] = self::reasons([$x['error'] ?? []]);
        }

        return ['uid' => $r['submissionUid'] ?? null, 'ok' => array_column($r['acceptedDocuments'] ?? [], 'uuid', 'invoiceCodeNumber'), 'bad' => $bad];
    }

    /** @return array<string,array{status:string,long:?string,at:?Carbon}> uuid => keadaan */
    public function status(string $uid): array
    {
        $r = $this->call('get', "/api/v1.0/documentsubmissions/$uid", ['pageNo' => 1, 'pageSize' => 100])->json();

        return collect($r['documentSummary'] ?? [])->mapWithKeys(fn ($d) => [$d['uuid'] => ['status' => strtolower((string) ($d['status'] ?? '')), 'long' => ($d['longId'] ?? '') ?: null, 'at' => self::time($d['dateTimeValidated'] ?? null)]])->all();
    }

    /** Sebab dokumen ditolak, dalam dua bahasa. @return array{en:string,ms:string} */
    public function why(string $uuid): array
    {
        $r = $this->call('get', "/api/v1.0/documents/$uuid/details")->json();

        return self::reasons(array_column(array_filter($r['validationResults']['validationSteps'] ?? [], fn ($s) => strtolower($s['status'] ?? '') === 'invalid'), 'error'));
    }

    /** Cari dokumen yang mungkin dah sampai masa sambungan terputus. @return ?array{uuid:string,uid:string} */
    public function find(string $number, Carbon $since): ?array
    {
        $f = fn (Carbon $t) => $t->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $r = $this->call('get', '/api/v1.0/documents/search', ['submissionDateFrom' => $f($since->copy()->subMinutes(5)), 'submissionDateTo' => $f(now()->addMinute()), 'invoiceDirection' => 'Sent', 'searchQuery' => $number, 'pageSize' => 100, 'pageNo' => 1])->json();
        // Yang ditolak tak dikira, supaya nombor yang sama boleh dihantar semula.
        $d = collect($r['result'] ?? [])->first(fn ($d) => ($d['internalId'] ?? '') === $number && strtolower($d['status'] ?? '') !== 'invalid');

        return $d ? ['uuid' => $d['uuid'], 'uid' => $d['submissionUID'] ?? $d['submissionUid'] ?? ''] : null;
    }

    public function cancel(string $uuid, string $why): void
    {
        $this->call('put', "/api/v1.0/documents/state/$uuid/state", ['status' => 'cancelled', 'reason' => $why]);
    }

    private function key(): string
    {
        return "myinvois:{$this->link->id}:".substr(hash('sha256', $this->link->mode.$this->link->client_id.$this->link->client_secret), 0, 20);
    }

    private function host(): string
    {
        return config("einvoice.hosts.{$this->link->mode}.api");
    }

    private function token(): string
    {
        if ($t = Cache::get($this->key())) {
            return Crypt::decryptString($t);
        }
        try {
            $r = $this->http()->asForm()->post($this->host().'/connect/token', ['client_id' => $this->link->client_id, 'client_secret' => $this->link->client_secret, 'grant_type' => 'client_credentials', 'scope' => 'InvoicingAPI']);
        } catch (ConnectionException) {
            // Belum ada dokumen yang dihantar masa ni, jadi selamat dicuba lagi.
            throw new InvoiceError(fn () => __('Could not reach LHDN. Try again in a while.'), retry: true);
        }
        if ($r->successful() && $r->json('access_token')) {
            Cache::put($this->key(), Crypt::encryptString($r->json('access_token')), max(60, (int) $r->json('expires_in', 3600) - 300));

            return $r->json('access_token');
        }
        if (in_array($r->status(), [400, 401, 403], true)) {
            throw new InvoiceError(fn () => __('LHDN did not accept the client ID or secret.'), dead: true);
        }
        throw new InvoiceError(fn () => __('Could not reach LHDN. Try again in a while.'), retry: true, wait: (int) $r->header('Retry-After') ?: null);
    }

    private function http(): mixed
    {
        return Http::acceptJson()->withoutRedirecting()->connectTimeout(6)->timeout(25);
    }

    private function call(string $method, string $path, array $d = [], array $fine = [], bool $again = true): Response
    {
        $t = $this->token();
        try {
            $r = $this->http()->withToken($t)->$method($this->host().$path, $d);
        } catch (ConnectionException $e) {
            // cURL 6 dan 7: tak sempat sambung langsung.
            $never = (bool) preg_match('/cURL error [67]:/', $e->getMessage());
            throw new InvoiceError(fn () => __('Could not reach LHDN. Try again in a while.'), retry: $never, unsure: ! $never);
        }
        if ($r->status() === 401 && $again) {
            Cache::forget($this->key());

            return $this->call($method, $path, $d, $fine, false);
        }
        if ($r->successful() || in_array($r->status(), $fine, true)) {
            return $r;
        }
        if ($r->status() === 429) {
            throw new InvoiceError(fn () => __('LHDN is busy. Orderia tries again by itself.'), retry: true, wait: (int) $r->header('Retry-After') ?: 60);
        }
        if ($r->serverError()) {
            throw new InvoiceError(fn () => __('LHDN is having problems right now. Try again in a while.'), unsure: true);
        }
        // Isi yang sama dihantar dua kali dalam sepuluh minit: yang pertama mungkin dah sampai.
        $dup = $r->status() === 422;
        throw new InvoiceError(fn () => __('LHDN refused: :why', ['why' => self::reasons([$r->json('error') ?? []])[app()->getLocale()] ?: $r->status()]), dead: in_array($r->status(), [401, 403], true), unsure: $dup, wait: $dup ? ((int) $r->header('Retry-After') ?: 600) : null);
    }

    /** Kumpul sebab yang paling dalam, sebab yang di luar cuma "Validation Error". @return array{en:string,ms:string} */
    private static function reasons(array $errors): array
    {
        $en = $ms = [];
        $dig = function ($e) use (&$dig, &$en, &$ms) {
            $in = array_filter($e['innerError'] ?? $e['details'] ?? [], 'is_array');
            if ($in) {
                array_map($dig, $in);

                return;
            }
            $x = $e['error'] ?? $e['message'] ?? $e['errorMessage'] ?? null;
            if (is_string($x) && $x !== '') {
                $en[] = $x;
                $ms[] = is_string($e['errorMS'] ?? $e['errorMs'] ?? null) ? ($e['errorMS'] ?? $e['errorMs']) : $x;
            }
        };
        array_map($dig, array_filter($errors, 'is_array'));
        $join = fn ($a) => Str::limit(implode(' ', array_unique($a)), 900);

        return ['en' => $join($en), 'ms' => $join($ms)];
    }

    private static function time(mixed $t): ?Carbon
    {
        try {
            return is_string($t) && $t !== '' ? Carbon::parse($t)->setTimezone(config('app.timezone')) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
