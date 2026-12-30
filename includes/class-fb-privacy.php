<?php
/**
 * Privacy-policy guidance for site owners.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Privacy
{
    public static function init(): void
    {
        add_action('admin_init', [self::class, 'register_policy_content']);
    }

    public static function register_policy_content(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $content = '<p>' . esc_html_x('When the store uses Facturas Bonitas in local mode without a connection, WooCommerce order data is processed within this WordPress installation to generate PDFs.', 'plugin interface', 'dacar-digital-facturas-bonitas') . '</p>';
        $content .= '<p>' . esc_html_x('If you authorise the optional Bonitas cloud connection, DACAR Digital uses your account, store URL and technical installation identifiers to connect the store. Cloud design and PDF services use the relevant visual settings, uploaded assets, and the issuer, order and recipient data needed for the action you request or configure. Where numbering has been transferred to DACAR Digital, new Minimal PDFs also require the service to assign a number.', 'plugin interface', 'dacar-digital-facturas-bonitas') . '</p>';
        $content .= '<p>' . esc_html_x('PDFs and their references are kept with the order. The plugin retains local documents, settings, numbering and connection data when you uninstall it, so they are available if you reinstall. Use the disconnection action to remove the local credentials after the service confirms it. You can still download PDFs already stored on this site.', 'plugin interface', 'dacar-digital-facturas-bonitas') . '</p>';
        $content .= '<p>' . sprintf(
            /* translators: %s: DACAR Digital privacy policy URL. */
            wp_kses_post(_x('See the <a href="%s" target="_blank" rel="noopener noreferrer">DACAR Digital privacy policy</a> and adapt this text to your business obligations and retention periods.', 'plugin interface', 'dacar-digital-facturas-bonitas')),
            esc_url('https://dacardigital.com/politica-privacidad/')
        ) . '</p>';

        wp_add_privacy_policy_content(
            _x('Facturas Bonitas', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            wp_kses_post($content)
        );
    }
}
