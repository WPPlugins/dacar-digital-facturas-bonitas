<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Construye el payload documental para pedidos WooCommerce.
 */
class FB_Payload_WC {

    /**
     * Obtiene el payload completo de un pedido WooCommerce.
     */
    public static function build($order_id, array $context = [])
    {
        $payload = self::build_source($order_id, $context);
        if ($payload === []) {
            return [];
        }

        return FB_Payload::normalize_document_payload($payload, [
            'source' => 'woocommerce',
            'document_type' => self::get_document_type_from_context($context),
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private static function build_source($order_id, array $context): array
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log('INFO', 'payload_start', ['order_id' => $order_id]);
        }

        if (!$order_id) {
            if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
                FB_Logger::log('ERROR', 'payload_abort', ['error_code' => 'order_id_empty']);
            }
            return [];
        }

        $order = class_exists(__NAMESPACE__ . '\\FB_Woo_Order_Context')
            ? FB_Woo_Order_Context::get_order($order_id)
            : null;
        $is_wc_order = ($order instanceof \WC_Order) ? '1' : '0';
        $order_id_found = $is_wc_order ? $order->get_id() : '';
        $order_status = $is_wc_order && method_exists($order, 'get_status') ? $order->get_status() : '';
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log('INFO', 'payload_order_lookup', [
                'order_id' => $order_id_found,
                'status' => $order_status,
            ]);
        }

