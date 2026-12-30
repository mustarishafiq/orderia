<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Panggilan ke API Orderia. Jawapan sentiasa satu bentuk, supaya pemanggil hanya tengok ok, again dan error. */
final class Api
{
    /** @return array{ok:bool,code:int,data:mixed,next:?int,error:string,again:bool} */
    public static function call(string $method, string $path, ?array $body = null, ?array $as = null): array
    {
        $address = $as['address'] ?? Store::get('address');
        $key = $as['key'] ?? Store::get('key');
        if (! $address || ! $key) {
            return self::bad(0, __('This shop is not connected to Orderia.', 'orderia-for-woocommerce'), false);
        }
        $r = wp_remote_request(
            $address.'/api/v1'.$path,
            [
                'method' => $method,
                'timeout' => 15,
                'redirection' => 0,
                'user-agent' => 'OrderiaWoo/'.VERSION,
                'headers' => array_filter(
                    [
                        'Authorization' => 'Bearer '.$key,
                        'Accept' => 'application/json',
                        'Accept-Language' => strpos(determine_locale(), 'ms') === 0 ? 'ms' : 'en',
                        'Content-Type' => $body === null ? null : 'application/json',
                    ]
                ),
                'body' => $body === null ? null : wp_json_encode($body),
            ]
        );
        if (is_wp_error($r)) {
            return self::bad(0, __('Orderia could not be reached.', 'orderia-for-woocommerce').' '.$r->get_error_message(), true);
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        $json = json_decode(wp_remote_retrieve_body($r), true);
        if ($code >= 200 && $code < 300 && is_array($json) && array_key_exists('data', $json)) {
            return [
                'ok' => true,
                'code' => $code,
                'data' => $json['data'],
                'next' => isset($json['next_page']) ? (int) $json['next_page'] : null,
                'error' => '',
                'again' => false,
            ];
        }
        if ($code >= 200 && $code < 400) {
            return self::bad($code, __('That address is not an Orderia address.', 'orderia-for-woocommerce'), false);
        }
        $why = [];
        foreach (is_array($json) && is_array($json['errors'] ?? null) ? $json['errors'] : [] as $list) {
            $why[] = (string) current((array) $list);
        }
        $text = implode(' ', array_unique(array_filter($why)));
        if (! $text) {
            /* translators: %d: HTTP status code */
            $text = is_array($json) && ! empty($json['message']) ? (string) $json['message'] : sprintf(__('Orderia answered with error %d.', 'orderia-for-woocommerce'), $code);
        }

        return self::bad($code, $text, $code === 429 || $code === 408 || $code >= 500);
    }

    private static function bad(int $code, string $why, bool $again): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'data' => null,
            'next' => null,
            'error' => mb_substr(wp_strip_all_tags($why), 0, 500),
            'again' => $again,
        ];
    }
}
