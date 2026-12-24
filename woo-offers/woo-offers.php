<?php
/**
 * Plugin Name: Woo Offers – Προσφορές PDF
 * Description: Δημιουργία προσφορών σε PDF από τα προϊόντα του WooCommerce, σε δική της εφαρμογή με σύνδεση OTP, Turnstile και honeypot.
 * Version: 1.2.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * License: GPL-2.0-only
 * Text Domain: woo-offers
 */
namespace WooOffers;

defined('ABSPATH') || exit;

const VERSION = '1.2.0';
const DB_VERSION = '3';
define('WOO_OFFERS_FILE', __FILE__);
define('WOO_OFFERS_DIR', plugin_dir_path(__FILE__));

/** Classes load only when used, so ordinary shop pages carry almost no cost. */
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, __NAMESPACE__ . '\\', 10) === 0) {
        $file = WOO_OFFERS_DIR . 'includes/' . strtolower(substr($class, 10)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

register_activation_hook(__FILE__, [Install::class, 'run']);

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', WOO_OFFERS_FILE, true);
    }
});

// The app answers on its own address, before the theme is involved.
add_action('wp_loaded', static function (): void {
    if (App::is_request()) {
        App::run();
    }
}, 20);

if (is_admin()) {
    add_action('admin_menu', [Admin::class, 'menu'], 60);
    add_action('admin_init', [Admin::class, 'init']);
    add_filter('plugin_action_links_' . plugin_basename(__FILE__), [Admin::class, 'links']);
}
