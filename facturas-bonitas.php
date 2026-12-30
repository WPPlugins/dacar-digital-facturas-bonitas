<?php
/**
 * Plugin Name: Facturas Bonitas – PDF Invoices for WooCommerce
 * Plugin URI: https://dacardigital.com/facturas-bonitas/
 * Description: Local Free invoices and Bonitas cloud design for WooCommerce. Billing is a separate add-on.
 * Version: 0.5.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Dacar Digital
 * Author URI: https://dacardigital.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dacar-digital-facturas-bonitas
 * Domain Path: /languages
 * Dacar FB Cooperative Bootstrap: 1
 * Dacar FB Base Contract: 1
 */
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }
if (defined('DACAR_FB_BASE_ENTRY_LOADED')) { return; }
define('DACAR_FB_BASE_ENTRY_LOADED', true);

// Legacy Premium owns its complete runtime until that package is updated.
if ((static function (): bool {
    $basename = 'dacar-digital-facturas-bonitas-premium/facturas-bonitas.php';
    $active = in_array($basename, (array) get_option('active_plugins', []), true)
        || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[$basename]));
    $file = WP_PLUGIN_DIR . '/' . $basename;
    if (!$active || !is_readable($file)) { return false; }
    $h = get_file_data($file, ['owner'=>'Dacar FB Runtime Owner', 'billing'=>'Dacar FB Billing Contract']);
    return trim($h['owner']) === '1' && trim($h['billing']) === '';
})()) { return; }

// Activation can happen after the previous owner was loaded in this request.
if (defined('DACAR_FACTURAS_BONITAS_PATH')
    || function_exists(__NAMESPACE__ . '\\fb_is_woocommerce_active')) {
    return;
}
require_once __DIR__ . '/includes/runtime/class-fb-runtime-core.php';
if (!FB_Runtime_Core::configure(plugin_dir_path(__FILE__), plugin_dir_url(__FILE__), 1, '0.5.0')) { return; }
define('DACAR_FB_PUBLIC_CLOUD_RECOVERY', true);
register_activation_hook(__FILE__, static function ($network_wide) {
    FB_Remote_Recovery::activate((bool) $network_wide);
});
add_action('init', static function () {
    load_plugin_textdomain('dacar-digital-facturas-bonitas', false, dirname(plugin_basename(__FILE__)) . '/languages');
}, 0);
add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
add_action('plugins_loaded', [FB_Runtime_Core::class, 'start'], 10);

