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

        $content = '<p>' . esc_html__(
            'Facturas Bonitas utiliza localmente los datos de pedidos de WooCommerce para generar facturas simplificadas y documentos de cortesía en PDF. Este plugin Free no transmite esos datos a DACAR Digital.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'El PDF y sus referencias se conservan localmente vinculados al pedido para permitir su consulta, descarga, impresión y envío como adjunto cuando corresponda.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . esc_html__(
            'Los datos del comprador pertenecen al pedido de WooCommerce y quedan sujetos a las herramientas y plazos de privacidad y conservación configurados en WooCommerce. Al desinstalar se conservan documentos, numeración, referencias y ajustes para evitar una pérdida accidental de información documental.',
            'dacar-digital-facturas-bonitas'
        ) . '</p>';
        $content .= '<p>' . sprintf(
            /* translators: %s: WooCommerce privacy settings URL. */
            wp_kses_post(__('Revisa los <a href="%s">ajustes de privacidad de WooCommerce</a> y adapta este texto a las obligaciones y plazos de conservación de tu comercio.', 'dacar-digital-facturas-bonitas')),
            esc_url(admin_url('admin.php?page=wc-settings&tab=account'))
        ) . '</p>';

        wp_add_privacy_policy_content(
            __('Facturas Bonitas', 'dacar-digital-facturas-bonitas'),
            wp_kses_post($content)
        );
    }
}
