<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Berita daripada Orderia, sama ada melalui webhook atau semakan berkala. */
final class Incoming
{
    public static function hooks(): void
    {
        add_action(
            'rest_api_init',
            static function () {
                register_rest_route(
                    'orderia/v1',
                    '/webhook',
                    [
                        'methods' => 'POST',
                        'callback' => [self::class, 'webhook'],
                        // Pengirim disahkan dengan tandatangan, bukan akaun WordPress.
                        'permission_callback' => '__return_true',
                    ]
                );
            }
        );
    }

    public static function webhook(\WP_REST_Request $q): \WP_REST_Response
    {
        if (! Link::on() || ! self::signed((string) $q->get_header('orderia-signature'), $q->get_body())) {
            return new \WP_REST_Response(['message' => 'Bad signature.'], 401);
        }
        $b = json_decode($q->get_body(), true);
        $d = is_array($b['data'] ?? null) ? $b['data'] : [];
        $e = (string) ($b['event'] ?? '');
        if (strpos($e, 'order.') === 0) {
            self::order($d);
        } elseif ($e === 'stock.changed' && isset($d['sku'], $d['available'])) {
            Stock::apply([$d]);
        }

        return new \WP_REST_Response(['ok' => true]);
    }

    public static function signed(string $head, string $body): bool
    {
        $secret = Store::get('secret');
        parse_str(strtr($head, ',', '&'), $s);
        $t = is_string($s['t'] ?? null) ? $s['t'] : '';
        $v = is_string($s['v1'] ?? null) ? $s['v1'] : '';

        return $secret && hash_equals(hash_hmac('sha256', $t.'.'.$body, $secret), $v) && abs(time() - (int) $t) <= 300;
    }

    /** Keadaan semasa order di Orderia. Selamat dipanggil berulang kali dan tak ikut turutan. */
    public static function order(array $d): void
    {
        global $wpdb;
        $id = Orders::id((string) ($d['reference'] ?? ''));
        if (! $id) {
            return;
        }
        // Dua berita tentang order yang sama boleh sampai serentak. Tanpa kunci ni, pembeli dapat email dua kali.
        $lock = 'orderia_'.md5(DB_NAME.$wpdb->prefix.$id);
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock));
        try {
            self::apply($id, $d);
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function apply(int $id, array $d): void
    {
        $row = Store::order($id);
        $at = (int) strtotime((string) ($d['updated_at'] ?? ''));
        if (! $row || $row->state !== 'sent' || (int) $row->number !== (int) $d['number'] || $at < (int) $row->remote_at) {
            return;
        }
        $order = wc_get_order($id);
        if (! $order) {
            return;
        }
        $new = [
            'status' => (string) $d['status'],
            'courier' => mb_substr((string) $d['courier_name'], 0, 80),
            'tracking' => mb_substr((string) $d['tracking'], 0, 100),
            'page' => esc_url_raw((string) ($d['buyer_page'] ?? ''), ['https', 'http']),
            // payment ialah cara bayar. Yang menentukan dah dibayar ialah paid_at.
            'pay' => ! empty($d['paid_at']) && $d['payment'] !== 'cod' ? 'paid' : (string) $d['payment'],
            'remote_at' => $at,
        ];
        Store::save($id, $new);
        // Webhook dan semakan berkala boleh membawa berita yang sama.
        if ($row->status === $new['status'] && $row->tracking === $new['tracking'] && $row->pay === $new['pay']) {
            return;
        }
        $was = Orders::$quiet;
        Orders::$quiet = true;
        try {
            self::follow($order, $row, $new);
        } finally {
            Orders::$quiet = $was;
        }
    }

    private static function follow(\WC_Order $order, object $old, array $new): void
    {
        $s = $new['status'];
        if ($old->pay === 'bank' && $new['pay'] === 'paid' && $order->has_status('on-hold')) {
            $order->add_order_note(__('Payment confirmed in Orderia.', 'orderia-for-woocommerce'));
            $order->payment_complete();
        }
        if ($new['tracking'] && $new['tracking'] !== $old->tracking && in_array($s, ['packed', 'shipped', 'delivered'], true)) {
            /* translators: 1: courier name, 2: tracking number */
            $order->add_order_note(sprintf(__('%1$s, tracking number %2$s.', 'orderia-for-woocommerce'), $new['courier'], $new['tracking']));
        }
        if ($s === $old->status) {
            return;
        }
        if (in_array($s, ['shipped', 'delivered'], true) && Store::get('complete') && $order->has_status(['processing', 'on-hold'])) {
            $order->update_status('completed', __('Shipped from Orderia.', 'orderia-for-woocommerce'));
        } elseif ($s === 'cancelled' && $order->has_status(['pending', 'processing', 'on-hold'])) {
            $order->update_status('cancelled', __('Cancelled in Orderia.', 'orderia-for-woocommerce'));
        } elseif ($s === 'returned') {
            $order->add_order_note(__('The parcel came back to the shop. Refund the buyer here if you need to.', 'orderia-for-woocommerce'));
        }
    }
}
