<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Read-only operational context for WooCommerce orders.
 *
 * This class centralizes basic Woo reads without changing document generation,
 * numbering, payload, storage or rendering behaviour.
 */
class FB_Woo_Order_Context {

    /**
     * Build a normalized read-only context for a Woo order.
     *
     * @param int|object $order_or_id
     * @return array<string,mixed>
     */
    public static function build($order_or_id): array
    {
        $order = self::get_order($order_or_id);
        $order_id = self::resolve_order_id($order_or_id, $order);
        $context = self::default_context($order_id);

        if (!$order) {
            return $context;
        }

        $order_id = self::absint_value(self::call($order, 'get_id', 0));
        $context['order_id'] = $order_id;
        $context['exists'] = true;
        $context['status'] = self::text(self::call($order, 'get_status', ''));
        $context['order_number'] = self::text(self::call($order, 'get_order_number', ''));
        $context['customer_user_id'] = self::absint_value(self::call($order, 'get_user_id', 0));
        $context['billing_email'] = self::email(self::call($order, 'get_billing_email', ''));
        $context['buyer'] = self::build_buyer_context($order);
        $context['document_request'] = self::build_document_request_context($order);
        $context['generation_block'] = self::build_generation_block_context($order);
        $context['output'] = self::build_output_context($order);
        $context['external_invoicer'] = self::build_external_invoicer_context();

        return $context;
    }

    /**
     * Return true when the value resolves to a Woo order.
     *
     * @param int|object $order_or_id
     */
    public static function exists($order_or_id): bool
    {
        return (bool) self::get_order($order_or_id);
    }

    /**
     * Resolve a WC_Order-compatible object without writing anything.
     *
     * @param int|object $order_or_id
     * @return object|null
     */
    public static function get_order($order_or_id)
    {
        if (self::is_order_compatible($order_or_id)) {
            return $order_or_id;
        }

        $order_id = self::absint_value($order_or_id);
        if ($order_id <= 0 || !function_exists('wc_get_order')) {
            return null;
        }

        $order = wc_get_order($order_id);
        return self::is_order_compatible($order) ? $order : null;
    }

    /**
     * @return array<string,mixed>
     */
    private static function default_context(int $order_id = 0): array
    {
        return [
            'order_id' => $order_id,
            'exists' => false,
            'status' => '',
            'order_number' => '',
            'customer_user_id' => 0,
            'billing_email' => '',
            'buyer' => [
                'name' => '',
                'email' => '',
                'phone' => '',
                'address' => '',
                'city' => '',
                'postcode' => '',
                'country' => '',
                'tax_id' => '',
                'vat' => '',
                'has_fiscal_data' => false,
            ],
            'document_request' => [
                'request_standard_invoice' => false,
                'forced_numbering_line' => '',
                'rectification_type' => '',
                'rectification_mode' => '',
                'normal_substitution_from_simplified' => false,
            ],
            'generation_block' => [
                'blocked' => false,
                'code' => '',
                'message' => '',
                'items_count' => 0,
                'max_items' => 0,
                'blocked_at' => '',
            ],
            'output' => [
                'legacy_path' => '',
                'legacy_generated_at' => '',
                'document_output_reference' => [],
                'document_output_reference_raw' => '',
                'document_footprint' => [],
                'document_footprint_raw' => '',
                'has_legacy_path' => false,
                'has_document_reference' => false,
            ],
            'external_invoicer' => [
                'detected' => false,
                'detected_plugins' => [],
                'visual_copy_allowed' => false,
            ],
        ];
    }

    /**
     * @param object $order
     * @return array<string,mixed>
     */
    private static function build_buyer_context($order): array
    {
        $tax_id = self::resolve_tax_id($order);
        $vat = self::text(self::get_meta($order, '_billing_vat_number'));

        return [
            'name' => self::text(self::call($order, 'get_formatted_billing_full_name', '')),
            'email' => self::email(self::call($order, 'get_billing_email', '')),
            'phone' => self::text(self::call($order, 'get_billing_phone', '')),
            'address' => self::text(self::call($order, 'get_billing_address_1', '')),
            'city' => self::text(self::call($order, 'get_billing_city', '')),
            'postcode' => self::text(self::call($order, 'get_billing_postcode', '')),
            'country' => self::text(self::call($order, 'get_billing_country', '')),
            'tax_id' => $tax_id,
            'vat' => $vat,
            'has_fiscal_data' => ($tax_id !== '' || $vat !== ''),
        ];
    }

    /**
     * @param object $order
     * @return array<string,mixed>
     */
    private static function build_document_request_context($order): array
    {
        return [
            'request_standard_invoice' => self::has_standard_invoice_request($order),
            'forced_numbering_line' => self::normalize_numbering_line(self::get_meta($order, '_dacar_fb_numbering_line')),
            'rectification_type' => self::normalize_rectification_type(self::get_meta($order, '_dacar_fb_rectification_type')),
            'rectification_mode' => self::normalize_rectification_mode(self::get_meta($order, '_dacar_fb_rectification_mode')),
            'normal_substitution_from_simplified' => self::bool_value(self::get_meta($order, '_dacar_fb_normal_substitution_from_simplified')),
        ];
    }

