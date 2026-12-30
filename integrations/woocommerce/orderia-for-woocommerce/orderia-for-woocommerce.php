<?php

/**
 * Plugin Name: Orderia for WooCommerce
 * Description: Sends WooCommerce orders to Orderia, brings back tracking numbers and keeps stock the same in both places.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * Author: Orderia
 * Text Domain: orderia-for-woocommerce
 * Domain Path: /languages
 * Update URI: false
 */

namespace Orderia\Woo;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined('ABSPATH') || exit;

const VERSION = '1.0.0';
const FILE = __FILE__;
const GROUP = 'orderia';

foreach (['Store', 'Api', 'Orders', 'Stock', 'Incoming', 'Link', 'Buyer', 'OrderScreen', 'Admin'] as $orderia_part) {
    require_once __DIR__.'/src/'.$orderia_part.'.php';
}

register_activation_hook(__FILE__, [Store::class, 'install']);
register_deactivation_hook(__FILE__, [Link::class, 'sleep']);

add_action(
    'before_woocommerce_init',
    static function () {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
            FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
        }
    }
);

add_action(
    'init',
    static function () {
        load_plugin_textdomain('orderia-for-woocommerce', false, dirname(plugin_basename(__FILE__)).'/languages');
    }
);

add_action(
    'plugins_loaded',
    static function () {
        if (! class_exists('WooCommerce')) {
            return;
        }
        Store::upgrade();
        Link::hooks();
        Orders::hooks();
        Stock::hooks();
        Incoming::hooks();
        Buyer::hooks();
        if (is_admin()) {
            OrderScreen::hooks();
            Admin::hooks();
        }
    }
);
