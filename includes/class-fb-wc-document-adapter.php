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
            $context['fiscal_data'] = $this->resolve_woocommerce_fiscal_data($order);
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
    private function resolve_woocommerce_tax_breakdown(\WC_Order $order): array
    {
        $rows = [];

        foreach ($order->get_items('line_item') as $item) {
            $this->collect_item_taxes($rows, $item, (float) $item->get_total());
        }

        foreach ($order->get_items('fee') as $item) {
            $this->collect_item_taxes($rows, $item, (float) $item->get_total());
        }

        foreach ($order->get_items('shipping') as $item) {
            $this->collect_item_taxes($rows, $item, (float) $item->get_total());
        }

        if (empty($rows)) {
            return [];
        }

        ksort($rows, SORT_NUMERIC);

        $breakdown = [];
        foreach ($rows as $rate_id => $row) {
            $base = (float) $row['base'];
            $amount = (float) $row['amount'];
            if (abs($base) < 0.00001 && abs($amount) < 0.00001) {
                continue;
            }

            $breakdown[] = [
                'label' => trim((string) $row['label']),
                'tax_code' => '01',
                'regime' => '01',
                'operation_qualification' => 'S1',
                'base' => $base,
                'rate' => $row['rate'],
                'amount' => $amount,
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
        if (empty($line_taxes)) {
            return;
        }

        foreach ($line_taxes as $rate_id => $amount) {
            $rate_id = absint($rate_id);
            if ($rate_id <= 0) {
                continue;
            }

            if (!isset($rows[$rate_id])) {
                $rate = $this->get_wc_tax_rate_percent($rate_id);
                $rows[$rate_id] = [
                    'label' => $this->get_wc_tax_label($rate_id, $rate),
                    'base' => 0.0,
                    'rate' => $rate,
                    'amount' => 0.0,
                ];
            }

            $rows[$rate_id]['base'] += $base;
            $rows[$rate_id]['amount'] += (float) $amount;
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