    /**
     * @param object $order
     * @return array<string,mixed>
     */
    private static function build_generation_block_context($order): array
    {
        $code = self::key(self::get_meta($order, '_dacar_fb_generation_blocked_code'));

        return [
            'blocked' => $code !== '',
            'code' => $code,
            'message' => self::text(self::get_meta($order, '_dacar_fb_generation_blocked_message')),
            'items_count' => self::absint_value(self::get_meta($order, '_dacar_fb_generation_blocked_items_count')),
            'max_items' => self::absint_value(self::get_meta($order, '_dacar_fb_generation_blocked_max_items')),
            'blocked_at' => self::text(self::get_meta($order, '_dacar_fb_generation_blocked_at')),
        ];
    }

    /**
     * @param object $order
     * @return array<string,mixed>
     */
    private static function build_output_context($order): array
    {
        $legacy_path = self::path_text(self::get_meta($order, '_dacar_fb_invoice_path'));
        $output_reference_meta = self::get_meta($order, '_dacar_fb_document_output_reference_v1');
        $footprint_meta = self::get_meta($order, '_dacar_fb_document_operational_footprint_v1');
        $output_reference = is_array($output_reference_meta) ? $output_reference_meta : [];
        $footprint = is_array($footprint_meta) ? $footprint_meta : [];
        $output_reference_raw = is_array($output_reference_meta) ? '' : self::text($output_reference_meta);
        $footprint_raw = is_array($footprint_meta) ? '' : self::text($footprint_meta);

        return [
            'legacy_path' => $legacy_path,
            'legacy_generated_at' => self::text(self::get_meta($order, '_dacar_fb_invoice_generated_at')),
            'document_output_reference' => $output_reference,
            'document_output_reference_raw' => $output_reference_raw,
            'document_footprint' => $footprint,
            'document_footprint_raw' => $footprint_raw,
            'has_legacy_path' => $legacy_path !== '',
            'has_document_reference' => !empty($output_reference) || $output_reference_raw !== '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function build_external_invoicer_context(): array
    {
        return [
            'detected' => false,
            'detected_plugins' => [],
            'visual_copy_allowed' => false,
        ];
    }

    /**
     * @param object $order
     */
    private static function resolve_tax_id($order): string
    {
        foreach ([
            '_billing_tax_id',
            '_billing_vat',
            'billing_vat',
            'vat_number',
            '_vat_number',
            '_billing_vat_number',
        ] as $key) {
            $value = self::text(self::get_meta($order, $key));
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param object $order
     */
    private static function has_standard_invoice_request($order): bool
    {
        foreach ([
            '_dacar_fb_request_standard_invoice',
            '_dacar_fb_wants_invoice',
            '_dacar_fb_invoice_requested',
            '_dacar_fb_request_invoice',
        ] as $key) {
            if (self::bool_value(self::get_meta($order, $key))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param object $order
     */
    private static function get_meta($order, string $key)
    {
        if (!self::is_order_compatible($order) || $key === '' || !method_exists($order, 'get_meta')) {
            return '';
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return FB_Order_Meta::get($order, $key, true, '');
        }

        return $order->get_meta($key, true);
    }

    private static function normalize_numbering_line($value): string
    {
        $value = self::key($value);
        return in_array($value, ['simplificada', 'normal', 'rectificativa'], true) ? $value : '';
    }

    private static function normalize_rectification_type($value): string
    {
        $value = self::text($value);
        return in_array($value, ['R1', 'R2', 'R3', 'R4', 'R5'], true) ? $value : '';
    }

    private static function normalize_rectification_mode($value): string
    {
        $value = self::text($value);
        return in_array($value, ['S', 'I'], true) ? $value : '';
    }

    private static function bool_value($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return ((int) $value) === 1;
        }

        $value = strtolower(trim((string) $value));
        return in_array($value, ['1', 'yes', 'true', 'on', 'si', 'sí'], true);
    }

    private static function is_order_compatible($order): bool
    {
        if (!is_object($order)) {
            return false;
        }

        if (class_exists('\\WC_Order', false) && $order instanceof \WC_Order) {
            return true;
        }

        return method_exists($order, 'get_id') && method_exists($order, 'get_meta');
    }

    private static function resolve_order_id($order_or_id, $order): int
    {
        if ($order && method_exists($order, 'get_id')) {
            return self::absint_value($order->get_id());
        }

        return self::absint_value($order_or_id);
    }

    private static function call($object, string $method, $default = '')
    {
        if (!is_object($object) || !method_exists($object, $method)) {
            return $default;
        }

        return $object->{$method}();
    }

    private static function text($value): string
    {
        $value = trim((string) $value);

        return sanitize_text_field($value);
    }

    private static function key($value): string
    {
        $value = trim((string) $value);

        if (function_exists('sanitize_key')) {
            return sanitize_key($value);
        }

        return strtolower(preg_replace('/[^a-zA-Z0-9_\\-]/', '', $value));
    }

    private static function email($value): string
    {
        $value = self::text($value);
        if ($value === '') {
            return '';
        }

        if (function_exists('is_email') && !is_email($value)) {
            return '';
        }

        return $value;
    }

    private static function path_text($value): string
    {
        $value = trim(str_replace("\0", '', (string) $value));
        if ($value === '') {
            return '';
        }

        return function_exists('wp_normalize_path') ? wp_normalize_path($value) : str_replace('\\', '/', $value);
    }

    private static function absint_value($value): int
    {
        if (function_exists('absint')) {
            return absint($value);
        }

        return max(0, (int) $value);
    }
}
