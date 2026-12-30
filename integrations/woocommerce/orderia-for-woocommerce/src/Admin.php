<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Halaman WooCommerce, Orderia. */
final class Admin
{
    const CAP = 'manage_woocommerce';

    public static function hooks(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 60);
        add_action('admin_enqueue_scripts', [self::class, 'style']);
        add_action('admin_notices', [self::class, 'notice']);
        add_filter('plugin_action_links_'.plugin_basename(FILE), [self::class, 'link']);
        foreach (['connect', 'disconnect', 'save', 'sync', 'resend'] as $a) {
            add_action(
                'admin_post_orderia_'.$a,
                static function () use ($a) {
                    if (! current_user_can(self::CAP) || ! check_admin_referer('orderia_'.$a)) {
                        wp_die(esc_html__('You cannot do that.', 'orderia-for-woocommerce'), '', ['response' => 403]);
                    }
                    self::say(self::$a());
                }
            );
        }
    }

    public static function menu(): void
    {
        $n = Link::on() ? Store::count('failed') : 0;
        add_submenu_page('woocommerce', 'Orderia', 'Orderia'.($n ? ' <span class="awaiting-mod">'.number_format_i18n($n).'</span>' : ''), self::CAP, 'orderia', [self::class, 'page']);
    }

    public static function link(array $l): array
    {
        return ['<a href="'.esc_url(self::url()).'">'.esc_html__('Settings', 'orderia-for-woocommerce').'</a>'] + $l;
    }

    public static function style(): void
    {
        wp_enqueue_style('orderia-woo', plugins_url('assets/admin.css', FILE), ['dashicons'], VERSION);
    }

    private static function url(): string
    {
        return admin_url('admin.php?page=orderia');
    }

    /** Masalah yang menghentikan semua order patut nampak dari halaman WooCommerce yang lain juga. */
    public static function notice(): void
    {
        $s = get_current_screen();
        if (! $s || ! current_user_can(self::CAP) || strpos($s->id, 'page_orderia') !== false || (strpos($s->id, 'woocommerce') === false && ! in_array($s->id, ['dashboard', 'plugins', 'edit-shop_order'], true))) {
            return;
        }
        $t = '';
        if (Store::get('key') === '') {
            $t = $s->id === 'plugins' ? __('Orderia is not connected yet.', 'orderia-for-woocommerce') : '';
        } elseif (Link::copied()) {
            $t = __('This looks like a copy of your website, so nothing is sent to Orderia.', 'orderia-for-woocommerce');
        } elseif (Store::get('trouble')) {
            $t = __('Orders are not reaching Orderia.', 'orderia-for-woocommerce').' '.Store::get('trouble');
        }
        if ($t) {
            echo '<div class="notice notice-warning"><p>'.esc_html($t).' <a href="'.esc_url(self::url()).'">'.esc_html__('Open Orderia', 'orderia-for-woocommerce').'</a></p></div>';
        }
    }

    /** @param array{0:bool,1:string} $m */
    private static function say(array $m): void
    {
        set_transient('orderia_say_'.get_current_user_id(), $m, 60);
        wp_safe_redirect(self::url());
        exit;
    }

    private static function connect(): array
    {
        $address = sanitize_text_field(wp_unslash($_POST['address'] ?? ''));
        $key = trim(sanitize_text_field(wp_unslash($_POST['key'] ?? '')));
        $no = Link::connect($address, $key);
        if ($no) {
            set_transient('orderia_address_'.get_current_user_id(), $address, 60);

            return [false, $no];
        }

        return [true, __('Connected. New orders now go to Orderia by themselves.', 'orderia-for-woocommerce')];
    }

    private static function disconnect(): array
    {
        Link::disconnect();

        return [true, __('Disconnected. Orders already in Orderia stay there.', 'orderia-for-woocommerce')];
    }

    private static function save(): array
    {
        $was = Store::get('stock');
        $new = [];
        foreach (['complete', 'stock', 'notify'] as $k) {
            $new[$k] = empty($_POST[$k]) ? 0 : 1;
        }
        Store::set($new);
        $new['stock'] && ! $was && Link::on() && Stock::start();

        return [true, __('Saved.', 'orderia-for-woocommerce')];
    }

    private static function sync(): array
    {
        if (! Link::on()) {
            return [false, __('This shop is not connected to Orderia.', 'orderia-for-woocommerce')];
        }
        Stock::start();

        return [true, __('Checking products now. It takes a minute or so.', 'orderia-for-woocommerce')];
    }

    private static function resend(): array
    {
        if (! Link::on()) {
            return [false, __('This shop is not connected to Orderia.', 'orderia-for-woocommerce')];
        }
        $n = Link::resend();

        /* translators: %s: number of orders */
        return [true, sprintf(_n('%s order is being sent again.', '%s orders are being sent again.', $n, 'orderia-for-woocommerce'), number_format_i18n($n))];
    }

    // ---------- paparan ----------

    private static function form(string $a, string $class = ''): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="'.esc_attr($class).'"><input type="hidden" name="action" value="orderia_'.esc_attr($a).'">';
        wp_nonce_field('orderia_'.$a);
    }

    private static function button(string $icon, string $text, string $class = ''): void
    {
        echo '<button class="oia-b '.esc_attr($class).'">'.self::icon($icon).esc_html($text).'</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }

    private static function icon(string $i): string
    {
        return '<span class="dashicons dashicons-'.esc_attr($i).'" aria-hidden="true"></span>';
    }

    public static function page(): void
    {
        $say = get_transient('orderia_say_'.get_current_user_id());
        delete_transient('orderia_say_'.get_current_user_id());
        $on = Link::on();
        echo '<div class="wrap oia"><h1 class="screen-reader-text">Orderia</h1><hr class="wp-header-end">';
        echo '<header class="oia-top"><img src="'.esc_url(plugins_url('assets/logo.svg', FILE)).'" alt="Orderia" height="36">';
        if ($on) {
            echo '<div><strong>'.esc_html(Store::get('shop')).'</strong><span class="oia-st oia-'.(Store::get('trouble') ? 'bad">'.esc_html__('Needs attention', 'orderia-for-woocommerce') : 'good">'.esc_html__('Connected', 'orderia-for-woocommerce')).'</span></div>';
        }
        echo '</header>';
        if (is_array($say)) {
            echo '<p class="oia-say oia-'.($say[0] ? 'good' : 'bad').'" role="'.($say[0] ? 'status' : 'alert').'">'.self::icon($say[0] ? 'yes-alt' : 'warning').'<span>'.esc_html($say[1]).'</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        $on ? self::main() : self::start();
        echo '</div>';
    }

    private static function start(): void
    {
        $copy = Link::copied();
        $was = get_transient('orderia_address_'.get_current_user_id());
        $file = dirname(FILE).'/address.php';
        $set = Store::get('address');
        $old = $was ? $was : ($set ? $set : (is_readable($file) ? (string) include $file : ''));
        if ($copy) {
            echo '<p class="oia-say oia-wait">'.self::icon('admin-page').'<span>'.esc_html__('This looks like a copy of your website, so nothing is sent to Orderia. If you moved the website here for good, connect it again.', 'orderia-for-woocommerce').'</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '<div class="oia-two"><section class="oia-card"><h2>'.esc_html__('Connect your shop', 'orderia-for-woocommerce').'</h2>';
        self::form('connect', 'oia-form');
        echo '<label for="oia-a">'.esc_html__('Orderia address', 'orderia-for-woocommerce').'</label><input id="oia-a" name="address" type="text" inputmode="url" required value="'.esc_attr($old).'" placeholder="https://" autocapitalize="none" spellcheck="false">';
        echo '<label for="oia-k">'.esc_html__('Key', 'orderia-for-woocommerce').'</label><input id="oia-k" name="key" type="password" required placeholder="ord_…" autocomplete="off" spellcheck="false">';
        self::button('admin-links', __('Connect', 'orderia-for-woocommerce'), 'oia-main');
        echo '</form></section><section class="oia-card oia-soft"><h2>'.esc_html__('Get the key', 'orderia-for-woocommerce').'</h2><ol class="oia-steps">';
        foreach ([__('In Orderia, open Settings, then API and webhooks.', 'orderia-for-woocommerce'), __('Press New key and choose Read and make orders.', 'orderia-for-woocommerce'), __('Copy the key and paste it here.', 'orderia-for-woocommerce')] as $s) {
            echo '<li>'.esc_html($s).'</li>';
        }
        echo '</ol><p class="oia-dim">'.esc_html__('Orders are matched by SKU, so each product needs the same SKU in both places.', 'orderia-for-woocommerce').'</p></section></div>';
    }

    private static function main(): void
    {
        if (Store::get('trouble')) {
            echo '<p class="oia-say oia-bad">'.self::icon('warning').'<span>'.esc_html(__('Orders are not reaching Orderia.', 'orderia-for-woocommerce').' '.Store::get('trouble')).'</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        self::numbers();
        self::failed();
        echo '<div class="oia-two">';
        self::settings();
        self::products();
        echo '</div>';
        self::link_card();
    }

    private static function numbers(): void
    {
        $sent = Store::count('sent');
        $wait = Store::count('queued');
        $bad = Store::count('failed');
        echo '<ul class="oia-num">';
        foreach ([['yes-alt', $sent, __('In Orderia', 'orderia-for-woocommerce'), 'good'], ['clock', $wait, __('Sending', 'orderia-for-woocommerce'), $wait ? 'wait' : 'off'], ['warning', $bad, __('Not sent', 'orderia-for-woocommerce'), $bad ? 'bad' : 'off']] as $x) {
            echo '<li><i class="oia-'.esc_attr($x[3]).'">'.self::icon($x[0]).'</i><span><strong>'.esc_html(number_format_i18n($x[1])).'</strong>'.esc_html($x[2]).'</span></li>'; // phpcs:ignore WordPress.Security.EscapeOutput
        }
        echo '</ul>';
    }

    private static function failed(): void
    {
        $all = Store::failed(10);
        if (! $all) {
            return;
        }
        $n = Store::count('failed');
        echo '<section class="oia-card"><div class="oia-head"><h2>'.esc_html__('Orders not sent', 'orderia-for-woocommerce').'</h2>';
        self::form('resend');
        self::button('update', __('Send again', 'orderia-for-woocommerce'));
        echo '</form></div><ul class="oia-list">';
        foreach ($all as $r) {
            $o = wc_get_order($r->order_id);
            if (! $o) {
                continue;
            }
            echo '<li><div><a href="'.esc_url($o->get_edit_order_url()).'">#'.esc_html($o->get_order_number().' '.$o->get_formatted_billing_full_name()).'</a><p>'.esc_html($r->error).'</p></div><span>'.wp_kses_post($o->get_formatted_order_total()).'</span></li>';
        }
        echo '</ul>';
        if ($n > count($all)) {
            /* translators: %s: number of orders */
            echo '<p class="oia-dim">'.esc_html(sprintf(_n('And %s more.', 'And %s more.', $n - count($all), 'orderia-for-woocommerce'), number_format_i18n($n - count($all)))).'</p>';
        }
        echo '</section>';
    }

    private static function settings(): void
    {
        echo '<section class="oia-card"><h2>'.esc_html__('What Orderia does here', 'orderia-for-woocommerce').'</h2>';
        self::form('save', 'oia-set');
        foreach ([
            ['complete', __('Complete orders when they are shipped', 'orderia-for-woocommerce'), __('WooCommerce then emails the buyer with the tracking number.', 'orderia-for-woocommerce')],
            ['stock', __('Use the stock count from Orderia', 'orderia-for-woocommerce'), __('Sales on marketplaces and at the counter lower the stock here too.', 'orderia-for-woocommerce')],
            ['notify', __('Let Orderia message these buyers', 'orderia-for-woocommerce'), __('Its WhatsApp and email messages are sent on top of the WooCommerce emails.', 'orderia-for-woocommerce')],
        ] as $x) {
            echo '<label><input type="checkbox" role="switch" name="'.esc_attr($x[0]).'" value="1"'.checked((bool) Store::get($x[0]), true, false).'><span><strong>'.esc_html($x[1]).'</strong>'.esc_html($x[2]).'</span></label>';
        }
        self::button('saved', __('Save', 'orderia-for-woocommerce'), 'oia-main');
        echo '</form></section>';
    }

    private static function products(): void
    {
        $text = Store::get('sync_text');
        $at = (int) Store::get('synced');
        echo '<section class="oia-card"><div class="oia-head"><h2>'.esc_html__('Products', 'orderia-for-woocommerce').'</h2>';
        self::form('sync');
        self::button('update', __('Check now', 'orderia-for-woocommerce'));
        echo '</form></div>';
        if ($text === 'run') {
            echo '<p class="oia-dim">'.esc_html__('Checking products now. Open this page again in a minute.', 'orderia-for-woocommerce').'</p>';
        } elseif ($text) {
            echo '<p class="oia-why">'.esc_html(__('The last check did not finish.', 'orderia-for-woocommerce').' '.$text).'</p>';
        }
        if ($at) {
            [$n, $some, $all] = Stock::unknown(6);
            /* translators: 1: number of matching products, 2: number of all products */
            echo '<p class="oia-match">'.esc_html(sprintf(__('%1$s of %2$s products match by SKU.', 'orderia-for-woocommerce'), number_format_i18n($all - $n), number_format_i18n($all))).'</p>';
            echo '<progress max="'.(int) max(1, $all).'" value="'.(int) ($all - $n).'" aria-hidden="true"></progress>';
            if ($n) {
                echo '<p class="oia-dim">'.esc_html__('Orders with these products are not sent until the SKU is the same in both places.', 'orderia-for-woocommerce').'</p><ul class="oia-list">';
                foreach ($some as $id) {
                    $p = wc_get_product($id);
                    if ($p) {
                        $edit = get_edit_post_link($p->get_parent_id() ? $p->get_parent_id() : $id);
                        echo '<li><div><a href="'.esc_url((string) $edit).'">'.esc_html(wp_strip_all_tags($p->get_name())).'</a></div><span>'.($p->get_sku() ? '<code>'.esc_html($p->get_sku()).'</code>' : esc_html__('No SKU', 'orderia-for-woocommerce')).'</span></li>';
                    }
                }
                echo '</ul>';
                if ($n > count($some)) {
                    /* translators: %s: number of products */
                    echo '<p class="oia-dim">'.esc_html(sprintf(_n('And %s more.', 'And %s more.', $n - count($some), 'orderia-for-woocommerce'), number_format_i18n($n - count($some)))).'</p>';
                }
            }
        }
        echo '</section>';
    }

    private static function link_card(): void
    {
        $push = Store::get('push') === 'on';
        echo '<section class="oia-card oia-soft oia-link"><div><strong>'.esc_html(preg_replace('#^https?://#', '', Store::get('address'))).'</strong><p>'
            .esc_html($push ? __('Tracking numbers and stock arrive within a minute or so.', 'orderia-for-woocommerce') : __('Tracking numbers and stock are checked every 15 minutes.', 'orderia-for-woocommerce')).'</p></div><details><summary>'.self::icon('editor-unlink').esc_html__('Disconnect', 'orderia-for-woocommerce').'</summary><div>'; // phpcs:ignore WordPress.Security.EscapeOutput
        echo '<p>'.esc_html__('New orders stop going to Orderia, and stock is no longer updated.', 'orderia-for-woocommerce').'</p>';
        self::form('disconnect');
        self::button('editor-unlink', __('Disconnect now', 'orderia-for-woocommerce'), 'oia-no-b');
        echo '</form></div></details></section>';
    }
}
