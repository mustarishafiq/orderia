<?php

namespace App\Support\Push;

use App\Models\Platform;
use App\Models\PushDevice;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Notis push kepada browser: isi disulitkan (RFC 8291) dan pelayan dikenali melalui VAPID (RFC 8292).
 * Hanya perkhidmatan push browser yang dikenali akan dihubungi.
 */
class WebPush
{
    private const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'];

    private const ENDS = ['.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    /** Kepala DER untuk kunci awam P-256. */
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function allowed(string $url): bool
    {
        $u = parse_url($url);
        $h = strtolower($u['host'] ?? '');

        return ($u['scheme'] ?? '') === 'https' && ! isset($u['port']) && ! isset($u['user']) && ! isset($u['pass'])
            && (in_array($h, self::HOSTS, true) || array_filter(self::ENDS, fn ($e) => str_ends_with($h, $e)));
    }

    /** Kunci pelayan. @return array{public:string,private:string} */
    public static function keys(): array
    {
        return Platform::mine()->push_keys ?? DB::transaction(function () {
            $p = Platform::lockForUpdate()->firstOrFail();
            $p->push_keys || $p->update(['push_keys' => self::pair()]);

            return $p->push_keys;
        });
    }

    /** @param array{title:string,body:string,url:string,tag:string} $msg */
    public static function send(PushDevice $d, array $msg, bool $now = true): bool
    {
        if (! self::allowed($d->endpoint)) {
            $d->delete();

            return false;
        }
        try {
            $body = self::seal(json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::bin($d->p256dh), self::bin($d->auth));
            $r = Http::withoutRedirecting()->connectTimeout(5)->timeout(10)
                ->withHeaders(['TTL' => '43200', 'Urgency' => $now ? 'high' : 'normal', 'Content-Encoding' => 'aes128gcm', 'Authorization' => self::vapid($d->endpoint)])
                ->withBody($body, 'application/octet-stream')->post($d->endpoint);
        } catch (ConnectionException|RuntimeException) {
            $d->update(['failed_at' => now()]);

            return false;
        }
        // Orang tu dah tutup notis atau buang app, jadi alamat ni tak wujud lagi.
        if (in_array($r->status(), [404, 410], true)) {
            $d->delete();

            return false;
        }
        $d->update($r->successful() ? ['sent_at' => now(), 'failed_at' => null] : ['failed_at' => now()]);

        return $r->successful();
    }

    /** Kunci daripada browser mesti titik yang sah pada lengkung P-256. */
    public static function valid(string $p256dh, string $auth): bool
    {
        $k = self::bin($p256dh);

        return strlen($k) === 65 && $k[0] === "\x04" && strlen(self::bin($auth)) === 16 && @openssl_pkey_get_public(self::pem($k)) !== false;
    }

    /** Pasangan kunci sekali guna boleh diberi untuk ujian. @param array{public:string,private:string}|null $pair */
    public static function seal(string $text, string $ua, string $auth, ?array $pair = null, ?string $salt = null): string
    {
        $pair ??= self::pair();
        $salt ??= random_bytes(16);
        $as = self::bin($pair['public']);
        $peer = openssl_pkey_get_public(self::pem($ua));
        $secret = $peer ? openssl_pkey_derive($peer, self::secret($pair), 32) : false;
        $secret === false && throw new RuntimeException('Kunci push tak sah.');
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0".$ua.$as, $auth);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $out = openssl_encrypt($text."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(65).$as.$out.$tag;
    }

    public static function vapid(string $endpoint): string
    {
        $k = self::keys();
        $app = (string) config('app.url');
        $part = fn (array $a) => self::text(json_encode($a, JSON_UNESCAPED_SLASHES));
        $jwt = $part(['typ' => 'JWT', 'alg' => 'ES256']).'.'.$part(['aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST), 'exp' => time() + 43200, 'sub' => str_starts_with($app, 'https://') ? $app : 'mailto:'.config('mail.from.address')]);
        openssl_sign($jwt, $der, self::secret($k), OPENSSL_ALGO_SHA256);

        return "vapid t=$jwt.".self::text(self::raw($der)).", k={$k['public']}";
    }

    /** @return array{public:string,private:string} */
    private static function pair(): array
    {
        $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']) ?: throw new RuntimeException('OpenSSL tak dapat buat kunci.');
        $e = openssl_pkey_get_details($k)['ec'];
        $pad = fn ($v) => str_pad($v, 32, "\0", STR_PAD_LEFT);

        return ['public' => self::text("\x04".$pad($e['x']).$pad($e['y'])), 'private' => self::text($pad($e['d']))];
    }

    private static function pem(string $public): string
    {
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI).$public), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private static function secret(array $pair): OpenSSLAsymmetricKey
    {
        $der = hex2bin('30770201010420').self::bin($pair['private']).hex2bin('a00a06082a8648ce3d030107a144034200').self::bin($pair['public']);

        return openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n") ?: throw new RuntimeException('Kunci push tak sah.');
    }

    /** Tandatangan DER kepada r dan s, 32 bait setiap satu. */
    private static function raw(string $der): string
    {
        $at = 2;
        $out = '';
        foreach ([0, 1] as $_) {
            $n = ord($der[$at + 1]);
            $out .= str_pad(ltrim(substr($der, $at + 2, $n), "\0"), 32, "\0", STR_PAD_LEFT);
            $at += 2 + $n;
        }

        return $out;
    }

    public static function text(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function bin(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }
}
