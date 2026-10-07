<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Integrations_WC {

    public static function init() {
        add_filter('woocommerce_checkout_fields', [__CLASS__, 'add_tax_id_checkout_field']);
        add_action('woocommerce_checkout_update_order_meta', [__CLASS__, 'save_tax_id_order_meta']);
        add_filter('woocommerce_checkout_get_value', [__CLASS__, 'prefill_tax_id'], 10, 2);
        add_action('woocommerce_admin_order_data_after_billing_address', [__CLASS__, 'render_admin_tax_id']);
        add_action('woocommerce_process_shop_order_meta', [__CLASS__, 'save_admin_tax_id'], 10, 2);
        add_action('woocommerce_order_status_completed', [FB_Orchestrator::class, 'generate_invoice'], 10, 1);
        add_action('dacar_fb_retry_invoice_generation', [FB_Orchestrator::class, 'retry_invoice_generation'], 10, 1);
    }

    public static function add_tax_id_checkout_field($fields) {
        if (!is_array($fields)) {
            return $fields;
        }

        if (!isset($fields['billing']) || !is_array($fields['billing'])) {
            $fields['billing'] = [];
        }

        $fields['billing']['billing_tax_id'] = [
            'type' => 'text',
            'label' => __('Tax ID (NIF/CIF/VAT)', 'dacar-digital-facturas-bonitas'),
            'required' => false,
            'priority' => 120,
        ];

        return $fields;
    }

    public static function save_tax_id_order_meta($order_id) {
        $value = isset($_POST['billing_tax_id']) ? self::normalize_tax_id(wp_unslash($_POST['billing_tax_id'])) : '';
        if ($value === '' || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        FB_Order_Meta::set($order_id, '_billing_tax_id', $value);
    }

    public static function prefill_tax_id($value, $input) {
        return $input === 'billing_tax_id' ? $value : $value;
    }

    public static function render_admin_tax_id($order) {
        if (!$order instanceof \WC_Order) {
            return;
        }

        $value = self::normalize_tax_id($order->get_meta('_billing_tax_id', true));
        echo '<p><strong>' . esc_html__('Tax ID (NIF/CIF/VAT)', 'dacar-digital-facturas-bonitas') . ':</strong> ' . esc_html($value) . '</p>';
    }

    public static function save_admin_tax_id($post_id) {
        if (!isset($_POST['_billing_tax_id']) || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        FB_Order_Meta::set($post_id, '_billing_tax_id', self::normalize_tax_id(wp_unslash($_POST['_billing_tax_id'])));
    }

    public static function validate_invoice_request_checkout($data, $errors) {
        return;
    }

    private static function normalize_tax_id($value) {
        $value = is_scalar($value) ? trim((string) $value) : '';
        return sanitize_text_field($value);
    }
}
