<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;
if (function_exists('as_unschedule_all_actions')) {
    foreach (['send', 'paid', 'cancel', 'stock', 'poll', 'daily'] as $orderia_task) {
        as_unschedule_all_actions('orderia_'.$orderia_task);
    }
}
delete_option('orderia_woo');
delete_option('orderia_woo_schema');
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}orderia_orders, {$wpdb->prefix}orderia_products");
