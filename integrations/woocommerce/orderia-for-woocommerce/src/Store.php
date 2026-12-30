<?php

namespace Orderia\Woo;

defined('ABSPATH') || exit;

/** Tetapan dan dua jadual kecil: keadaan setiap order, dan SKU yang ada di Orderia. */
final class Store
{
    const SCHEMA = '1';

    const DEFAULTS = [
        'address' => '',
        'key' => '',
        'shop' => '',
        'home' => '',
        'mark' => '',
        'since' => 0,
        'secret' => '',
        'push' => '',
        'complete' => 1,
        'stock' => 1,
        'notify' => 0,
        'polled' => 0,
        'trouble' => '',
        'synced' => 0,
        'sync_text' => '',
    ];

    public static function get(string $k)
    {
        return array_merge(self::DEFAULTS, (array) get_option('orderia_woo', []))[$k];
    }

    public static function set(array $new): void
    {
        wp_cache_delete('orderia_woo', 'options');
        update_option('orderia_woo', array_merge(self::DEFAULTS, (array) get_option('orderia_woo', []), $new), false);
    }

    public static function install(): void
    {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta(
            "CREATE TABLE {$wpdb->prefix}orderia_orders (
			order_id bigint(20) unsigned NOT NULL,
			state varchar(10) NOT NULL DEFAULT 'queued',
			number bigint(20) unsigned DEFAULT NULL,
			pay varchar(10) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			courier varchar(80) NOT NULL DEFAULT '',
			tracking varchar(100) NOT NULL DEFAULT '',
			page varchar(500) NOT NULL DEFAULT '',
			code smallint(5) unsigned NOT NULL DEFAULT 0,
			error text NULL,
			remote_at bigint(20) unsigned NOT NULL DEFAULT 0,
			changed_at bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (order_id),
			KEY state (state)
			) $c;"
        );
        dbDelta(
            "CREATE TABLE {$wpdb->prefix}orderia_products (
			sku varchar(100) NOT NULL,
			seen bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (sku)
			) $c;"
        );
        update_option('orderia_woo_schema', self::SCHEMA);
    }

    public static function upgrade(): void
    {
        if (get_option('orderia_woo_schema') !== self::SCHEMA) {
            self::install();
        }
    }

    /** @return object|null */
    public static function order(int $id)
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}orderia_orders WHERE order_id = %d", $id));
    }

    public static function save(int $id, array $new): void
    {
        global $wpdb;
        $new['changed_at'] = time();
        if (self::order($id)) {
            $wpdb->update($wpdb->prefix.'orderia_orders', $new, ['order_id' => $id]);

            return;
        }
        // Dua permintaan boleh sampai serentak, jadi baris kedua mengemas kini baris pertama.
        $hide = $wpdb->suppress_errors(true);
        $ok = $wpdb->insert($wpdb->prefix.'orderia_orders', ['order_id' => $id] + $new);
        $wpdb->suppress_errors($hide);
        $ok || $wpdb->update($wpdb->prefix.'orderia_orders', $new, ['order_id' => $id]);
    }

    /** @return object[] */
    public static function failed(int $limit = 20): array
    {
        global $wpdb;

        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}orderia_orders WHERE state = 'failed' ORDER BY order_id DESC LIMIT %d", $limit));
    }

    public static function count(string $state): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}orderia_orders WHERE state = %s", $state));
    }

    /** Order yang Orderia belum tahu, jadi stok yang dihantar Orderia belum menolaknya. @return int[] */
    public static function waiting(): array
    {
        global $wpdb;

        return array_map('intval', $wpdb->get_col("SELECT order_id FROM {$wpdb->prefix}orderia_orders WHERE state IN ('queued','failed') ORDER BY order_id DESC LIMIT 300"));
    }

    /** @return int[] */
    public static function stuck(): array
    {
        global $wpdb;

        return array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT order_id FROM {$wpdb->prefix}orderia_orders WHERE state = 'queued' AND changed_at < %d LIMIT 200", time() - 60)));
    }

    public static function log(string $text, string $level = 'info'): void
    {
        wc_get_logger()->log($level, $text, ['source' => 'orderia']);
    }
}
