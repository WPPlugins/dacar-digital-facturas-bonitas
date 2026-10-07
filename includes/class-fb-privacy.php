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

        $content = '<p>' . esc_html__('Facturas Bonitas uses WooCommerce order data locally to generate simplified invoices and courtesy receipts in PDF format. This Free plugin does not transmit that data to DACAR Digital.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . esc_html__('PDFs and their references are stored locally and linked to the order so they can be viewed, downloaded, printed and sent as attachments when applicable.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . esc_html__('Customer data belongs to the WooCommerce order and is subject to the privacy tools and retention periods configured in WooCommerce. Uninstalling preserves documents, numbering, references and settings to prevent accidental loss of document information.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . sprintf(
            /* translators: %s: WooCommerce privacy settings URL. */
            wp_kses_post(__('Review the <a href="%s">WooCommerce privacy settings</a> and adapt this text to your store\'s obligations and retention periods.', 'dacar-digital-facturas-bonitas')),
            esc_url(admin_url('admin.php?page=wc-settings&tab=account'))
        ) . '</p>';

        wp_add_privacy_policy_content(
            __('Facturas Bonitas', 'dacar-digital-facturas-bonitas'),
            wp_kses_post($content)
        );
    }
}
