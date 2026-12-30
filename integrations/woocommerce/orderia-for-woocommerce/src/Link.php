<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Sambungan ke Orderia: sambung, putus, webhook, dan kerja berkala. */
final class Link
{
    const EVENTS = ['order.paid', 'order.updated', 'order.packed', 'order.shipped', 'order.delivered', 'order.cancelled', 'order.returned', 'stock.changed'];

    /** Kod yang bermaksud kunci atau langganan, bukan order. Order ni dihantar semula bila sambungan pulih. */
    const LOCKED = [401, 402, 403];

    public static function hooks(): void
    {
        add_action('orderia_poll', [self::class, 'poll']);
        add_action('orderia_poll_orders', [self::class, 'orders'], 10, 2);
        add_action('orderia_daily', [self::class, 'daily']);
        add_action('action_scheduler_init', [self::class, 'schedule']);
    }

    public static function on(): bool
    {
        return Store::get('key') !== '' && ! self::copied();
    }

    /** Salinan laman web, contohnya tapak ujian, masih memegang kunci kedai sebenar. Ia tak patut menghantar apa-apa. */
    public static function copied(): bool
    {
        $was = Store::get('home');

        return $was !== '' && self::home() !== $was;
    }

    private static function home(): string
    {
        return untrailingslashit(preg_replace('#^https?://(www\.)?#i', '', (string) get_option('home')));
    }

    public static function schedule(): void
    {
        if (! self::on()) {
            return;
        }
        if (! as_has_scheduled_action('orderia_poll', null, GROUP)) {
            as_schedule_recurring_action(time() + 60, 15 * MINUTE_IN_SECONDS, 'orderia_poll', [], GROUP, true);
        }
        if (! as_has_scheduled_action('orderia_daily', null, GROUP)) {
            as_schedule_recurring_action(time() + DAY_IN_SECONDS, DAY_IN_SECONDS, 'orderia_daily', [], GROUP, true);
        }
    }

    /** Alamat yang orang tampal, dalam apa-apa bentuk, kepada alamat asas. */
    public static function clean(string $url): string
    {
        $url = trim($url);
        $url = preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
        $url = preg_replace('#(/api(/v1)?|/docs/api|/settings/developer|/login)?/*([?\#].*)?$#i', '', $url);
        $u = wp_parse_url($url);
        $ok = ! empty($u['host']) && (strtolower($u['scheme']) === 'https' || in_array($u['host'], ['localhost', '127.0.0.1'], true));

        return $ok ? esc_url_raw($url) : '';
    }

    /** @return string ralat, atau kosong bila berjaya */
    public static function connect(string $address, string $key): string
    {
        $address = self::clean($address);
        if (! $address) {
            return __('Enter the Orderia address, starting with https://.', 'orderia-for-woocommerce');
        }
        if (! preg_match('/^ord_[A-Za-z0-9]{20,}$/', $key)) {
            return __('That is not an Orderia key. A key starts with ord_ and is shown once when you make it.', 'orderia-for-woocommerce');
        }
        $as = compact('address', 'key');
        $r = Api::call('GET', '/shop', null, $as);
        if (! $r['ok']) {
            return $r['error'];
        }
        if (empty($r['data']['can_write'])) {
            return __('This key can only read. Make a key that can read and make orders.', 'orderia-for-woocommerce');
        }
        $same = Store::get('address') === $address && Store::get('shop') === (string) $r['data']['name'];
        Store::set(
            $as + [
                'shop' => (string) $r['data']['name'],
                'home' => self::home(),
                // Tanda laman web ni. Tanpanya, laman web baru yang mula semula dari order #1 akan dapat order lama.
                'mark' => $same && Store::get('mark') && ! self::copied() ? Store::get('mark') : strtolower(wp_generate_password(4, false)),
                'since' => $same && Store::get('since') ? Store::get('since') : time(),
                'polled' => time(),
                'trouble' => '',
            ]
        );
        self::push();
        self::schedule();
        Stock::start();
        self::resend(self::LOCKED);

        return '';
    }