        if (!$order) {
            if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
                FB_Logger::log('ERROR', 'payload_abort', ['error_code' => 'order_not_found']);
            }
            return [];
        }

        if (!method_exists($order, 'get_status') || $order->get_status() !== 'completed') {
            if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
                FB_Logger::log('ERROR', 'payload_abort', ['error_code' => 'order_not_completed']);
            }
            return [];
        }

        $completed = method_exists($order, 'get_date_completed') ? $order->get_date_completed() : null;
        $completed_at = self::completed_at_utc($completed);
        if ($completed_at === '') {
            if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
                FB_Logger::log('ERROR', 'payload_abort', ['error_code' => 'order_completed_at_missing']);
            }
            return [];
        }
        $seller = self::get_seller();

        $missing_seller_fields = [];
        foreach (['name', 'address', 'postcode', 'city', 'country', 'email'] as $field) {
            if (empty($seller[$field])) {
                $missing_seller_fields[] = $field;
            }
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log('info', 'seller_loaded', [
                'order_id' => $order_id,
                'missing_fields' => implode(',', $missing_seller_fields),
                'source' => 'fb_settings',
            ]);
        }

        $document = self::get_document_from_context($context);
        $doc_label = isset($document['document_label']) && is_string($document['document_label']) && trim($document['document_label']) !== ''
            ? trim($document['document_label'])
            : __('Documento', 'dacar-digital-facturas-bonitas');

        $payload = [
            'id'           => $order_id,
            'number'       => $order->get_order_number(),
            'date'         => $completed_at,
            'currency'     => $order->get_currency(),
            'buyer'        => self::get_buyer($order),
            'seller'       => $seller,
            'items'        => self::get_items($order, $context),
            'totals'       => self::get_totals($order, $context),
            'notes'        => $order->get_customer_note(),
            'meta'         => self::get_meta($order),
            'tax_breakdown'=> self::resolve_tax_breakdown($context),
            '_fb_store_country' => (string) ($context['document_decision']['store_country'] ?? ''),
            'document'     => $document,
            'doc'          => [
                'label'  => $doc_label,
                'number' => $order->get_order_number(),
            ],
        ];

        return $payload;
    }

    private static function completed_at_utc($value): string
    {
        if (!is_object($value) || !method_exists($value, 'getTimestamp')) {
            return '';
        }

        try {
            $timestamp = (int) $value->getTimestamp();
            if ($timestamp <= 0) {
                return '';
            }

            return gmdate('Y-m-d\\TH:i:s\\Z', $timestamp);
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function get_document_from_context(array $context): array
    {
        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];

        return [
            'type' => isset($decision['document_type']) ? (string) $decision['document_type'] : '',
            'document_type' => isset($decision['document_type']) ? (string) $decision['document_type'] : '',
            'document_label' => isset($decision['document_label']) ? (string) $decision['document_label'] : '',
            'numbering_line' => isset($decision['numbering_line']) ? (string) $decision['numbering_line'] : '',
            'policy_reason' => isset($decision['reason']) ? (string) $decision['reason'] : '',
        ];
    }

    private static function get_document_type_from_context(array $context): string
    {
        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];

        return isset($decision['document_type']) ? (string) $decision['document_type'] : '';
    }

    private static function resolve_tax_breakdown(array $context): array
    {
        if (isset($context['tax_breakdown']) && is_array($context['tax_breakdown'])) {
            return $context['tax_breakdown'];
        }

        if (
            isset($context['fiscal_data'])
            && is_array($context['fiscal_data'])
            && isset($context['fiscal_data']['tax_breakdown'])
            && is_array($context['fiscal_data']['tax_breakdown'])
        ) {
            return $context['fiscal_data']['tax_breakdown'];
        }

        return [];
    }

    /**
     * Datos del comprador.
     */
    private static function get_buyer($order)
    {
        $tax_id = self::get_tax_id($order);
        return [
            'name'      => $order->get_formatted_billing_full_name(),
            'company'   => $order->get_billing_company(),
            'address'   => $order->get_billing_address_1(),
            'address_2' => $order->get_billing_address_2(),
            'city'      => $order->get_billing_city(),
            'state'     => method_exists($order, 'get_billing_state') ? $order->get_billing_state() : '',
            'postcode'  => $order->get_billing_postcode(),
            'country'   => $order->get_billing_country(),
            'email'     => $order->get_billing_email(),
            'phone'     => $order->get_billing_phone(),
            'tax_id'    => $tax_id,
            'vat'       => $order->get_meta('_billing_vat_number', true),
        ];
    }

    private static function get_tax_id($order)
    {
        $keys = [
            '_billing_tax_id',
            '_billing_vat',
            'billing_vat',
            'vat_number',
            '_vat_number',
            '_billing_vat_number',
        ];

        foreach ($keys as $key) {
            $value = $order->get_meta($key, true);
            if (!is_string($value)) {
                continue;
            }
            $value = trim($value);
            if ($value !== '') {
                return sanitize_text_field($value);
            }
        }

        return '';
    }

    /**
     * Datos del vendedor (tienda).
     */
    private static function get_seller()
    {
        $settings = FB_Settings::get();
        $seller = isset($settings['seller']) && is_array($settings['seller'])
            ? $settings['seller']
            : [];

        $defaults = [
            'name'     => '',
            'address'  => '',
            'city'     => '',
            'postcode' => '',
            'country'  => '',
            'email'    => '',
            'vat'      => '',
        ];

        return array_merge($defaults, $seller);
    }

    /**
     * Items del pedido.
     */
    private static function get_items($order, array $context = [])
    {
        $items = self::get_observed_items($order, true);
        $present_tax_included = self::should_present_tax_included_items($order, $context);
        foreach ($items as &$item) {
            if ($present_tax_included) {
                $qty = (float) $item['qty'];
                $item['total'] = (float) $item['total'] + (float) $item['tax'];
                $item['subtotal'] = (float) $item['subtotal'] + (float) $item['_subtotal_tax'];
                $item['unit_price'] = $qty > 0 ? (float) $item['total'] / $qty : 0.0;
                $item['discount'] = max(0.0, (float) $item['subtotal'] - (float) $item['total']);
                $item['pricing_basis'] = 'tax_included';
            }
            unset($item['_subtotal_tax']);
        }
        unset($item);

        return $items;
    }

    private static function should_present_tax_included_items($order, array $context): bool
    {
        if (self::is_simplified_document($context)) {
            return true;
        }

        return is_object($order)
            && method_exists($order, 'get_prices_include_tax')
            && (bool) $order->get_prices_include_tax();
    }

    /**
     * Lineas Woo sin transformaciones de presentacion documental.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function get_observed_items($order, bool $include_internal = false): array
    {
        $items = [];
        foreach ($order->get_items() as $item) {
            $qty = (float) $item->get_quantity();
            $line_total = (float) $item->get_total();
            $line_subtotal = (float) $item->get_subtotal();
            $line_tax = (float) $item->get_total_tax();
            $line_subtotal_tax = method_exists($item, 'get_subtotal_tax')
                ? (float) $item->get_subtotal_tax()
                : $line_tax;

            $items[] = [
                'name' => $item->get_name(),
                'description' => self::get_item_description($item),
                'qty' => $item->get_quantity(),
                'unit_price' => $qty > 0 ? $line_total / $qty : 0.0,
                'total' => $line_total,
                'subtotal' => $line_subtotal,
                'discount' => max(0.0, $line_subtotal - $line_total),
                'tax' => $line_tax,
                'tax_rate' => self::get_item_tax_rate($item),
                'tax_class' => $item->get_tax_class(),
                'pricing_basis' => 'tax_excluded',
                '_subtotal_tax' => $line_subtotal_tax,
            ];
        }

        if (!$include_internal) {
            foreach ($items as &$item) {
                unset($item['_subtotal_tax']);
            }
            unset($item);
        }

        return $items;
    }


    private static function is_simplified_document(array $context): bool
    {
        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];
        $line = isset($decision['numbering_line']) ? sanitize_key((string) $decision['numbering_line']) : '';
        $type = isset($decision['document_type']) ? sanitize_key((string) $decision['document_type']) : '';

        if ($type === 'generic_invoice') return false;
        if ($line !== '') {
            return in_array($line, ['free_simplificada', 'simplificada'], true);
        }

        return $type === '' || $type === 'simplified_invoice';
    }

    private static function is_courtesy_document(array $context): bool
    {
        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];
        $line = isset($decision['numbering_line']) ? sanitize_key((string) $decision['numbering_line']) : '';
        $type = isset($decision['document_type']) ? sanitize_key((string) $decision['document_type']) : '';

        if ($line !== '') {
            return in_array($line, ['free_cortesia', 'documento_cortesia', 'courtesy'], true);
        }

        return $type === 'courtesy_document';
    }

	    private static function get_item_description($item): string
	    {
	        if (!is_object($item) || !method_exists($item, 'get_name')) {
	            return '';
	        }

	        return sanitize_text_field((string) $item->get_name());
	    }

    private static function get_item_tax_rate($item)
    {
        $taxes = method_exists($item, 'get_taxes') ? $item->get_taxes() : [];
        $total_taxes = isset($taxes['total']) && is_array($taxes['total']) ? $taxes['total'] : [];

        foreach ($total_taxes as $rate_id => $amount) {
            if ((float) $amount <= 0.0) {
                continue;
            }
            $rate = self::get_tax_rate_percent($rate_id);
            if ($rate !== null) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * Totales (sin cálculos fiscales).
     */
    private static function get_totals($order, array $context = [])
    {
        return [
            'subtotal' => $order->get_subtotal(),
            'discount' => $order->get_discount_total(),
            'shipping' => $order->get_shipping_total(),
            'discount_tax' => $order->get_discount_tax(),
            'shipping_tax' => $order->get_shipping_tax(),
            'tax'      => $order->get_total_tax(),
            'total'    => $order->get_total(),
        ];
    }

    private static function get_tax_rate_percent($rate_id)
    {
        $rate_id = absint($rate_id);
        if ($rate_id <= 0 || !class_exists('\\WC_Tax')) {
            return null;
        }

        if (method_exists('\\WC_Tax', '_get_tax_rate')) {
            $rate = \WC_Tax::_get_tax_rate($rate_id);
            if (is_array($rate) && isset($rate['tax_rate'])) {
                return (float) $rate['tax_rate'];
            }
        }

        return null;
    }

    /**
     * Meta adicional (opcional).
     */
    private static function get_meta($order)
    {
        $shipping_methods = $order->get_shipping_methods();
        $shipping_names   = [];

        foreach ($shipping_methods as $shipping_method) {
            $shipping_names[] = $shipping_method->get_name();
        }

        return [
            'payment_method' => $order->get_payment_method_title(),
            'shipping_method' => !empty($shipping_names)
                ? implode(', ', $shipping_names)
                : $order->get_shipping_method(),
        ];
    }
}
