<?php
/**
 * Plugin Name: Facturas Bonitas – PDF Invoices for WooCommerce
 * Plugin URI: https://dacardigital.com/facturas-bonitas/
 * Description: Create beautiful PDF invoices and courtesy receipts for WooCommerce, with local generation, email attachments and eight supported locales.
 * Version: 0.4.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Dacar Digital
 * Author URI: https://dacardigital.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dacar-digital-facturas-bonitas
 * Domain Path: /languages/ui
 * Dacar FB Cooperative Bootstrap: 1
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

// La decisión de standby debe preceder a constantes, autoload y hooks. El eco
// no basta aquí: si Free entra primero, WordPress aún no ha incluido Premium.
$dacar_fb_free_standby = (static function () {
    $premium_plugin = 'dacar-digital-facturas-bonitas-premium/facturas-bonitas.php';
    $site_plugins = (array) get_option('active_plugins', []);
    $network_plugins = is_multisite()
        ? (array) get_site_option('active_sitewide_plugins', [])
        : [];
    $premium_active = in_array($premium_plugin, $site_plugins, true)
        || isset($network_plugins[$premium_plugin]);

    if (!$premium_active || !defined('WP_PLUGIN_DIR') || !function_exists('get_file_data')) {
        return false;
    }

    $premium_main = WP_PLUGIN_DIR . '/' . $premium_plugin;
    if (!is_readable($premium_main)) {
        return false;
    }

    $headers = get_file_data(
        $premium_main,
        ['runtime_owner' => 'Dacar FB Runtime Owner'],
        'plugin'
    );

    return isset($headers['runtime_owner'])
        && '1' === trim((string) $headers['runtime_owner']);
})();

if ($dacar_fb_free_standby) {
    unset($dacar_fb_free_standby);
    return;
}

unset($dacar_fb_free_standby);

// Sonda pasiva: detectar el archivo principal Premium sin cambiar el arranque Free.
function fb_free_probe_premium_entry() {
    $responder = __NAMESPACE__ . '\\fb_premium_entry_probe_echo';
    if (!function_exists($responder)) {
        return false;
    }

    try {
        return 'dacar-fb-premium-entry/v1' === $responder('dacar-fb-free-probe/v1');
    } catch (\Throwable $error) {
        return false;
    }
}

add_action('plugins_loaded', function () {
    $GLOBALS['dacar_fb_premium_entry_detected'] = fb_free_probe_premium_entry();
}, 0);

add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

define('DACAR_FACTURAS_BONITAS_PATH', plugin_dir_path(__FILE__));
define('DACAR_FACTURAS_BONITAS_URL', plugin_dir_url(__FILE__));
define('DACAR_FACTURAS_BONITAS_VERSION', '0.4.1');
// Register the bundled UI path after WordPress has established the locale.
// The certified document catalog reads its own MO files independently.
add_action('init', function () {
    load_plugin_textdomain(
        'dacar-digital-facturas-bonitas',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages/ui'
    );
}, 0);


if (!function_exists(__NAMESPACE__ . '\\fb_is_woocommerce_active')) {
    function fb_is_woocommerce_active() {
        if (class_exists('WooCommerce') || defined('WC_VERSION')) {
            return true;
        }

        $active = (array) get_option('active_plugins', []);
        $active = apply_filters('active_plugins', $active);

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

spl_autoload_register(function ($class) {
    $prefix = 'DacarDigital\\FacturasBonitas\\';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relative = strtolower(str_replace([$prefix, '\\'], ['', '/'], $class));
    $relative = str_replace('_', '-', $relative);

    $paths = [
        'includes/class-' . $relative . '.php',
        'includes/numbering/class-' . $relative . '.php',
        'includes/numbering-local/class-' . $relative . '.php',
        'includes/numbering-free/class-' . $relative . '.php',
        'includes/documents/class-' . $relative . '.php',
        'includes/i18n/class-' . $relative . '.php',
        'includes/pdf-output/class-' . $relative . '.php',
        'includes/bonitas/class-' . $relative . '.php',
        'includes/bonitas/context/class-' . $relative . '.php',
        'includes/bonitas/preview/class-' . $relative . '.php',
        'includes/bonitas/features/class-' . $relative . '.php',
        'includes/bonitas/settings/class-' . $relative . '.php',
    ];

    foreach ($paths as $path) {
        $file = DACAR_FACTURAS_BONITAS_PATH . $path;
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

add_action('plugins_loaded', function () {
    $require = function ($relative) {
        $path = DACAR_FACTURAS_BONITAS_PATH . $relative;
        if (file_exists($path)) {
            require_once $path;
        } elseif (class_exists('DacarDigital\\FacturasBonitas\\FB_Logger')) {
            \DacarDigital\FacturasBonitas\FB_Logger::log('ERROR', 'autoload_missing', [
                'template_slug' => basename((string) $relative),
                'error_code' => 'autoload_missing',
            ]);
        }
    };

    $require('includes/class-fb-logger.php');
    $require('includes/providers/interface-fb-document-provider.php');
    $require('includes/providers/interface-fb-document-provider-selector.php');
    $require('includes/providers/interface-fb-visual-provider.php');
    $require('includes/providers/interface-fb-visual-provider-selector.php');
    $require('includes/providers/interface-fb-support-admin-provider.php');
    $require('includes/providers/class-fb-provider-contract.php');
    $require('includes/providers/class-fb-provider-registry.php');
    $require('includes/providers/class-fb-free-document-provider.php');
    $require('includes/providers/class-fb-document-operation-binding.php');
    $require('includes/providers/class-fb-document-output-facade.php');
    $require('includes/providers/class-fb-free-visual-provider.php');
    $require('includes/providers/class-fb-provider-coordinator.php');
    $require('includes/class-fb-local-storage-migration.php');
    $require('includes/class-fb-privacy.php');
    $require('includes/class-fb-capability-contract.php');
    $require('includes/class-fb-capabilities.php');
    $require('includes/class-fb-plan.php');
    $require('includes/numbering/class-fb-numbering-series.php');
    $require('includes/class-fb-settings.php');
    $require('includes/class-fb-templates.php');
    $require('includes/class-fb-order-meta.php');
    $require('includes/class-fb-order-meta-migration.php');
    $require('includes/class-fb-woo-order-context.php');
    $require('includes/class-fb-wc-document-adapter.php');
    $require('includes/class-fb-payload.php');
    $require('includes/class-fb-payload-wc.php');
    $require('includes/class-fb-payload-view.php');
    $require('includes/class-fb-render-switch.php');
    $require('includes/class-fb-builder.php');
    $require('includes/class-fb-renderer.php');
    $require('includes/class-fb-pdf.php');
    $require('includes/class-fb-storage.php');
    $require('includes/class-fb-invoice.php');
    $require('includes/class-fb-orchestrator.php');
    $require('includes/class-fb-integrations-wc.php');
    $require('includes/numbering/class-fb-document-number-normalizer.php');
    $require('includes/bonitas/settings/class-fb-bonitas-capabilities.php');
    $require('includes/bonitas/settings/class-fb-bonitas-settings.php');
    $require('includes/bonitas/features/class-fb-bonitas-feature-logo.php');
    $require('includes/bonitas/features/class-fb-bonitas-feature-colors.php');
    $require('includes/bonitas/features/class-fb-bonitas-feature-watermark.php');
    $require('includes/bonitas/features/class-fb-bonitas-feature-typography.php');
    $require('includes/bonitas/features/class-fb-bonitas-feature-footer.php');
    $require('includes/bonitas/features/class-fb-bonitas-features.php');
    $require('includes/bonitas/context/class-fb-bonitas-context.php');
    $require('includes/bonitas/preview/class-fb-bonitas-preview-context.php');
    $require('includes/bonitas/preview/class-fb-bonitas-preview-renderer.php');
    $require('includes/bonitas/class-fb-bonitas.php');
    $require('includes/pdf-output/class-fb-pdf-output-locator.php');
    $require('includes/pdf-output/class-fb-pdf-print.php');
    $require('includes/pdf-output/class-fb-pdf-email-attachments.php');
    $require('includes/pdf-output/class-fb-pdf-my-account.php');
    $require('includes/pdf-output/class-fb-courtesy-output-locator.php');

    if (
        !class_exists(FB_Provider_Coordinator::class)
        || !FB_Provider_Coordinator::register_free_defaults()
    ) {
        if (class_exists(FB_Logger::class)) {
            FB_Logger::log('ERROR', 'free_provider_registration_failed', [
                'error_code' => 'free_provider_registration_failed',
            ]);
        }
        return;
    }

    if (
        class_exists(FB_Local_Storage_Migration::class)
        && !FB_Local_Storage_Migration::run()
    ) {
        if (class_exists(FB_Logger::class)) {
            FB_Logger::log('ERROR', 'local_storage_migration_blocked', [
                'error_code' => 'local_storage_migration_blocked',
            ]);
        }
        return;
    }

    if (is_admin()) {
        if (class_exists(FB_Privacy::class)) {
            FB_Privacy::init();
        }
        $require('admin/class-fb-admin.php');
        if (class_exists(FB_Admin::class)) {
            FB_Admin::init();
        }
    }

    if (!fb_is_woocommerce_active()) {
        if (is_admin()) {
            add_action('admin_notices', function () {
                echo '<div class="notice notice-error"><p>' .
                    esc_html__('WooCommerce is inactive. Facturas Bonitas remains loaded in its limited local mode.', 'dacar-digital-facturas-bonitas') .
                    '</p></div>';
            });
        }
        return;
    }

    if (class_exists(FB_Order_Meta_Migration::class)) {
        FB_Order_Meta_Migration::init();
    }

    if (class_exists('DacarDigital\\FacturasBonitas\\FB_Integrations_WC')) {
        \DacarDigital\FacturasBonitas\FB_Integrations_WC::init();
    }

    if (class_exists('DacarDigital\\FacturasBonitas\\FB_PDF_Print')) {
        \DacarDigital\FacturasBonitas\FB_PDF_Print::init();
    }
    if (class_exists('DacarDigital\\FacturasBonitas\\FB_PDF_Email_Attachments')) {
        \DacarDigital\FacturasBonitas\FB_PDF_Email_Attachments::init();
    }
    if (class_exists('DacarDigital\\FacturasBonitas\\FB_PDF_My_Account')) {
        \DacarDigital\FacturasBonitas\FB_PDF_My_Account::init();
    }
});