    /** Minta Orderia memberitahu laman web ni. Kalau tak boleh, semakan setiap 15 minit masih berjalan. */
    public static function push(): void
    {
        $r = Api::call(
            'PUT',
            '/webhook',
            [
                'url' => rest_url('orderia/v1/webhook'),
                'events' => self::EVENTS,
            ]
        );
        Store::set(
            $r['ok'] ? [
                'secret' => (string) $r['data']['secret'],
                'push' => empty($r['data']['active']) ? 'off' : 'on',
            ] : ($r['again'] ? [] : [
                'secret' => '',
                'push' => 'no',
            ])
        );
    }

    public static function disconnect(): void
    {
        if (self::on()) {
            Api::call('DELETE', '/webhook');
        }
        self::sleep();
        Store::set(
            [
                'key' => '',
                'secret' => '',
                'push' => '',
                'home' => '',
                'trouble' => '',
            ]
        );
    }

    public static function sleep(): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('', [], GROUP);
            // Tugas setiap order duduk dalam kumpulan sendiri.
            foreach (['orderia_send', 'orderia_paid', 'orderia_cancel'] as $hook) {
                as_unschedule_all_actions($hook);
            }
        }
    }

    public static function daily(): void
    {
        if (self::on()) {
            self::push();
            Stock::start();
        }
    }

    /** Jaring keselamatan: ambil semua yang berubah sejak semakan lepas, walaupun webhook tak sampai. */
    public static function poll(): void
    {
        if (! self::on()) {
            return;
        }
        Orders::rescue();
        $from = max((int) Store::get('polled') - 5 * MINUTE_IN_SECONDS, time() - 30 * DAY_IN_SECONDS);
        $now = time();
        if (! self::orders($from, 1)) {
            return;
        }
        Store::set(['polled' => $now]);
        Stock::start($from);
    }

    /** @return bool halaman ni dapat dibaca */
    public static function orders(int $from, int $page): bool
    {
        $r = Api::call('GET', '/orders?'.self::query($from, $page).'&from_api=1');
        self::health($r);
        if (! $r['ok']) {
            // Halaman pertama dicuba semula oleh semakan berikutnya. Halaman lain tak ada sesiapa yang akan mengulangnya.
            $page > 1 && $r['again'] && as_schedule_single_action(time() + 5 * MINUTE_IN_SECONDS, 'orderia_poll_orders', [$from, $page], GROUP);

            return false;
        }
        foreach ($r['data'] as $o) {
            Incoming::order($o);
        }
        $r['next'] && as_enqueue_async_action('orderia_poll_orders', [$from, $r['next']], GROUP);

        return true;
    }

    public static function query(int $from, int $page): string
    {
        return http_build_query(
            array_filter(
                [
                    'updated_since' => $from ? gmdate('Y-m-d\TH:i:s\Z', $from) : null,
                    'per_page' => 100,
                    'page' => $page,
                ]
            )
        );
    }

    /** Kunci yang dipadam atau langganan yang tamat menghentikan semua order, jadi admin mesti nampak. */
    public static function health(array $r): void
    {
        $was = Store::get('trouble');
        if (in_array($r['code'], self::LOCKED, true)) {
            $was === $r['error'] || Store::set(['trouble' => $r['error']]);
        } elseif ($r['ok'] && $was) {
            // Langganan yang tamat masih boleh dibaca, jadi satu order dicuba dulu. Bila ia lepas, Orders menghantar yang lain.
            self::resend(self::LOCKED, 1) || Store::set(['trouble' => '']);
        }
    }

    /** @param int[] $codes kosong bermaksud semua @return int bilangan */
    public static function resend(array $codes = [], int $most = 500): int
    {
        $n = 0;
        foreach (Store::failed(500) as $o) {
            if (! $codes || in_array((int) $o->code, $codes, true)) {
                Orders::queue((int) $o->order_id);
                if (++$n >= $most) {
                    break;
                }
            }
        }

        return $n;
    }
}
