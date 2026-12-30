<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Integrations_WC {

    private static $initialized = false;

    public static function init() {
        if (self::$initialized) { return; }
        self::$initialized = true;
        add_filter('woocommerce_checkout_fields', [__CLASS__, 'add_tax_id_checkout_field']);
        add_action('woocommerce_checkout_update_order_meta', [__CLASS__, 'save_tax_id_order_meta']);
        add_filter('woocommerce_checkout_get_value', [__CLASS__, 'prefill_tax_id'], 10, 2);
        add_action('woocommerce_admin_order_data_after_billing_address', [__CLASS__, 'render_admin_tax_id']);
        add_action('woocommerce_process_shop_order_meta', [__CLASS__, 'save_admin_tax_id'], 10, 2);
        add_action('woocommerce_order_status_completed', [FB_Orchestrator::class, 'generate_invoice'], 10, 1);
        add_action('dacar_fb_retry_invoice_generation', [FB_Orchestrator::class, 'retry_invoice_generation'], 10, 1);
        add_action('dacar_fb_finalize_remote_document', [FB_Orchestrator::class, 'finalize_remote_document'], 10, 1);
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
            'label' => _x('Tax ID (NIF/CIF/VAT)', 'plugin interface', 'dacar-digital-facturas-bonitas'),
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
        echo '<p><strong>' . esc_html_x('Tax ID (NIF/CIF/VAT)', 'plugin interface', 'dacar-digital-facturas-bonitas') . ':</strong> ' . esc_html($value) . '</p>';
        if ((string) $order->get_meta('_dacar_fb_generation_blocked_code', true) === 'premium_max_items_exceeded') {
            $count = (int) $order->get_meta('_dacar_fb_generation_blocked_items_count', true);
            echo '<div class="notice notice-warning inline dacar-fb-item-limit"><p>'
                . esc_html(FB_Orchestrator::item_limit_message($count)) . '</p></div>';
        }
    }

    public static function save_admin_tax_id($post_id) {
        $input = wp_unslash($_POST['_billing_tax_id'] ?? null);
        if (!is_string($input) || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        $input = trim($input);
        $value = self::normalize_tax_id($input);
        if ($value === '' && $input !== '') {
            return;
        }

        FB_Order_Meta::set($post_id, '_billing_tax_id', $value);
    }

    public static function validate_invoice_request_checkout($data, $errors) {
        return;
    }

    private static function normalize_tax_id($value) {
        $value = is_scalar($value) ? trim((string) $value) : '';
        return sanitize_text_field($value);
    }
}
