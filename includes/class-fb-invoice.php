<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Invoice {

    private const FREE_MAX_PRODUCT_LINES = 10;
    private const GENERATION_STATUS_META = '_dacar_fb_invoice_generation_status';
    private const GENERATION_ERROR_META = '_dacar_fb_invoice_generation_error';
    private const GENERATION_ATTEMPTS_META = '_dacar_fb_invoice_generation_attempts';
    private const GENERATION_UPDATED_META = '_dacar_fb_invoice_generation_updated_at';

    public static function generate_invoice_for_order($order_id, $force = false)
    {
        $order_id = absint($order_id);
        if ($order_id <= 0) {
            self::log('ERROR', 'invoice_abort', ['error_code' => 'order_id_empty']);
            return false;
        }

        self::begin_generation_attempt($order_id);

        $context = self::build_free_context($order_id);
        $payload = class_exists(__NAMESPACE__ . '\\FB_WC_Document_Adapter')
            ? (new FB_WC_Document_Adapter())->resolve_payload($order_id, $context)
            : [];
        if (empty($payload)) {
            return self::abort_generation($order_id, 'payload_empty');
        }
        $items = isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : [];
        if (count($items) > self::FREE_MAX_PRODUCT_LINES) {
            return self::abort_generation($order_id, 'free_document_line_limit_exceeded');
        }

        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Runtime')) {
            return self::abort_generation($order_id, 'document_i18n_runtime_unavailable');
        }
        $i18n = FB_Document_Runtime::prepare_for_order($order_id, $decision, $payload, (bool) $force);
        if (empty($i18n['ok']) || empty($i18n['snapshot']) || !is_array($i18n['snapshot'])) {
            return self::abort_generation(
                $order_id,
                (string) ($i18n['error_code'] ?? 'document_i18n_snapshot_failed')
            );
        }
        $payload['_fb_document_i18n_snapshot'] = $i18n['snapshot'];
        if (!empty($i18n['decision']) && is_array($i18n['decision'])) {
            $context['document_decision'] = $i18n['decision'];
        }

        $numbering_result = self::apply_free_numbering($order_id, $payload, $context);
        if (empty($numbering_result['ok']) || empty($numbering_result['payload']) || !is_array($numbering_result['payload'])) {
            return self::abort_generation(
                $order_id,
                (string) ($numbering_result['error_code'] ?? 'free_numbering_failed')
            );
        }
        $payload = $numbering_result['payload'];
        $html = class_exists(__NAMESPACE__ . '\\FB_Builder')
            ? FB_Builder::build($payload, 'pdf')
            : '';
        $html = class_exists(__NAMESPACE__ . '\\FB_Renderer')
            ? FB_Renderer::render($html, 'pdf')
            : $html;
        if ($html === '') {
            return self::abort_generation($order_id, 'html_empty');
        }

        $pdf = class_exists(__NAMESPACE__ . '\\FB_PDF')
            ? FB_PDF::generate($html, $order_id)
            : false;
        if (!is_string($pdf) || $pdf === '') {
            return self::abort_generation($order_id, 'pdf_empty');
        }

        $is_courtesy = self::is_courtesy_payload($payload);
        $path = class_exists(__NAMESPACE__ . '\\FB_Storage')
            ? ($is_courtesy ? FB_Storage::save_courtesy_document($pdf, $order_id) : FB_Storage::save($pdf, $order_id))
            : false;
        if (!$path) {
            return self::abort_generation($order_id, 'storage_failed');
        }

        if ($is_courtesy) {
            self::persist_free_courtesy_output_reference($order_id, $payload, (string) $path);
        } else {
            self::persist_free_output_reference($order_id, $payload, (string) $path);
        }

        self::set_generation_state($order_id, 'generated', '');
        self::log('INFO', 'invoice_generated_free', ['order_id' => $order_id]);
        return $path;
    }

    private static function build_free_context(int $order_id): array
    {
        $decision = class_exists(__NAMESPACE__ . '\\FB_Document_Policy')
            ? FB_Document_Policy::resolve_for_woocommerce($order_id)
            : [];

        if (!is_array($decision)) {
            $decision = [
                'origin' => 'woocommerce',
                'numbering_line' => 'free_simplificada',
                'document_type' => 'simplified_invoice',
                'document_label' => __('Factura simplificada', 'dacar-digital-facturas-bonitas'),
                'reason' => 'free_local',
            ];
        } elseif (($decision['decision_status'] ?? '') !== 'blocked' && empty($decision['numbering_line'])) {
            $decision = [
                'origin' => 'woocommerce',
                'numbering_line' => 'free_simplificada',
                'document_type' => 'simplified_invoice',
                'document_label' => __('Factura simplificada', 'dacar-digital-facturas-bonitas'),
                'reason' => 'free_local',
            ];
        }

        return [
            'document_decision' => $decision,
        ];
    }

    private static function apply_free_numbering(int $order_id, array $payload, array $context): array
    {
        $decision = isset($context['document_decision']) && is_array($context['document_decision'])
            ? $context['document_decision']
            : [];
        if (($decision['decision_status'] ?? '') === 'blocked') {
            return [
                'ok' => false,
                'error_code' => sanitize_key((string) ($decision['error_code'] ?? 'document_policy_blocked')),
                'payload' => [],
            ];
        }

        if (!class_exists(__NAMESPACE__ . '\\FB_Free_Numbering_Simplificada')) {
            return [
                'ok' => false,
                'error_code' => 'free_numbering_class_unavailable',
                'payload' => [],
            ];
        }

        $issued_at = $payload['date'] ?? (function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'));
        $is_courtesy = self::is_courtesy_decision($decision);

        $assignment = $is_courtesy && method_exists(__NAMESPACE__ . '\\FB_Free_Numbering_Simplificada', 'assign_courtesy')
            ? FB_Free_Numbering_Simplificada::assign_courtesy($order_id, $issued_at)
            : FB_Free_Numbering_Simplificada::assign($order_id, $issued_at);
        if (empty($assignment) || !is_array($assignment) || empty($assignment['formatted_number'])) {
            return [
                'ok' => false,
                'error_code' => sanitize_key((string) ($assignment['error_code'] ?? 'free_numbering_assignment_failed')),
                'payload' => [],
            ];
        }

        $formatted_number = (string) $assignment['formatted_number'];
        $sequence_value = absint($assignment['sequence_value'] ?? 0);
        $numbering_line = $is_courtesy ? 'free_cortesia' : 'simplificada';
        $document_type = $is_courtesy ? 'courtesy_document' : (($decision['document_type'] ?? '') === 'generic_invoice' ? 'generic_invoice' : 'simplified_invoice');
        $document_label = $is_courtesy
            ? __('Documento de cortesia', 'dacar-digital-facturas-bonitas')
            : ($document_type === 'generic_invoice' ? __('Invoice', 'dacar-digital-facturas-bonitas') : __('Factura simplificada', 'dacar-digital-facturas-bonitas'));

        $payload['doc']['number'] = $formatted_number;
        $payload['doc']['sequence_value'] = $sequence_value;
        $payload['doc']['numbering_line'] = $numbering_line;
        $payload['doc']['logical_key'] = (string) ($assignment['logical_key'] ?? '');
        $payload['document']['type'] = $document_type;
        $payload['document']['document_type'] = $document_type;
        $payload['document']['document_label'] = $document_label;
        $payload['document']['numbering_line'] = $numbering_line;
        $payload['document']['series'] = strtoupper((string) ($assignment['numbering_series'] ?? ''));
        $payload['document']['number'] = (string) $sequence_value;
        $payload['document']['full_number'] = $formatted_number;
        $payload['document']['logical_key'] = (string) ($assignment['logical_key'] ?? '');
        $payload['meta']['numbering'] = $assignment;

        return [
            'ok' => true,
            'error_code' => '',
            'payload' => $payload,
        ];
    }

    private static function is_courtesy_payload(array $payload): bool
    {
        $line = isset($payload['document']['numbering_line']) ? (string) $payload['document']['numbering_line'] : '';
        $type = isset($payload['document']['document_type']) ? (string) $payload['document']['document_type'] : '';
        return in_array(sanitize_key($line), ['free_cortesia', 'documento_cortesia', 'courtesy'], true) || $type === 'courtesy_document';
    }

    private static function is_courtesy_decision(array $decision): bool
    {
        $line = isset($decision['numbering_line']) ? sanitize_key((string) $decision['numbering_line']) : '';
        $type = isset($decision['document_type']) ? sanitize_key((string) $decision['document_type']) : '';

        return in_array($line, ['free_cortesia', 'documento_cortesia', 'courtesy'], true) || $type === 'courtesy_document';
    }

    private static function persist_free_courtesy_output_reference(int $order_id, array $payload, string $path): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        $numbering = isset($payload['meta']['numbering']) && is_array($payload['meta']['numbering'])
            ? $payload['meta']['numbering']
            : [];
        $number = isset($numbering['formatted_number']) && (string) $numbering['formatted_number'] !== ''
            ? (string) $numbering['formatted_number']
            : (string) ($payload['doc']['number'] ?? '');
        $logical_key = isset($numbering['logical_key']) ? (string) $numbering['logical_key'] : '';
        $reference = [
            'document_id' => $number,
            'logical_key' => $logical_key,
            'flow_type' => 'free_local_courtesy',
            'document_scope' => 'non_fiscal',
            'storage_path' => $path,
            'generated_at' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
        ];
        if (class_exists(__NAMESPACE__ . '\\FB_Free_Document_Output_Reference')) {
            $reference = array_merge(
                $reference,
                FB_Free_Document_Output_Reference::diagnostic_fields($payload)
            );
        }

        FB_Order_Meta::set($order_id, '_dacar_fb_courtesy_document_number', $number);
        FB_Order_Meta::set($order_id, '_dacar_fb_courtesy_document_logical_key', $logical_key);
        FB_Order_Meta::set($order_id, '_dacar_fb_courtesy_document_output_reference_v1', $reference);
    }

    private static function persist_free_output_reference(int $order_id, array $payload, string $path): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Free_Document_Output_Reference')) {
            self::log('WARNING', 'free_output_reference_unavailable', [
                'order_id' => $order_id,
                'error_code' => 'free_output_reference_unavailable',
            ]);
            return;
        }

        if (!FB_Free_Document_Output_Reference::persist($order_id, $payload, $path)) {
            self::log('WARNING', 'free_output_reference_not_persisted', [
                'order_id' => $order_id,
                'error_code' => 'free_output_reference_not_persisted',
            ]);
        }
    }

    private static function begin_generation_attempt(int $order_id): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        $attempts = absint(FB_Order_Meta::get($order_id, self::GENERATION_ATTEMPTS_META, true, 0)) + 1;
        self::set_generation_state($order_id, 'pending', '', $attempts);
    }

    private static function abort_generation(int $order_id, string $error_code)
    {
        $error_code = sanitize_key($error_code);
        if ($error_code === '') {
            $error_code = 'invoice_generation_failed';
        }

        self::set_generation_state($order_id, 'failed', $error_code);
        self::log('ERROR', 'invoice_abort', [
            'order_id' => $order_id,
            'error_code' => $error_code,
        ]);

        return false;
    }

    private static function set_generation_state(int $order_id, string $status, string $error_code = '', ?int $attempts = null): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        $order = FB_Order_Meta::get_order($order_id);
        if (!$order) {
            return;
        }

        $order->update_meta_data(self::GENERATION_STATUS_META, sanitize_key($status));
        $order->update_meta_data(self::GENERATION_ERROR_META, sanitize_key($error_code));
        $order->update_meta_data(
            self::GENERATION_UPDATED_META,
            function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s')
        );
        if ($attempts !== null) {
            $order->update_meta_data(self::GENERATION_ATTEMPTS_META, max(0, $attempts));
        }
        if ($status === 'generated') {
            $order->delete_meta_data('_dacar_fb_invoice_generation_failure_noted');
        }
        $order->save();
    }

    private static function log(string $level, string $event, array $context = []): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log($level, $event, $context);
        }
    }
}
