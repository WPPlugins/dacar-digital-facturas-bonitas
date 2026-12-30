<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Strong WooCommerce adapter for documentary flows.
 */
class FB_WC_Document_Adapter
{
    public function key(): string
    {
        return 'woocommerce_order_adapter';
    }

    public function origin_type(): string
    {
        return FB_Document_Origin::WOOCOMMERCE;
    }

    /**
     * @return array<string,mixed>
     */
    public function resolve_payload($resource_id, array $context = []): array
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Payload')) {
            return [];
        }

        $order = class_exists(__NAMESPACE__ . '\\FB_Woo_Order_Context')
            ? FB_Woo_Order_Context::get_order($resource_id)
            : null;
        $context = is_array($context) ? $context : [];
        if ($order instanceof \WC_Order) {
            if (empty($context['document_decision']) || !is_array($context['document_decision'])) {
                $context['document_decision'] = $this->resolve_document_decision($resource_id);
            }
            try {
                $context['fiscal_data'] = $this->resolve_woocommerce_fiscal_data($order);
            } catch (\RuntimeException $error) {
                if (strpos($error->getMessage(), 'woocommerce_') !== 0) {
                    throw $error;
                }
                if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
                    FB_Logger::log('ERROR', 'payload_abort', ['error_code' => $error->getMessage()]);
                }
                return [];
            }
        }

        return FB_Payload::get_payload($resource_id, $context);
    }

    /**
     * @return array<string,mixed>
     */
    public function resolve_document_decision($resource_id): array
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Policy')) {
            return [
                'origin' => $this->origin_type(),
                'numbering_line' => 'simplificada',
                'document_type' => 'simplified_invoice',
                'document_label' => 'Factura simplificada',
                'reason' => 'document_policy_missing',
            ];
        }

        return FB_Document_Policy::resolve_for_woocommerce(absint($resource_id));
    }

    public function resolve_document_context($force = false): string
    {
        return !empty($force) ? FB_Document::CONTEXT_REGENERATION : FB_Document::CONTEXT_LIVE;
    }

    /**
     * @return array<string,mixed>
     */
    public function get_origin_meta($resource_id): array
    {
        return [
            'adapter_key' => $this->key(),
            'origin_type' => $this->origin_type(),
            'resource_id' => absint($resource_id),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function resolve_woocommerce_fiscal_data(\WC_Order $order): array
    {
        return [
            'source' => 'woocommerce',
            'tax_breakdown' => $this->resolve_woocommerce_tax_breakdown($order),
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    /** Numeric facts shared by local and observed Woo readers. */
    public function get_tax_breakdown_for_order(\WC_Order $order, bool $native_amounts = false): array
    {
        return $this->resolve_woocommerce_tax_breakdown($order, $native_amounts);
    }

    private function resolve_woocommerce_tax_breakdown(\WC_Order $order, bool $native_amounts = false): array
    {
        $rows = [];
        // Stored order tax items retain rate IDs, labels and Woo's precision.
        // get_tax_totals() can merge different IDs sharing a rate code.
        foreach ($order->get_items('tax') as $tax) {
            $rate_id = absint($tax->get_rate_id());
            if ($rate_id <= 0) {
                continue;
            }
            if (isset($rows[$rate_id])) {
                throw new \RuntimeException('woocommerce_duplicate_tax_rate_item');
            }
            $rows[$rate_id] = [
                'label' => (string) $tax->get_label(),
                'base' => 0.0,
                'rate' => method_exists($tax, 'get_rate_percent')
                    ? (float) $tax->get_rate_percent() : $this->get_wc_tax_rate_percent($rate_id),
                'amount' => (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total(),
                'compound' => (bool) $tax->is_compound(),
            ];
        }

        foreach (['line_item', 'fee', 'shipping'] as $type) {
            foreach ($order->get_items($type) as $item) {
                $base = (float) $item->get_total();
                if ($native_amounts && $type === 'line_item') {
                    // Same native operation used by WC_Order::calculate_totals().
                    $base = wc_remove_number_precision(\WC_Order::round_item_subtotal(
                        wc_add_number_precision($base, false)
                    ));
                } elseif ($native_amounts && $type === 'shipping') {
                    // Woo rounds each shipping item independently of the cart policy.
                    $base = $order->get_line_total($item, false, true);
                }
                $this->collect_item_taxes($rows, $item, $base);
            }
        }

        ksort($rows, SORT_NUMERIC);
        $breakdown = [];
        foreach ($rows as $rate_id => $row) {
            // Numeric zero is an applied tax; an empty entry is not.
            if (empty($row['applied']) && (float) $row['amount'] === 0.0) {
                continue;
            }
            if (empty($row['applied'])) {
                throw new \RuntimeException('woocommerce_tax_base_unavailable');
            }
            $breakdown[] = [
                'label' => trim((string) $row['label']),
                'tax_code' => '01',
                'regime' => '01',
                'operation_qualification' => 'S1',
                'base' => (float) wc_format_decimal(wc_remove_number_precision($row['base']), false),
                'rate' => $row['rate'],
                'amount' => (float) $row['amount'],
                'tax_amount_text' => '',
                'source' => 'woocommerce',
                'rate_id' => (int) $rate_id,
            ];
        }
        return $breakdown;
    }

    private function collect_item_taxes(array &$rows, $item, float $base): void
    {
        if (!method_exists($item, 'get_taxes')) {
            return;
        }
        $taxes = $item->get_taxes();
        $line_taxes = isset($taxes['total']) && is_array($taxes['total']) ? $taxes['total'] : [];
        $applied = [];
        $regular_tax = 0.0;
        foreach ($line_taxes as $rate_id => $amount) {
            $rate_id = absint($rate_id);
            if ($rate_id <= 0 || !is_numeric($amount)) {
                continue;
            }
            if (!isset($rows[$rate_id])) {
                throw new \RuntimeException('woocommerce_tax_item_missing');
            }
            $applied[$rate_id] = (float) $amount;
            if (!$rows[$rate_id]['compound']) {
                $regular_tax += (float) $amount;
            }
        }
        // Woo keeps applied compounds in calculation order in the tax map.
        // A compound's base includes observed preceding taxes, never quota/rate.
        $preceding_compound_tax = 0.0;
        foreach ($applied as $rate_id => $amount) {
            $item_base = $base;
            if ($rows[$rate_id]['compound']) {
                $item_base += $regular_tax + $preceding_compound_tax;
                $preceding_compound_tax += $amount;
            }
            // Match Woo's amount accumulation precision, without rounding to cents.
            $rows[$rate_id]['base'] += wc_add_number_precision($item_base, false);
            $rows[$rate_id]['applied'] = true;
        }
    }

    private function get_wc_tax_rate_percent(int $rate_id)
    {
        if ($rate_id <= 0 || !class_exists('\\WC_Tax') || !method_exists('\\WC_Tax', '_get_tax_rate')) {
            return null;
        }

        $rate = \WC_Tax::_get_tax_rate($rate_id);
        if (is_array($rate) && isset($rate['tax_rate'])) {
            return (float) $rate['tax_rate'];
        }

        return null;
    }

    private function get_wc_tax_label(int $rate_id, $rate): string
    {
        if (class_exists('\\WC_Tax') && method_exists('\\WC_Tax', 'get_rate_label')) {
            $label = (string) \WC_Tax::get_rate_label($rate_id);
            if ($label !== '') {
                return $label;
            }
        }

        if ($rate !== null) {
            return 'IVA ' . $this->format_rate((float) $rate) . '%';
        }

        return __('Impuestos', 'dacar-digital-facturas-bonitas');
    }

    private function format_rate(float $rate): string
    {
        $formatted = rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.');
        return $formatted === '' ? '0' : $formatted;
    }
}
