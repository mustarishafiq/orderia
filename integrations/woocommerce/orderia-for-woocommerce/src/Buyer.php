<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Nombor tracking untuk pembeli, dalam akaun dan dalam email WooCommerce. */
final class Buyer
{
    public static function hooks(): void
    {
        add_action('woocommerce_order_details_before_order_table', [self::class, 'page']);
        add_action('woocommerce_email_before_order_table', [self::class, 'mail'], 5, 4);
    }

    /** @return object|null */
    private static function parcel($order)
    {
        $row = $order instanceof \WC_Order ? Store::order($order->get_id()) : null;

        return $row && $row->state === 'sent' && $row->tracking !== '' && in_array($row->status, ['packed', 'shipped', 'delivered'], true) ? $row : null;
    }

    public static function page($order): void
    {
        $r = self::parcel($order);
        if (! $r) {
            return;
        }
        echo '<section class="woocommerce-orderia-parcel"><h2 class="woocommerce-column__title">'.esc_html__('Your parcel', 'orderia-for-woocommerce').'</h2><p>'
            .esc_html($r->courier).', <strong>'.esc_html($r->tracking).'</strong>';
        if ($r->page) {
            echo ' <a href="'.esc_url($r->page).'" target="_blank" rel="noopener">'.esc_html__('Follow the parcel', 'orderia-for-woocommerce').'</a>';
        }
        echo '</p></section>';
    }

    public static function mail($order, $admin, $plain = false, $email = null): void
    {
        $r = $admin ? null : self::parcel($order);
        if (! $r || ($email && ! in_array($email->id, ['customer_completed_order', 'customer_invoice', 'customer_note'], true))) {
            return;
        }
        if ($plain) {
            echo esc_html(__('Your parcel', 'orderia-for-woocommerce').': '.$r->courier.', '.$r->tracking)."\n".($r->page ? esc_url_raw($r->page)."\n" : '')."\n";

            return;
        }
        echo '<p><strong>'.esc_html__('Your parcel', 'orderia-for-woocommerce').'</strong><br>'.esc_html($r->courier).', '.esc_html($r->tracking);
        if ($r->page) {
            echo '<br><a href="'.esc_url($r->page).'">'.esc_html__('Follow the parcel', 'orderia-for-woocommerce').'</a>';
        }
        echo '</p>';
    }
}
