<?php
/**
 * Plugin Name: doit.id untuk WooCommerce
 * Plugin URI: https://doit.id/docs/#woocommerce
 * Description: Terima QRIS, Virtual Account, dan transfer bank lewat doit.id. Pelanggan diarahkan ke halaman bayar doit.id; pesanan lunas otomatis lewat webhook.
 * Version: 1.0.0
 * Author: doit.id (PT Cloud Hosting Indonesia)
 * Author URI: https://doit.id
 * Text Domain: doit-woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) {
    exit;
}

define('DOIT_WC_VERSION', '1.0.0');
define('DOIT_WC_DIR', plugin_dir_path(__FILE__));
define('DOIT_WC_URL', plugin_dir_url(__FILE__));

// HPOS (tabel pesanan baru) dan Checkout Blocks: keduanya didukung, jadi
// WooCommerce tidak menampilkan peringatan "plugin tidak kompatibel".
add_action('before_woocommerce_init', function () {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }
    require_once DOIT_WC_DIR . 'includes/class-wc-gateway-doit.php';
    add_filter('woocommerce_payment_gateways', function ($gateways) {
        $gateways[] = 'WC_Gateway_Doit';
        return $gateways;
    });
});

// Checkout Blocks (bawaan WooCommerce 8.3+): metode ini harus didaftarkan
// terpisah dari gateway klasik, kalau tidak ia tidak muncul di checkout baru.
add_action('woocommerce_blocks_loaded', function () {
    if (!class_exists('Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
        return;
    }
    require_once DOIT_WC_DIR . 'includes/class-wc-doit-blocks.php';
    add_action('woocommerce_blocks_payment_method_type_registration', function ($registry) {
        $registry->register(new WC_Doit_Blocks());
    });
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('admin.php?page=wc-settings&tab=checkout&section=doit');
    array_unshift($links, '<a href="' . esc_url($url) . '">Pengaturan</a>');
    return $links;
});
