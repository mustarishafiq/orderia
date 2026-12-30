<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Keadaan order di Orderia, dalam senarai order dan dalam halaman setiap order. */
final class OrderScreen
{
    public static function hooks(): void
    {
        foreach (['woocommerce_page_wc-orders', 'edit-shop_order'] as $s) {
            add_filter("manage_{$s}_columns", [self::class, 'columns'], 20);
        }
        add_action('manage_woocommerce_page_wc-orders_custom_column', [self::class, 'cell'], 10, 2);
        add_action('manage_shop_order_posts_custom_column', [self::class, 'cell'], 10, 2);
        add_action('add_meta_boxes', [self::class, 'box']);
        add_action('admin_post_orderia_one', [self::class, 'one']);
    }

    /** @return array{0:string,1:string} tulisan dan warna */
    public static function stage(?object $r): array
    {
        if (! $r || $r->state === 'skip') {
            return [__('Not in Orderia', 'orderia-for-woocommerce'), 'off'];
        }
        if ($r->state === 'failed') {
            return [__('Not sent', 'orderia-for-woocommerce'), 'bad'];
        }
        if ($r->state === 'queued') {
            return [__('Sending', 'orderia-for-woocommerce'), 'wait'];
        }
        $all = [
            'new' => [__('New', 'orderia-for-woocommerce'), 'new'],
            'processing' => [__('Processing', 'orderia-for-woocommerce'), 'wait'],
            'packed' => [__('Packed', 'orderia-for-woocommerce'), 'pack'],
            'shipped' => [__('Shipped', 'orderia-for-woocommerce'), 'good'],
            'delivered' => [__('Delivered', 'orderia-for-woocommerce'), 'good'],
            'cancelled' => [__('Cancelled', 'orderia-for-woocommerce'), 'off'],
            'returned' => [__('Returned', 'orderia-for-woocommerce'), 'bad'],
        ];

        return $all[$r->status] ?? [$r->status, 'off'];
    }

    public static function columns(array $c): array
    {
        $new = [];
        foreach ($c as $k => $v) {
            $new[$k] = $v;
            if ($k === 'order_status') {
                $new['orderia'] = 'Orderia';
            }
        }

        return $new + ['orderia' => 'Orderia'];
    }

    public static function cell($column, $order): void
    {
        if ($column !== 'orderia') {
            return;
        }
        $r = Store::order($order instanceof \WC_Order ? $order->get_id() : (int) $order);
        if (! $r || $r->state === 'skip') {
            echo '<span aria-hidden="true">–</span><span class="screen-reader-text">'.esc_html__('Not in Orderia', 'orderia-for-woocommerce').'</span>';

            return;
        }
        [$t, $w] = self::stage($r);
        echo '<span class="oia-st oia-'.esc_attr($w).'"'.($r->error ? ' title="'.esc_attr($r->error).'"' : '').'>'.esc_html($t).'</span>';
        echo $r->number ? '<span class="oia-no">#'.(int) $r->number.'</span>' : '';
    }

    public static function box(): void
    {
        $screen = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
        add_meta_box('orderia', 'Orderia', [self::class, 'show'], $screen, 'side', 'high');
    }

    public static function show($thing): void
    {
        $order = $thing instanceof \WC_Order ? $thing : wc_get_order($thing->ID);
        if (! $order) {
            return;
        }
        $r = Store::order($order->get_id());
        [$t, $w] = self::stage($r);
        echo '<div class="oia-box"><p><span class="oia-st oia-'.esc_attr($w).'">'.esc_html($t).'</span>';
        if ($r && $r->number) {
            $url = Store::get('address').'/orders?'.http_build_query(
                [
                    'tab' => 'all',
                    'search' => (int) $r->number,
                ]
            );
            echo '<a href="'.esc_url($url).'" target="_blank" rel="noopener">#'.(int) $r->number.'<span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
        }
        echo '</p>';
        if ($r && $r->tracking) {
            echo '<p>'.esc_html($r->courier).'<br><code>'.esc_html($r->tracking).'</code></p>';
        }
        if ($r && $r->error) {
            echo '<p class="oia-why">'.esc_html($r->error).'</p>';
        }
        if (Link::on() && (! $r || $r->state !== 'sent') && $order->has_status(['processing', 'on-hold', 'completed'])) {
            $url = wp_nonce_url(admin_url('admin-post.php?action=orderia_one&order='.$order->get_id()), 'orderia_one_'.$order->get_id());
            echo '<a class="button oia-send" href="'.esc_url($url).'"><span class="dashicons dashicons-upload" aria-hidden="true"></span>'.esc_html($r && $r->state !== 'skip' ? __('Send again', 'orderia-for-woocommerce') : __('Send to Orderia', 'orderia-for-woocommerce')).'</a>';
        } elseif (! $r) {
            echo '<p class="oia-dim">'.esc_html__('Orders are sent once they are paid, or placed with cash on delivery or bank transfer.', 'orderia-for-woocommerce').'</p>';
        }
        echo '</div>';
    }

    /** Hantar satu order sekarang, supaya sebabnya terus nampak kalau tak lepas. */
    public static function one(): void
    {
        $id = absint($_GET['order'] ?? 0);
        $order = wc_get_order($id);
        if (! $order || ! current_user_can('edit_shop_order', $id) || ! check_admin_referer('orderia_one_'.$id)) {
            wp_die(esc_html__('You cannot do that.', 'orderia-for-woocommerce'), '', ['response' => 403]);
        }
        $r = Store::order($id);
        if (Link::on() && (! $r || $r->state !== 'sent')) {
            Orders::queue($id);
            Orders::send($id);
        }
        wp_safe_redirect(wp_get_referer() ? wp_get_referer() : $order->get_edit_order_url());
        exit;
    }
}
