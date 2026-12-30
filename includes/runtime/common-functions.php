<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

if (!function_exists(__NAMESPACE__ . '\\fb_is_woocommerce_active')) {
    function fb_is_woocommerce_active() {
        if (class_exists('WooCommerce') || defined('WC_VERSION')) {
            return true;
        }

        $active = (array) get_option('active_plugins', []);

        if (in_array('woocommerce/woocommerce.php', $active, true)) {
            return true;
        }

        if (is_multisite()) {
            $sitewide = (array) get_site_option('active_sitewide_plugins', []);
            if (isset($sitewide['woocommerce/woocommerce.php'])) {
                return true;
            }
        }

        return false;
    }
}

