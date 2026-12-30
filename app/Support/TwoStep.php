<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Log masuk dua langkah dengan kod daripada app (TOTP, RFC 6238): 6 digit, SHA-1, 30 saat.
 * Semuanya dikira di sini, jadi tiada servis luar dan tiada bayaran.
 */
class TwoStep
{
    /** Kod simpanan yang diberi setiap kali. */
    public const CODES = 8;

    /** Kunci dalam sesi untuk orang yang kata laluannya dah betul tapi kodnya belum. */
    public const WAITING = 'two.waiting';

    /** Minit sebelum kata laluan mesti ditaip semula. */
    public const MINUTES = 10;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    // Tanpa huruf dan nombor yang mudah tersalah baca.
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function secret(): string
    {
        return self::pick(self::BASE32, 32);
    }

    private static function pick(string $from, int $n): string
    {
        return implode('', array_map(fn () => $from[random_int(0, strlen($from) - 1)], range(1, $n)));
    }

    public static function code(string $secret, int $step): string
    {
        $bits = implode('', array_map(fn ($c) => str_pad(decbin((int) strpos(self::BASE32, $c)), 5, '0', STR_PAD_LEFT), str_split($secret)));
        $key = implode('', array_map(fn ($b) => chr((int) bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $n = unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($n % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    public static function now(): int
    {
        return intdiv(now()->getTimestamp(), 30);
    }

    /** Tempoh yang sepadan dengan kod. Jam telefon boleh tersasar satu tempoh. */
    public static function match(string $secret, string $code, int $after = 0): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        foreach ([0, -1, 1] as $d) {
            $s = self::now() + $d;
            if ($s > $after && hash_equals(self::code($secret, $s), $code)) {
                return $s;
            }
        }

        return null;
    }

    /** Guna satu kod untuk masuk. @return ?string 'code' atau 'backup' */
    public static function use(User $u, string $code): ?string
    {
        return DB::transaction(function () use ($u, $code) {
            $u = User::whereKey($u->id)->lockForUpdate()->first();
            if (! $u?->two_at) {
                return null;
            }
            if ($s = self::match($u->two_secret, $code, (int) $u->two_step)) {
                // Syarat pada baris, supaya dua permintaan serentak tak boleh guna kod yang sama.
                return User::whereKey($u->id)->where(fn ($q) => $q->whereNull('two_step')->orWhere('two_step', '<', $s))->toBase()->update(['two_step' => $s]) ? 'code' : null;
            }
            $h = self::hash($code);
            $left = array_values(array_filter($u->two_codes ?? [], fn ($x) => ! hash_equals($x, $h)));
            if (count($left) === count($u->two_codes ?? [])) {
                return null;
            }
            $u->forceFill(['two_codes' => $left])->save();

            return 'backup';
        });
    }

    /** @return list<string> kod baru, ditunjuk sekali sahaja */
    public static function codes(User $u): array
    {
        $new = array_map(fn () => self::pick(self::LETTERS, 5).'-'.self::pick(self::LETTERS, 5), range(1, self::CODES));
        $u->forceFill(['two_codes' => array_map(self::hash(...), $new)])->save();

        return $new;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', strtolower($code)), config('app.key'));
    }

    /** @return list<string> */
    public static function on(User $u, string $secret, int $step, string $password): array
    {
        $u->forceFill(['two_secret' => $secret, 'two_step' => $step, 'two_at' => now()])->save();
        // Peranti yang masuk sebelum ni tanpa kod mesti masuk semula. Kata laluan dihash semula tapi tak bertukar, jadi tak masuk log.
        $by = app(Tenant::class)->by;
        app(Tenant::class)->by = null;
        Auth::logoutOtherDevices($password);
        app(Tenant::class)->by = $by;
        Trail::note('access', 'two', 'on', $u);

        return self::codes($u);
    }

    public static function off(User $u): void
    {
        $u->forceFill(['two_secret' => null, 'two_codes' => null, 'two_step' => null, 'two_at' => null])->save();
        Trail::note('access', 'two', 'off', $u);
    }

    /** Ejen luar tak diwajibkan, sebab mereka hanya nampak order sendiri. */
    public static function must(User $u): bool
    {
        return ! $u->isAgent() && ! empty($u->team->settings['two']);
    }

    public static function uri(User $u, string $secret): string
    {
        $app = config('app.name');

        return 'otpauth://totp/'.rawurlencode("$app:$u->email").'?'.http_build_query(['secret' => $secret, 'issuer' => $app], '', '&', PHP_QUERY_RFC3986);
    }

    public static function qr(string $text): string
    {
        return preg_replace('/^<\?xml[^>]*>\s*/', '', (new Writer(new ImageRenderer(new RendererStyle(200, 0), new SvgImageBackEnd)))->writeString($text));
    }
}
