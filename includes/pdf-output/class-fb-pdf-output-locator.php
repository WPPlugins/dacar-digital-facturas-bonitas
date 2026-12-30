<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolves the current generated PDF for an order without generating a new one.
 */
class FB_PDF_Output_Locator {

    public static function get_current_invoice_path($order_or_id): string
    {
        $order_id = self::resolve_order_id($order_or_id);
        if (!$order_id || !class_exists(__NAMESPACE__ . '\\FB_Storage')) {
            return '';
        }

        try {
            if (FB_Local_Emission_Store::has($order_id)) {
                return FB_Local_Output_Commit::resolve($order_id, false);
            }
            // Consumers may hold a WC_Order created before generation.
            $order_or_id = FB_Local_Emission_Store::order($order_id);
        } catch (\RuntimeException $error) { return ''; }

        if ($order_or_id instanceof \WC_Order) {
            $cloud = FB_Storage::selected_cloud_invoice_output($order_or_id);
            if ($cloud !== null) {
                return $cloud['path'] ?? '';
            }
        }

        $legacy_path = class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            ? FB_Order_Meta::get($order_or_id, '_dacar_fb_invoice_path', true, '')
            : '';

        $resolved = self::resolve_readable_pdf($legacy_path);
        if ($resolved !== '') {
            return $resolved;
        }

        $reference_path = self::get_output_reference_path($order_id);
        $resolved = self::resolve_readable_pdf($reference_path);
        if ($resolved !== '') {
            return $resolved;
        }

        $repaired = FB_Storage::ensure_registered($order_id);
        $resolved = self::resolve_readable_pdf($repaired);
        if ($resolved !== '') {
            return $resolved;
        }

        return '';
    }

    private static function resolve_order_id($order_or_id): int
    {
        if ($order_or_id instanceof \WC_Order) {
            return absint($order_or_id->get_id());
        }

        return absint($order_or_id);
    }

    private static function resolve_readable_pdf($path): string
    {
        if (!is_string($path) || trim($path) === '' || !class_exists(__NAMESPACE__ . '\\FB_Storage')) {
            return '';
        }

        $resolved = FB_Storage::resolve_invoice_path($path);
        if (!$resolved || !is_readable($resolved)) {
            return '';
        }

        return wp_normalize_path($resolved);
    }

    private static function get_output_reference_path(int $order_id): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Persistence') || !class_exists(__NAMESPACE__ . '\\FB_Document_Origin')) {
            return '';
        }

        $reference = FB_Document_Persistence::get_current_output_reference(FB_Document_Origin::woocommerce(), $order_id);
        if (!is_array($reference)) {
            return '';
        }

        $path = $reference['storage_path'] ?? ($reference['output_reference'] ?? '');
        return is_string($path) ? $path : '';
    }
}
