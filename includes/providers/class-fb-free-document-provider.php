<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adapter for the existing Free document implementation.
 */
final class FB_Free_Document_Provider implements FB_Document_Provider_Interface {
    public function provider_id() {
        return FB_Provider_Contract::PROVIDER_FREE_DOCUMENT;
    }

    public function contract_version() {
        return FB_Provider_Contract::VERSION;
    }

    public function is_available(array $context = []) {
        return class_exists(__NAMESPACE__ . '\\FB_Invoice')
            && class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            && class_exists(__NAMESPACE__ . '\\FB_Storage');
    }

    public function supports($operation) {
        return in_array($operation, [
            FB_Provider_Contract::DOCUMENT_OPERATION_GENERATE,
            FB_Provider_Contract::DOCUMENT_OPERATION_REGENERATE,
            FB_Provider_Contract::DOCUMENT_OPERATION_LOCATE_OUTPUT,
        ], true);
    }

    public function execute($operation, array $context = []) {
        if (!$this->supports($operation)) {
            return false;
        }

        $order_id = isset($context['order_id'])
            ? (function_exists('absint') ? absint($context['order_id']) : abs((int) $context['order_id']))
            : 0;
        if ($order_id <= 0) {
            return false;
        }

        if (FB_Provider_Contract::DOCUMENT_OPERATION_GENERATE === $operation) {
            return FB_Invoice::generate_invoice_for_order($order_id, false);
        }

        if (FB_Provider_Contract::DOCUMENT_OPERATION_REGENERATE === $operation) {
            return FB_Invoice::generate_invoice_for_order($order_id, true);
        }

        return $this->locate_output($order_id);
    }

    private function locate_output($order_id) {
        $existing = FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '');
        $resolved = (string) FB_Storage::resolve_invoice_path($existing);
        if ('' !== $resolved) {
            return $resolved;
        }

        return class_exists(__NAMESPACE__ . '\\FB_Courtesy_Output_Locator')
            ? FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id)
            : '';
    }
}
