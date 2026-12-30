<?php

namespace App\Support;

/**
 * Alamat yang server ni sanggup hubungi bagi pihak kedai.
 *
 * Tanpa semakan ni, sesiapa yang ada akaun boleh suruh server membuka sistem dalaman yang hanya
 * server boleh sampai. Nama ditukar kepada IP di sini dan curl dipaksa guna IP yang sama, supaya
 * DNS tak boleh menjawab lain masa betul-betul menghantar.
 */
class HookUrl
{
    /** Pemilik sistem benarkan alamat dalam rangkaian sendiri. */
    public static function local(): bool
    {
        return (bool) config('orderia.hooks_local');
    }

    /** Bentuk alamat sahaja, tanpa bertanya DNS. */
    public static function fine(string $url): bool
    {
        $u = parse_url($url);
        if (! is_array($u) || isset($u['user']) || isset($u['pass']) || preg_match('/[\s\\\\\x00-\x1f\x7f]/', $url)) {
            return false;
        }
        if (self::local()) {
            return in_array($u['scheme'] ?? '', ['http', 'https'], true) && ! empty($u['host']);
        }

        // Nombor IP dalam apa-apa bentuk tak ada huruf di hujung, jadi ia tak lepas di sini.
        return ($u['scheme'] ?? '') === 'https' && in_array($u['port'] ?? 443, [443, 8443], true)
            && preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])$/i', $u['host'] ?? '') === 1;
    }

    /** @return list<string>|null baris untuk CURLOPT_RESOLVE, atau null kalau alamat tak boleh dihubungi */
    public static function pin(string $url): ?array
    {
        if (! self::fine($url)) {
            return null;
        }
        if (self::local()) {
            return [];
        }
        $host = strtolower(parse_url($url, PHP_URL_HOST));
        $ips = app()->runningUnitTests() ? (array) config('orderia.hooks_dns.'.str_replace('.', '_', $host), ['93.184.216.34']) : (gethostbynamel($host) ?: []);
        // Satu pun IP dalaman sudah cukup untuk menolak nama tu.
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) || (int) $ip >= 224) {
                return null;
            }
        }

        return $ips ? [$host.':'.(parse_url($url, PHP_URL_PORT) ?: 443).':'.implode(',', $ips)] : null;
    }
}
