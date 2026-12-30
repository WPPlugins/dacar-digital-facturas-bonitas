<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Invoice {

    private const GENERATION_STATUS_META = '_dacar_fb_invoice_generation_status';
    private const GENERATION_ERROR_META = '_dacar_fb_invoice_generation_error';
    private const GENERATION_ATTEMPTS_META = '_dacar_fb_invoice_generation_attempts';
    private const GENERATION_UPDATED_META = '_dacar_fb_invoice_generation_updated_at';

    public static function generate_invoice_for_order($order_id, $force = false, bool $central_number = false)
    {
        $order_id = absint($order_id);
        if ($order_id <= 0) {
            self::log('ERROR', 'invoice_abort', ['error_code' => 'order_id_empty']);
            return false;
        }

        if ($force) {
            return FB_Module_Access::billing('pdf.regenerate_single')
                ? FB_Billing_Regeneration::regenerate_local_invoice($order_id) : false;
        }

        try {
            return FB_Local_Emission_Store::locked($order_id, static function () use ($order_id, $central_number) {
                return self::emit_durable($order_id, $central_number);
            });
        } catch (\Throwable $error) {
            if (in_array($error->getMessage(), ['fb_minimal_wait_review_required', 'fb_minimal_waiting_for_bis'], true)) {
                return false;
            }
            return self::abort_generation($order_id, $error instanceof \RuntimeException ? $error->getMessage() : 'local_emission_execution_failed');
        }
    }

    /** Internal retry is not the commercial force/regenerate action. */
    public static function recover_local_invoice(int $order_id)
    {
        return self::generate_invoice_for_order($order_id, false);
    }

    private static function emit_durable(int $order_id, bool $central_number)
    {
        $entry = FB_Local_Emission_Store::read($order_id);
        $lane = FB_Entitlement_Provider::document_lane();
        if ($entry === null && !$central_number && ($lane['lane'] ?? '') !== 'local_free') { throw new \RuntimeException('local_contract_remote_obligation'); }
        if ($entry === null || $entry['state'] === 'committed') {
            $existing = FB_PDF_Output_Locator::get_current_invoice_path($order_id);
            if ($existing === '') { $existing = FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id); }
            if ($existing !== '') {
                if ($entry !== null) {
                    FB_Minimal_Recovery::clear(FB_Local_Emission_Store::order($order_id));
                    self::set_generation_state($order_id, 'generated', '');
                }
                return $existing;
            }
            if ($entry !== null) { throw new \RuntimeException('local_output_committed_invalid'); }
        }
        if ($entry === null && !FB_Settings::issuer_ready()) {
            self::set_generation_state($order_id, 'blocked', 'fb_issuer_incomplete');
            return false;
        }
        self::begin_generation_attempt($order_id);
        if ($entry === null) {
            if (FB_Local_Document_Contract::existing($order_id)['kind'] !== 'absent'
                || FB_Local_Emission_Store::assignment($order_id, false) || FB_Local_Emission_Store::assignment($order_id, true)) {
                throw new \RuntimeException('local_emission_historical_source_missing');
            }
            $order = FB_Local_Emission_Store::order($order_id);
            if (count($order->get_items('line_item')) > 10) { throw new \RuntimeException('local_product_limit_exceeded'); }
            $context = self::build_free_context($order_id);
            $decision = $context['document_decision'];
            if (($decision['decision_status'] ?? '') === 'blocked') {
                FB_Minimal_Recovery::authorize_capture($order, $central_number, $decision, '');
                throw new \RuntimeException('local_contract_policy_blocked');
            }
            $courtesy = self::is_courtesy_decision($decision);
            if (!FB_Storage::private_pdf_ready($courtesy)) { throw new \RuntimeException('local_output_storage_unavailable'); }
            $line = $courtesy ? 'free_cortesia' : 'simplificada';
            $transfer = FB_Numbering_Series_Store::transfer_intent($line);
            $expected_series = '';
            if ($central_number) {
                $kind = $courtesy ? 'courtesy' : 'simplified';
                $billing = FB_Billing_Settings_Payload::build(FB_Settings::get());
                $expected_series = (string) ($billing['payload']['numbering'][$kind]['series'] ?? '');
            }
            FB_Minimal_Recovery::authorize_capture($order, $central_number, $decision, $expected_series);
            if ($central_number) {
                if ($expected_series === '' || !in_array($decision['document_type'] ?? '', ['courtesy_document', 'simplified_invoice'], true)
                    || (in_array($expected_series, ['FSFR', 'DCFR'], true) && empty($transfer['receipt']))) {
                    throw new \RuntimeException('fb_numbering_transfer_reconciliation_required');
                }
            }
            if (!$central_number && FB_Numbering_Series_Store::has_transfer_intent()) {
                throw new \RuntimeException('local_numbering_transferred_to_cerebro');
            }
            $context['local_contract_version'] = 2;
            $payload = FB_Payload_WC::build($order_id, $context);
            if (empty($payload)) { throw new \RuntimeException('payload_empty'); }
            $record = FB_Local_Document_Contract::capture($payload, $context['document_decision'], FB_Settings::get(), FB_Local_Document_I18n::site_locale());
            FB_Builder::build($payload, 'pdf', ['local_contract' => $record]);
            $remote = null;
            if ($central_number) {
                $wire = FB_Document_Submit_Payload::from_woo_order($order_id, $courtesy ? 'courtesy' : 'simplified');
                if (empty($wire['ok'])) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The payload builder returns a machine code consumed by abort_generation().
                    throw new \RuntimeException((string) ($wire['error_code'] ?? 'fb_document_payload_invalid'));
                }
                self::check_totals_match($wire['payload']['order']['totals'], $payload['totals']);
                $remote = ['request_id' => $wire['request_id'], 'payload' => $wire['payload'], 'series' => $expected_series];
            }
            $entry = FB_Local_Emission_Store::capture($order_id, $payload, $record, $remote);
        }
        $record = $entry['source']['contract'];
        FB_Local_Document_Contract::persist($order_id, $record);
        $courtesy = FB_Local_Emission_Store::courtesy($entry);
        $payload = $entry['source']['payload'];
        if ($entry['assignment'] === null) {
            if (!FB_Storage::private_pdf_ready($courtesy)) { throw new \RuntimeException('local_output_storage_unavailable'); }
            $remote = $entry['source']['remote'] ?? null;
            $assignment = $remote !== null ? self::commit_remote_assignment($remote, $payload, $courtesy)
                : FB_Local_Emission_Store::assignment($order_id, $courtesy);
            if (!$assignment && $remote === null) {
                if ($record['document_type'] === 'generic_invoice') {
                    throw new \RuntimeException('local_generic_pending_review');
                }
                $result = self::apply_free_numbering($order_id, $payload, ['document_decision' => [
                    'numbering_line' => $record['document_identity'], 'document_type' => $record['document_type']]]);
                if (empty($result['ok'])) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The local numbering result carries a machine code consumed by abort_generation().
                    throw new \RuntimeException($result['error_code'] ?? 'free_numbering_failed');
                }
                $assignment = FB_Local_Emission_Store::assignment($order_id, $courtesy);
            }
            $entry['assignment'] = $assignment; $entry['state'] = 'numbered';
            $entry = FB_Local_Emission_Store::save($order_id, $entry);
        }
        $path = self::complete_numbered_output($order_id, $entry);
        FB_Minimal_Recovery::clear(FB_Local_Emission_Store::order($order_id));
        return $path;
    }

    /** Complete or recover a PDF from its frozen source and existing number. */
    protected static function complete_numbered_output(int $order_id, array $entry): string
    {
        $record = $entry['source']['contract'];
        $courtesy = FB_Local_Emission_Store::courtesy($entry);
        if (!FB_Storage::private_pdf_ready($courtesy)) { throw new \RuntimeException('local_output_storage_unavailable'); }
        $payload = $entry['source']['payload'];
        FB_Local_Output_Commit::verify_identity($entry);
        $path = FB_Local_Output_Commit::resume($order_id, $entry);
        if ($path === '') {
            $payload = self::apply_existing_assignment($payload, $entry['assignment'], $courtesy)['payload'];
            $html = FB_Builder::build($payload, 'pdf', ['local_contract' => $record]);
            if (trim($html) === '') { throw new \RuntimeException('local_builder_html_invalid'); }
            $html = FB_Renderer::render($html, 'pdf');
            $pdf = FB_PDF::generate($html, $order_id);
            if (!is_string($pdf) || $pdf === '') { throw new \RuntimeException('pdf_empty'); }
            $path = FB_Local_Output_Commit::publish($order_id, $entry, $pdf);
        }
        self::set_generation_state($order_id, 'generated', '');
        self::log('INFO', 'invoice_generated_free', ['order_id' => $order_id]);
        return $path;
    }

    private static function commit_remote_assignment(array $remote, array $payload, bool $courtesy): array
    {
        $response = FB_Cerebro_Client::document_commit_local($remote['payload'], $remote['request_id']);
        if (empty($response['ok'])) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The Cerebro client normalizes this machine code and abort_generation() records it.
            throw new \RuntimeException((string) ($response['error_code'] ?? 'fb_document_finalization_unavailable'));
        }
        $data = $response['data'] ?? [];
        $final = $data['document_payload'] ?? [];
        $document = $final['document'] ?? [];
        $series = $remote['series'];
        $number = trim((string) ($document['number'] ?? ''));
        if (($response['request_id'] ?? '') !== $remote['request_id']
            || ($data['document_id'] ?? '') !== $remote['payload']['document_id']
            || ($document['id'] ?? '') !== $data['document_id']
            || ($data['payload_hash'] ?? '') !== $remote['payload']['payload_hash']
            || ($document['type'] ?? '') !== ($courtesy ? 'courtesy' : 'simplified')
            || ($document['scope'] ?? '') !== ($courtesy ? 'non_fiscal' : 'fiscal')
            || ($data['series'] ?? '') !== $series || strpos($number, $series . '/') !== 0
            || (int) ($data['sequence'] ?? 0) < 1 || (int) ($data['exercise'] ?? 0) < 1900
            || empty($data['assignment_id']) || ($final['currency'] ?? '') !== $payload['currency']
            || ($document['date'] ?? '') !== $payload['date']) {
            throw new \RuntimeException('fb_local_document_receipt_invalid');
        }
        self::check_totals_match($final['totals'] ?? [], $payload['totals']);
        foreach (['name', 'vat', 'address', 'city', 'postcode', 'state', 'country', 'email', 'phone'] as $key) {
            if (trim((string) ($final['issuer'][$key] ?? '')) !== trim((string) ($payload['seller'][$key] ?? ''))) {
                throw new \RuntimeException('fb_local_document_issuer_mismatch');
            }
        }
        $sequence = (int) $data['sequence'];
        $year = (int) $data['exercise'];
        return [
            'formatted_number' => $number, 'sequence_value' => $sequence,
            'logical_key' => $series . '|' . $year . '|' . $sequence, 'sequence_year' => $year,
            'remote_document_id' => $data['document_id'], 'remote_payload_hash' => $data['payload_hash'],
            'remote_assignment_id' => $data['assignment_id'],
        ];
    }

    private static function check_totals_match(array $canonical, array $local): void
    {
        foreach (['subtotal', 'discount', 'shipping', 'tax', 'total', 'subtotal_tax', 'shipping_tax', 'discount_tax'] as $key) {
            if (!isset($canonical[$key], $local[$key]) || !is_numeric($canonical[$key])
                || (float) $canonical[$key] !== (float) $local[$key]) {
                throw new \RuntimeException('fb_local_document_amount_mismatch');
            }
        }
    }

    protected static function render_local_output(int $order_id, array $payload, ?array $local_i18n, array $options = [])
    {
        $options['local_i18n'] = $local_i18n;
        try {
            $html = class_exists(__NAMESPACE__ . '\\FB_Builder')
                ? FB_Builder::build($payload, 'pdf', $options)
                : '';
        } catch (\RuntimeException $error) {
            return self::abort_generation($order_id, $error->getMessage());
        }
        if (trim($html) === '') { return self::abort_generation($order_id, 'local_builder_html_invalid'); }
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

        $decision_line = sanitize_key((string) ($decision['numbering_line'] ?? ''));
        if ($decision_line === 'courtesy') {
            return [
                'ok' => false,
                'error_code' => 'premium_courtesy_requires_cloud',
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

        return self::apply_existing_assignment($payload, $assignment, $is_courtesy);
    }

    protected static function apply_existing_assignment(array $payload, array $assignment, bool $is_courtesy): array
    {
        $formatted_number = (string) $assignment['formatted_number'];
        $sequence_value = absint($assignment['sequence_value'] ?? 0);
        $numbering_line = $is_courtesy ? 'free_cortesia' : 'simplificada';
        $document_type = $is_courtesy ? 'courtesy_document' : (($payload['document']['document_type'] ?? '') === 'generic_invoice' ? 'generic_invoice' : 'simplified_invoice');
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

    protected static function begin_generation_attempt(int $order_id): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }

        $attempts = absint(FB_Order_Meta::get($order_id, self::GENERATION_ATTEMPTS_META, true, 0)) + 1;
        self::set_generation_state($order_id, 'pending', '', $attempts);
    }

    protected static function abort_generation(int $order_id, string $error_code)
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
