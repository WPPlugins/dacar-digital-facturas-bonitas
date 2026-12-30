<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Orchestrator {

    private const GENERATION_STATUS_META = '_dacar_fb_invoice_generation_status';
    private const GENERATION_ERROR_META = '_dacar_fb_invoice_generation_error';
    private const GENERATION_UPDATED_META = '_dacar_fb_invoice_generation_updated_at';
    private const GENERATION_FAILURE_NOTED_META = '_dacar_fb_invoice_generation_failure_noted';
    private const REMOTE_OBLIGATION_META = '_dacar_fb_document_remote_obligation_v1';
    private const REMOTE_SCHEMA = 'fb_document_remote_obligation_v1';
    private const RETRY_HOOK = 'dacar_fb_retry_invoice_generation';
    private const FINALIZE_HOOK = 'dacar_fb_finalize_remote_document';
    private const RETRY_DELAY_SECONDS = 300;
    private const MAX_AUTOMATIC_ATTEMPTS = 2;
    private const FINALIZE_DELAY_SECONDS = 300;
    private const MAX_FINALIZE_ATTEMPTS = 6;
    private const FINALIZE_LOCK_TTL_SECONDS = 120;
    private const FINALIZE_LOCK_PREFIX = 'dacar_fb_document_finalize_lock_';

    private const CONTEXT_COMPLETED = 'completed_hook';
    private const CONTEXT_AUTOMATIC_RETRY = 'automatic_retry';

    private const REMOTE_RECEIPT_SUCCESS = ['accepted', 'same'];
    private const REMOTE_TERMINAL_SUCCESS = ['generated'];
    private const REMOTE_TERMINAL_FAILURE = ['failed', 'expired', 'identity_conflict', 'integrity_review'];
    private const REMOTE_ACTIVE = ['submitting', 'pending_retry', 'remote_pending', 'finalizing', 'adopting'];

    public static function init()
    {
        return true;
    }

    /** Order zero is reserved for the site-wide recovery cursor. */
    public static function with_remote_recovery_lock(callable $work): bool
    {
        $token = self::acquire_finalize_lock(0);
        if ($token === '') {
            return false;
        }
        try {
            $work();
        } finally {
            self::release_finalize_lock(0, $token);
        }
        return true;
    }

    public static function generate_invoice($order_id)
    {
        return self::dispatch($order_id, self::CONTEXT_COMPLETED);
    }

    public static function retry_invoice_generation($order_id)
    {
        return self::dispatch($order_id, self::CONTEXT_AUTOMATIC_RETRY);
    }

    /** Finalize an accepted remote document without resubmitting it. */
    public static function finalize_remote_document($order_id)
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0 || !class_exists(FB_Cerebro_Client::class)
            || !class_exists(__NAMESPACE__ . '\\FB_Storage')) {
            return false;
        }
        if (self::specialized_recovery_unavailable($order_id)) { return false; }
        $lock = self::acquire_finalize_lock($order_id);
        if ($lock === '') {
            if (FB_Remote_Recovery::automatic_enabled()) {
                self::schedule_finalizer($order_id, self::FINALIZE_LOCK_TTL_SECONDS);
            }
            return false;
        }

        try {
            $read = self::read_remote_obligation($order_id);
            if ($read['status'] !== 'valid') {
                return false;
            }
            $obligation = self::normalize_remote_obligation($read['data']);
            if ($obligation['state'] === 'generated') {
                if (self::generated_output_is_valid($obligation)) {
                    self::clear_finalizer($order_id);
                    return true;
                }
                self::fail_remote_state($order_id, $obligation, 'fb_document_generated_output_invalid', 'integrity_review');
                self::clear_finalizer($order_id);
                return false;
            }
            if (in_array($obligation['state'], self::REMOTE_TERMINAL_FAILURE, true)
                || $obligation['state'] === 'pending_reconciliation') {
                self::clear_finalizer($order_id);
                return false;
            }
            if (in_array($obligation['state'], ['remote_pending', 'finalizing', 'adopting'], true)
                && !FB_Storage::private_pdf_ready($obligation['document_intent'] === 'courtesy')) {
                return self::defer_remote_storage($order_id, $obligation);
            }
            if ($obligation['state'] === 'adopting') {
                return self::resume_remote_adoption($order_id, $obligation);
            }
            if (!in_array($obligation['state'], ['remote_pending', 'finalizing'], true)
                || preg_match('/^fbjob_[a-f0-9]{32}$/D', $obligation['job_id']) !== 1) {
                self::fail_remote_state($order_id, $obligation, 'fb_document_finalizer_state_invalid', 'identity_conflict');
                return false;
            }
            if (!FB_Connection_Credentials_Store::has_credentials() && FB_Remote_Recovery::wait_for_dependency('connection')) {
                self::clear_finalizer($order_id);
                return false;
            }
            if ((int) $obligation['finalize_attempt_count'] >= self::MAX_FINALIZE_ATTEMPTS) {
                self::fail_remote_state($order_id, $obligation, 'fb_document_finalization_window_exhausted', 'expired');
                self::clear_finalizer($order_id);
                return false;
            }

            $obligation['state'] = 'finalizing';
            $obligation['finalize_attempt_count'] = (int) $obligation['finalize_attempt_count'] + 1;
            $obligation['last_finalize_at'] = self::now_mysql();
            $obligation['finalize_scheduled_at'] = 0;
            $obligation['last_error_code'] = '';
            $obligation['updated_at'] = self::now_mysql();
            if (!self::save_remote_obligation($order_id, $obligation)) {
                return false;
            }

            $status = FB_Cerebro_Client::document_job_status($obligation['job_id']);
            if (empty($status['ok'])) {
                return self::handle_finalize_failure($order_id, $obligation, $status);
            }
            $data = isset($status['data']) && is_array($status['data']) ? $status['data'] : [];
            if (!self::status_matches_obligation($obligation, $data)) {
                self::fail_remote_state($order_id, $obligation, 'fb_document_status_identity_mismatch', 'identity_conflict');
                self::clear_finalizer($order_id);
                return false;
            }

            $remote_state = (string) ($data['status'] ?? '');
            if (in_array($remote_state, ['failed', 'timeout', 'expired'], true)) {
                self::fail_remote_state(
                    $order_id,
                    $obligation,
                    (string) ($data['error_code'] ?: 'fb_document_job_' . $remote_state),
                    $remote_state === 'expired' ? 'expired' : 'failed'
                );
                self::clear_finalizer($order_id);
                return false;
            }
            if ($remote_state !== 'completed' || empty($data['pdf_ready'])) {
                return self::return_to_remote_pending($order_id, $obligation, 'fb_document_job_pending');
            }

            $download = FB_Cerebro_Client::document_pdf_download($obligation['job_id']);
            if (empty($download['ok'])) {
                return self::handle_finalize_failure($order_id, $obligation, $download);
            }
            $status_hash = (string) ($data['pdf_sha256'] ?? '');
            $status_size = (int) ($data['pdf_size_bytes'] ?? 0);
            $status_declares_integrity = $status_hash !== '' || $status_size > 0;
            if ($status_declares_integrity
                && (!hash_equals($status_hash, (string) ($download['sha256'] ?? ''))
                    || $status_size !== (int) ($download['size_bytes'] ?? 0))) {
                self::fail_remote_state($order_id, $obligation, 'fb_document_pdf_status_mismatch', 'integrity_review');
                self::clear_finalizer($order_id);
                return false;
            }

            $courtesy = $obligation['document_intent'] === 'courtesy';
            $relative = FB_Storage::plan_remote_pdf($order_id, $courtesy);
            if (!is_string($relative) || $relative === '') {
                return self::return_to_remote_pending($order_id, $obligation, 'fb_document_storage_plan_failed');
            }
            $obligation['state'] = 'adopting';
            $obligation['adoption_relative_path'] = $relative;
            $obligation['pdf_sha256'] = (string) $download['sha256'];
            $obligation['pdf_size_bytes'] = (int) $download['size_bytes'];
            $obligation['document_reference'] = $data['document_reference'];
            $obligation['last_error_code'] = '';
            $obligation['updated_at'] = self::now_mysql();
            if (!self::save_remote_obligation($order_id, $obligation)) {
                return false;
            }

            $path = FB_Storage::adopt_remote_pdf(
                (string) $download['pdf'],
                $order_id,
                $courtesy,
                $relative,
                $obligation['pdf_sha256'],
                $obligation['pdf_size_bytes']
            );
            if (!is_string($path) || $path === '') {
                $obligation['last_error_code'] = 'fb_document_storage_publish_failed';
                $obligation['finalize_scheduled_at'] = self::schedule_finalizer($order_id, self::FINALIZE_DELAY_SECONDS);
                self::save_remote_obligation($order_id, $obligation);
                return false;
            }
            return self::commit_remote_adoption($order_id, $obligation, $path);
        } finally {
            self::release_finalize_lock($order_id, $lock);
        }
    }

    /**
     * Reattach an existing Premium obligation to the finalizer.
     *
     * This boundary only validates local state and schedules work. It must not
     * submit, poll, download or adopt a document in the current request.
     *
     * @return array{status:string,scheduled_at:int}
     */
    public static function recover_remote_obligation($order_id, bool $automatic = false): array
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) {
            return ['status' => 'invalid', 'scheduled_at' => 0];
        }

        if (self::specialized_recovery_unavailable($order_id)) {
            return ['status' => 'pending_specialized', 'scheduled_at' => 0];
        }
        $read = self::read_remote_obligation($order_id);
        if (($read['status'] ?? '') === 'absent') {
            return ['status' => 'absent', 'scheduled_at' => 0];
        }
        if (($read['status'] ?? '') !== 'valid') {
            return ['status' => 'invalid', 'scheduled_at' => 0];
        }

        $obligation = self::normalize_remote_obligation($read['data']);
        $state = (string) $obligation['state'];
        if ($state === 'generated' && ($automatic || self::generated_output_is_valid($obligation))) {
            return ['status' => 'already_generated', 'scheduled_at' => 0];
        }
        if (in_array($state, self::REMOTE_TERMINAL_FAILURE, true)
            || $state === 'pending_reconciliation') {
            return ['status' => 'skipped_terminal', 'scheduled_at' => 0];
        }
        if (!in_array($state, ['remote_pending', 'finalizing', 'adopting', 'generated'], true)
            || $obligation['job_id'] === '') {
            return ['status' => 'invalid', 'scheduled_at' => 0];
        }

        $existing = self::finalizer_timestamp($order_id);
        $scheduled = self::schedule_finalizer($order_id, 0);
        if ($scheduled <= 0) {
            return ['status' => 'schedule_failed', 'scheduled_at' => 0];
        }

        return [
            'status' => $existing > 0 ? 'already_scheduled' : 'scheduled',
            'scheduled_at' => $scheduled,
        ];
    }

    /** Missing specialization never releases a previously reserved fiscal intent. */
    private static function specialized_recovery_unavailable(int $order_id): bool
    {
        if (class_exists(FB_VF_Facts::class, false)
            && class_exists(FB_VF_Operator_Context::class, false)
            && FB_VF_Operator_Context::available()) { return false; }
        $order = wc_get_order($order_id);
        return $order instanceof \WC_Order && $order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '';
    }

    /**
     * Re-arm an accepted job that failed only because the render-job contract
     * used by status/download was out of date.
     *
     * This boundary never performs HTTP, submits a document or changes its
     * immutable identity. It only persists the recoverable state and schedules
     * the existing finalizer.
     *
     * @return array{status:string,scheduled_at:int}
     */
    public static function recover_render_contract_failure($order_id): array
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) {
            return ['status' => 'invalid', 'scheduled_at' => 0];
        }

        $lock = self::acquire_finalize_lock($order_id);
        if ($lock === '') {
            return ['status' => 'busy', 'scheduled_at' => 0];
        }

        try {
            $read = self::read_remote_obligation($order_id);
            if (($read['status'] ?? '') !== 'valid') {
                return ['status' => (string) ($read['status'] ?? 'invalid'), 'scheduled_at' => 0];
            }

            $obligation = self::normalize_remote_obligation($read['data']);
            $state = (string) $obligation['state'];
            if ($state === 'generated' && self::generated_output_is_valid($obligation)) {
                return ['status' => 'already_generated', 'scheduled_at' => 0];
            }
            if (in_array($state, ['remote_pending', 'finalizing', 'adopting'], true)) {
                return ['status' => 'already_rearmed', 'scheduled_at' => self::finalizer_timestamp($order_id)];
            }
            if ($state !== 'failed'
                || (string) $obligation['last_error_code'] !== 'validation_failed'
                || !in_array((string) $obligation['receipt_status'], self::REMOTE_RECEIPT_SUCCESS, true)
                || (int) $obligation['attempt_count'] !== 1
                || (int) $obligation['finalize_attempt_count'] !== 1
                || preg_match('/^fbjob_[a-f0-9]{32}$/D', (string) $obligation['job_id']) !== 1
                || (string) $obligation['request_id'] === ''
                || (string) $obligation['document_id'] === ''
                || preg_match('/^sha256:[a-f0-9]{64}$/D', (string) $obligation['payload_hash']) !== 1
                || (string) $obligation['output_path'] !== ''
                || (string) $obligation['adoption_relative_path'] !== ''
                || self::finalizer_timestamp($order_id) > 0
                || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
                || (string) FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '') !== ''
                || (string) FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_path', true, '') !== '') {
                return ['status' => 'rejected', 'scheduled_at' => 0];
            }

            $failed = $obligation;
            $obligation['state'] = 'remote_pending';
            $obligation['last_error_code'] = '';
            $obligation['finalize_scheduled_at'] = 0;
            $obligation['updated_at'] = self::now_mysql();
            if (!self::save_remote_obligation($order_id, $obligation)) {
                return ['status' => 'persist_failed', 'scheduled_at' => 0];
            }

            $scheduled = self::schedule_finalizer($order_id, 0);
            if ($scheduled <= 0) {
                $failed['updated_at'] = self::now_mysql();
                self::save_remote_obligation($order_id, $failed);
                return ['status' => 'schedule_failed', 'scheduled_at' => 0];
            }

            $obligation['finalize_scheduled_at'] = $scheduled;
            $obligation['updated_at'] = self::now_mysql();
            if (!self::save_remote_obligation($order_id, $obligation)) {
                return ['status' => 'persist_failed', 'scheduled_at' => $scheduled];
            }

            return ['status' => 'scheduled', 'scheduled_at' => $scheduled];
        } finally {
            self::release_finalize_lock($order_id, $lock);
        }
    }

    /** Return a sanitized state for admin presentation without exposing data. */
    public static function remote_obligation_state($order_id): string
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) {
            return 'invalid';
        }
        $read = self::read_remote_obligation($order_id);
        if (($read['status'] ?? '') !== 'valid') {
            return (string) ($read['status'] ?? 'invalid');
        }
        return sanitize_key((string) ($read['data']['state'] ?? 'invalid'));
    }

    /** Explicit visual output operation; never another fiscal birth. */
    /** Persisted ownership determines the operation; a browser flag cannot select a lane. */
    private static function recovery_candidate(int $id): array
    {
        if ($id <= 0 || !current_user_can('manage_options')) { return []; }
        $order = FB_Order_Meta::get_order($id);
        if (!$order || !$order->has_status('completed') || FB_Local_Emission_Store::has($id)
            || $order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '') {
            return [];
        }
        $read = self::read_remote_obligation($id);
        if ($read['status'] !== 'valid' || $read['data']['document_intent'] !== 'courtesy') { return []; }
        return self::normalize_remote_obligation($read['data']);
    }

    private static function verified_recovery_request(int $id, array $previous): string
    {
        if (($previous['state'] ?? '') !== 'pending_reconciliation' || !empty($previous['output_operation'])
            || $previous['job_id'] !== '' || $previous['receipt_status'] !== '' || $previous['pdf_sha256'] !== ''
            || $previous['output_path'] !== '' || !FB_Connection_Credentials_Store::has_credentials()) {
            return '';
        }
        $reply = FB_Cerebro_Client::check_pdf_recovery(self::output_operation_payload($previous)['payload']);
        $data = $reply['data'] ?? [];
        $request = $data['output_request'] ?? '';
        if (empty($reply['ok']) || ($data['source_id'] ?? '') !== (string) $id
            || ($data['original_request'] ?? '') !== $previous['request_id']
            || ($data['document_id'] ?? '') !== $previous['document_id']
            || ($data['payload_hash'] ?? '') !== $previous['payload_hash']
            || !is_string($request) || preg_match('/^req_fbout_[a-f0-9]{32}$/D', $request) !== 1) {
            return '';
        }
        return $request;
    }

    public static function pdf_recovery_status(int $id): string
    {
        $ob = self::recovery_candidate($id);
        if (!$ob) { return ''; }
        if (!empty($ob['recovery_v1'])) {
            if ($ob['state'] === 'generated') { return 'generated'; }
            return in_array($ob['state'], self::REMOTE_ACTIVE, true) ? 'running' : 'pending';
        }
        if ($ob['state'] !== 'pending_reconciliation' || !empty($ob['output_operation'])) { return ''; }
        return self::verified_recovery_request($id, $ob) === '' ? 'pending' : 'available';
    }

    public static function recover_first_pdf(int $id): bool
    {
        if ($id <= 0 || !current_user_can('manage_options')) { return false; }
        $lock = self::acquire_finalize_lock($id);
        if ($lock === '') { return false; }
        try {
            $previous = self::recovery_candidate($id);
            $request = self::verified_recovery_request($id, $previous);
            if ($request === '' || !FB_Storage::private_pdf_ready(true)) { return false; }
            $order = FB_Order_Meta::get_order($id);
            $order->update_meta_data('_dacar_fb_original_recovery_v1', $previous);
            if (!$order->save()) { return false; }
            $order->read_meta_data(true);
            if ($order->get_meta('_dacar_fb_original_recovery_v1', true) !== $previous) { return false; }
            $next = $previous;
            $next['original_request_id'] = $previous['request_id'];
            $next['request_id'] = $request;
            $next['output_operation'] = true;
            $next['recovery_v1'] = true;
            $next['state'] = 'pending_retry';
            $next['attempt_count'] = 0;
            $next['last_error_code'] = '';
            // The common sender saves and re-reads this identity before transport.
            return self::send_remote_attempt($id, $next, self::output_operation_payload($next), true);
        } finally {
            self::release_finalize_lock($id, $lock);
        }
    }

    public static function can_regenerate_invoice($order_id): bool
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0 || !current_user_can('manage_options')) { return false; }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order || $order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '') { return false; }
        $read = self::read_remote_obligation($order_id);
        if ($read['status'] === 'absent') {
            return FB_Module_Access::billing('pdf.regenerate_single')
                && FB_Billing_Regeneration::can_regenerate($order_id);
        }
        if ($read['status'] !== 'valid') { return false; }
        $e = FB_Entitlement_Provider::effective_entitlement();
        return ($e['connection_state'] ?? '') === 'active'
            && ($e['capabilities']['render.cloud_enabled'] ?? false) === true
            && ($e['capabilities']['pdf.regenerate_single'] ?? false) === true;
    }

    /** Switch between verified copies without changing the last render receipt. */
    public static function restore_cloud_invoice_version(int $order_id, string $version)
    {
        if (!FB_Module_Access::billing('pdf.version_restore') || !current_user_can('manage_options')) {
            return false;
        }
        $lock = self::acquire_finalize_lock($order_id);
        if ($lock === '') {
            return false;
        }
        try {
            $read = self::read_remote_obligation($order_id);
            $order = FB_Order_Meta::get_order($order_id);
            if (!$order || $read['status'] !== 'valid' || $read['data']['state'] !== 'generated') {
                return false;
            }
            $obligation = $order->get_meta(self::REMOTE_OBLIGATION_META, true);
            $history = FB_Storage::cloud_output_history($order, $obligation);
            $path = FB_Storage::resolve_cloud_invoice_version($order_id, $version);
            if ($history === null || !is_string($path) || $path === '') {
                return false;
            }
            $job = substr($version, strlen('cloud-'));
            if ($history['active'] === $job) {
                return $path;
            }
            $history['active'] = $job;
            $obligation['output_versions'] = $history;
            $order->update_meta_data(self::REMOTE_OBLIGATION_META, $obligation);
            $order->save_meta_data();
            $order->read_meta_data(true);
            return $order->get_meta(self::REMOTE_OBLIGATION_META, true) === $obligation ? $path : false;
        } finally {
            self::release_finalize_lock($order_id, $lock);
        }
    }

    public static function regenerate_invoice($order_id)
    {
        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) { return false; }
        if (!self::can_regenerate_invoice($order_id)) { return false; }
        $read = self::read_remote_obligation($order_id);
        if ($read['status'] === 'absent') { return self::regenerate_local_invoice($order_id); }
        if ($read['status'] !== 'valid' || !current_user_can('manage_options')) { return false; }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order || $order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '') { return false; }
        $lock = self::acquire_finalize_lock($order_id);
        if ($lock === '') { return false; }
        try {
            $read = self::read_remote_obligation($order_id);
            if ($read['status'] !== 'valid') { return false; }
            $previous = self::normalize_remote_obligation($read['data']);
            // A repeated click while pending recovers the same operation.
            // An explicit retry after a rejected, unreceipted dispatch uses the
            // frozen document output route; it never submits another invoice.
            $rejected_without_receipt = $previous['state'] === 'failed'
                && ($previous['last_error_code'] ?? '') === 'fb_document_dispatch_rejected'
                && ($previous['job_id'] ?? '') === '';
            if (!empty($previous['recovery_v1']) && $previous['state'] !== 'generated') { return false; }
            if ($previous['state'] !== 'generated' && !$rejected_without_receipt) {
                return self::dispatch_existing_remote($order_id, $previous, self::CONTEXT_AUTOMATIC_RETRY);
            }
            if (!FB_Storage::private_pdf_ready($previous['document_intent'] === 'courtesy')) {
                return false;
            }
            $next = $previous;
            $next['output_operation'] = true;
            $next['original_request_id'] = $previous['original_request_id'] ?? $previous['request_id'];
            unset($next['recovery_v1']);
            $next['request_id'] = 'req_fbout_' . bin2hex(random_bytes(16));
            $next['state'] = 'pending_retry';
            foreach (['attempt_count', 'finalize_attempt_count', 'finalize_scheduled_at', 'retry_scheduled_at', 'pdf_size_bytes'] as $key) { $next[$key] = 0; }
            foreach (['job_id', 'receipt_status', 'pdf_sha256', 'adoption_relative_path', 'output_path', 'last_error_code', 'last_finalize_at'] as $key) { $next[$key] = ''; }
            $next['document_reference'] = [];
            // Carry the current selection and history across the pending job.
            $history = FB_Storage::cloud_output_history($order, $previous);
            if ($history !== null) {
                $next['output_versions'] = $history;
            } else {
                $order->update_meta_data('_dacar_fb_previous_remote_output_v1', $previous);
                if (!$order->save()) { return false; }
            }
            self::clear_retry($order_id);
            self::clear_finalizer($order_id);
            return self::send_remote_attempt($order_id, $next, self::output_operation_payload($next), true);
        } finally {
            self::release_finalize_lock($order_id, $lock);
        }
    }

    private static function output_operation_payload(array $obligation): array
    {
        return ['ok' => true, 'request_id' => $obligation['request_id'],
            'payload' => ['document_id' => $obligation['document_id'], 'payload_hash' => $obligation['payload_hash']]];
    }

    /**
     * Compatibility entry point for the separate Billing add-on.
     */
    public static function regenerate_local_invoice($order_id)
    {
        return FB_Module_Access::billing('pdf.regenerate_single')
            ? FB_Billing_Regeneration::regenerate_local_invoice($order_id) : false;
    }

    private static function dispatch($order_id, string $context)
    {
        $vf_order = function_exists('wc_get_order') ? wc_get_order((int) $order_id) : false;
        if ($vf_order instanceof \WC_Order && $vf_order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '') {
            return false; // Cannot degrade a reserved facts intent into local/legacy emission.
        }

        $order_id = self::valid_order_id($order_id);
        if ($order_id <= 0) {
            return false;
        }

        $remote = self::read_remote_obligation($order_id);
        if ($remote['status'] === 'invalid') {
            self::set_generation_status($order_id, 'identity_conflict', 'fb_document_remote_state_invalid');
            self::clear_retry($order_id);
            self::add_failure_note_once($order_id);
            self::log('error', 'remote_obligation_invalid', ['order_id' => $order_id]);
            return false;
        }

        // A captured local birth keeps its lane when the account is connected later.
        // Never submit that same identity again as a new cloud document.
        if ($vf_order instanceof \WC_Order && FB_Local_Emission_Store::has($order_id)) {
            if ($remote['status'] === 'valid') {
                self::set_generation_status($order_id, 'identity_conflict', 'local_emission_remote_conflict');
                self::clear_retry($order_id);
                return false;
            }
            return self::dispatch_local($order_id, $context);
        }

        // A pending minimal request without a snapshot is still a first issue.
        if ($remote['status'] === 'absent' && !FB_Settings::issuer_ready()
            && self::resolve_existing_invoice_path($order_id) === '') {
            if ($vf_order instanceof \WC_Order
                && $vf_order->get_meta(self::GENERATION_ERROR_META, true) !== 'fb_issuer_incomplete') {
                $vf_order->add_order_note(_x('Document not issued. Complete the business details in Facturas Bonitas > General and review this order.', 'plugin interface', 'dacar-digital-facturas-bonitas'));
            }
            self::set_generation_status($order_id, 'blocked', 'fb_issuer_incomplete');
            self::clear_retry($order_id);
            return false;
        }

        if ($vf_order instanceof \WC_Order && FB_Minimal_Recovery::has($vf_order)) {
            return $remote['status'] === 'absent' && FB_Minimal_Recovery::can_retry()
                ? self::dispatch_local($order_id, $context, true)
                : false;
        }

        if ($remote['status'] === 'valid') {
            return self::dispatch_existing_remote($order_id, $remote['data'], $context);
        }

        $lane = self::document_lane();
        if ($lane === 'local_free') {
            return self::dispatch_local($order_id, $context);
        }
        $use_minimal = (FB_Settings::get()['document']['pdf_output'] ?? '') === 'minimal';
        $connected_local_only = $use_minimal
            && (FB_Entitlement_Provider::document_lane()['reason'] ?? '') === 'premium_cloud_disabled';
        if ($lane === 'remote_premium' || $connected_local_only) {
            if (!class_exists(FB_Document_State_Coordinator::class)) {
                self::set_generation_status($order_id, 'blocked', 'fb_document_state_coordinator_unavailable');
                self::add_failure_note_once($order_id);
                return false;
            }
            $ready = FB_Document_State_Coordinator::ensure_ready(false);
            if (empty($ready['ok'])) {
                $cause = (string) ($ready['error_code'] ?? 'fb_document_state_unavailable');
                if ($use_minimal && in_array($cause, [
                    'transport_connection_failed', 'transport_request_blocked', 'fb_document_state_busy',
                    'fb_numbering_transfer_unavailable',
                ], true) && FB_Minimal_Recovery::remember($order_id)) {
                    return false;
                }
                self::set_generation_status(
                    $order_id,
                    'blocked',
                    (string) ($ready['error_code'] ?? 'fb_document_state_unavailable')
                );
                self::add_failure_note_once($order_id);
                self::log('warning', 'document_state_not_ready', [
                    'order_id' => $order_id,
                    'error_code' => (string) ($ready['error_code'] ?? ''),
                ]);
                return false;
            }
            if (self::resolve_existing_invoice_path($order_id) !== '') {
                self::set_generation_status($order_id, 'integrity_review', 'existing_free_output_under_premium_lane');
                self::add_failure_note_once($order_id);
                self::log('error', 'existing_free_output_under_premium_lane', ['order_id' => $order_id]);
                return false;
            }
            if ($use_minimal) {
                $intent = self::resolve_document_intent($order_id);
                if (!empty($intent['ok']) && in_array($intent['document_intent'], ['simplified', 'courtesy'], true)) {
                    return self::dispatch_local($order_id, $context, true);
                }
            }
            if ($connected_local_only) {
                self::set_generation_status($order_id, 'blocked', 'document_lane_blocked');
                return false;
            }
            try {
                return FB_Local_Emission_Store::locked($order_id, static function () use ($order_id): bool {
                    return !FB_Local_Emission_Store::has($order_id)
                        && !FB_Minimal_Recovery::has(FB_Local_Emission_Store::order($order_id))
                        && self::start_remote_obligation($order_id);
                });
            } catch (\RuntimeException $error) {
                self::set_generation_status($order_id, 'pending', $error->getMessage());
                return false;
            }
        }

        if ($use_minimal && $lane === 'blocked'
            && in_array(FB_Entitlement_Provider::connection_state(), ['grace', 'degraded'], true)
            && FB_Minimal_Recovery::remember($order_id)) {
            return false;
        }
        self::set_generation_status($order_id, 'blocked', 'document_lane_blocked');
        self::add_failure_note_once($order_id);
        self::log('warning', 'document_lane_blocked', ['order_id' => $order_id]);
        return false;
    }

    private static function dispatch_local(int $order_id, string $context, bool $central_number = false)
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Invoice')) {
            return false;
        }

        if ($context !== self::CONTEXT_AUTOMATIC_RETRY && self::resolve_existing_invoice_path($order_id) !== '') {
            self::log('info', 'skip_existing_invoice', ['order_id' => $order_id]);
            return true;
        }

        $result = FB_Invoice::generate_invoice_for_order($order_id, false, $central_number);
        if ($result) {
            self::clear_retry($order_id);
            return $result;
        }

        $cause = (string) FB_Order_Meta::get($order_id, '_dacar_fb_invoice_generation_error', true, '');
        if ($cause === 'fb_issuer_incomplete' || strpos($cause, 'fb_minimal_wait_') === 0) {
            self::clear_retry($order_id);
            return false;
        }
        if (in_array($cause, ['local_product_limit_exceeded', 'local_contract_invalid', 'local_contract_identity_invalid',
            'local_contract_identity_conflict', 'local_contract_historical_unverifiable', 'local_contract_history_conflict',
            'local_contract_template_invalid', 'local_contract_template_unverifiable', 'local_contract_hash_invalid',
            'local_contract_payload_identity_mismatch', 'local_contract_payload_invalid', 'local_contract_date_invalid',
            'local_contract_visual_invalid', 'local_contract_policy_blocked', 'local_contract_remote_obligation',
            'local_contract_numeric_authority_missing', 'local_i18n_numeric_authority_missing', 'local_builder_html_invalid',
            'local_builder_payload_empty', 'local_template_unavailable',
            'local_emission_historical_source_missing', 'local_emission_invalid', 'local_emission_hash_invalid',
            'local_numbering_transferred_to_cerebro', 'fb_numbering_transfer_reconciliation_required', 'local_generic_pending_review',
            'fb_local_document_receipt_invalid', 'fb_local_document_amount_mismatch', 'fb_local_document_issuer_mismatch',
            'local_emission_assignment_conflict', 'local_emission_presentation_conflict', 'local_output_identity_conflict',
            'local_emission_identity_conflict', 'local_emission_assignment_invalid', 'local_emission_state_invalid', 'local_output_descriptor_invalid',
            'local_output_integrity_failed', 'local_output_committed_invalid', 'local_output_symlink'], true)) {
            if (FB_Minimal_Recovery::can_retry() && FB_Minimal_Recovery::mark_review($order_id, $cause)) {
                self::clear_retry($order_id);
                return false;
            }
            self::set_generation_status($order_id, 'failed', $cause);
            self::clear_retry($order_id);
            self::add_failure_note_once($order_id);
            return false;
        }
        if ($context === self::CONTEXT_AUTOMATIC_RETRY) {
            self::mark_terminal_failure($order_id, $cause !== '' ? $cause : 'retry_generation_failed');
            self::clear_retry($order_id);
            return false;
        }

        if (self::schedule_retry($order_id, 'generation_failed') > 0) {
            self::set_generation_status($order_id, 'pending', $cause);
        } else {
            self::mark_terminal_failure($order_id, $cause !== '' ? $cause : 'retry_schedule_failed');
        }

        return false;
    }

    private static function dispatch_existing_remote(int $order_id, array $obligation, string $context): bool
    {
        $obligation = self::normalize_remote_obligation($obligation);
        $state = (string) $obligation['state'];
        if (in_array($state, self::REMOTE_TERMINAL_SUCCESS, true)) {
            self::clear_retry($order_id);
            return true;
        }
        if (in_array($state, self::REMOTE_TERMINAL_FAILURE, true) || $state === 'pending_reconciliation') {
            self::clear_retry($order_id);
            return false;
        }
        if (in_array($state, ['remote_pending', 'finalizing', 'adopting'], true)) {
            self::clear_retry($order_id);
            self::schedule_finalizer($order_id, 0);
            return false;
        }
        if (!in_array($state, self::REMOTE_ACTIVE, true)) {
            self::fail_remote_state($order_id, $obligation, 'fb_document_remote_state_invalid');
            return false;
        }

        if ($context !== self::CONTEXT_AUTOMATIC_RETRY) {
            self::log('info', 'remote_obligation_already_pending', [
                'order_id' => $order_id,
                'state' => $state,
            ]);
            return false;
        }

        if ((int) $obligation['attempt_count'] >= self::MAX_AUTOMATIC_ATTEMPTS) {
            $obligation['state'] = 'pending_reconciliation';
            $obligation['last_error_code'] = 'fb_document_retry_limit_reached';
            self::save_remote_obligation($order_id, $obligation);
            self::clear_retry($order_id);
            self::add_failure_note_once($order_id);
            return false;
        }

        if (!empty($obligation['output_operation'])) {
            return self::send_remote_attempt($order_id, $obligation, self::output_operation_payload($obligation));
        }

        $built = self::build_remote_document(
            $order_id,
            (string) $obligation['document_intent'],
            (string) $obligation['document_birth_at'],
            isset($obligation['document_i18n']) ? $obligation['document_i18n'] : [],
            false,
            isset($obligation['document_pricing']) ? $obligation['document_pricing'] : []
        );
        if (empty($built['ok']) || !self::same_remote_identity($obligation, $built)) {
            // A previously accepted request may have used the old Woo tax
            // reader. Replay it only if the entire original identity/hash fits.
            $legacy = self::build_remote_document(
                $order_id,
                (string) $obligation['document_intent'],
                (string) $obligation['document_birth_at'],
                isset($obligation['document_i18n']) ? $obligation['document_i18n'] : [],
                true,
                isset($obligation['document_pricing']) ? $obligation['document_pricing'] : []
            );
            if (!empty($legacy['ok']) && self::same_remote_identity($obligation, $legacy)) {
                $built = $legacy;
            }
        }

        if (empty($built['ok'])) {
            self::fail_remote_state(
                $order_id,
                $obligation,
                (string) ($built['error_code'] ?? 'fb_document_payload_invalid')
            );
            return false;
        }

        if (!self::same_remote_identity($obligation, $built)) {
            self::fail_remote_state($order_id, $obligation, 'fb_document_identity_conflict', 'identity_conflict');
            return false;
        }

        return self::send_remote_attempt($order_id, $obligation, $built);
    }

    private static function start_remote_obligation(int $order_id): bool
    {
        // Only a new remote birth passes here. Accepted obligations retain their
        // frozen identity, including historical documents with more items.
        if (self::block_new_document_over_item_limit($order_id)) {
            return false;
        }
        $intent = self::resolve_document_intent($order_id);
        if (empty($intent['ok'])) {
            self::mark_terminal_failure($order_id, (string) ($intent['error_code'] ?? 'document_policy_blocked'));
            return false;
        }

        if (!FB_Storage::private_pdf_ready($intent['document_intent'] === 'courtesy')) {
            self::set_generation_status($order_id, 'failed', 'fb_document_private_storage_unavailable');
            return false;
        }
        $built = self::build_remote_document($order_id, (string) $intent['document_intent']);
        if (empty($built['ok'])) {
            self::mark_terminal_failure(
                $order_id,
                (string) ($built['error_code'] ?? 'fb_document_payload_invalid')
            );
            return false;
        }

        $payload = $built['payload'];
        $birth_at = isset($payload['order']['completed_at']) ? trim((string) $payload['order']['completed_at']) : '';
        if ($birth_at === '') {
            self::mark_terminal_failure($order_id, 'fb_document_birth_at_invalid');
            return false;
        }

        $obligation = [
            'schema_version' => self::REMOTE_SCHEMA,
            'lane' => 'remote_premium',
            'state' => 'submitting',
            'document_birth_at' => $birth_at,
            'document_i18n' => $payload['order']['document_i18n'],
            'document_pricing' => $payload['order']['document_pricing'],
            'document_intent' => (string) $intent['document_intent'],
            'request_id' => (string) $built['request_id'],
            'document_id' => (string) $payload['document_id'],
            'payload_hash' => (string) $payload['payload_hash'],
            'attempt_count' => 0,
            'retry_scheduled_at' => 0,
            'last_attempt_at' => '',
            'receipt_status' => '',
            'job_id' => '',
            'finalize_attempt_count' => 0,
            'finalize_scheduled_at' => 0,
            'last_finalize_at' => '',
            'adoption_relative_path' => '',
            'pdf_sha256' => '',
            'pdf_size_bytes' => 0,
            'document_reference' => [],
            'output_path' => '',
            'last_error_code' => '',
            'updated_at' => self::now_mysql(),
        ];

        return self::send_remote_attempt($order_id, $obligation, $built, true);
    }

    private static function send_remote_attempt(
        int $order_id,
        array $obligation,
        array $built,
        bool $new_obligation = false
    ): bool {
        $scheduled_at = self::schedule_retry($order_id, 'remote_recovery_prearmed');
        if ($scheduled_at <= 0) {
            if (!$new_obligation) {
                self::fail_remote_state($order_id, $obligation, 'fb_document_retry_schedule_failed');
            } else {
                self::mark_terminal_failure($order_id, 'fb_document_retry_schedule_failed');
            }
            return false;
        }

        $obligation['state'] = 'submitting';
        $obligation['attempt_count'] = (int) $obligation['attempt_count'] + 1;
        $obligation['retry_scheduled_at'] = $scheduled_at;
        $obligation['last_attempt_at'] = self::now_mysql();
        $obligation['last_error_code'] = '';
        $obligation['updated_at'] = self::now_mysql();

        if (!self::save_remote_obligation($order_id, $obligation)) {
            self::clear_retry($order_id);
            self::mark_terminal_failure($order_id, 'fb_document_remote_state_persist_failed');
            return false;
        }

        $persisted = self::read_remote_obligation($order_id);
        $confirmed_retry = self::retry_timestamp($order_id);
        if ($persisted['status'] !== 'valid'
            || !self::same_remote_identity($persisted['data'], $built)
            || (int) $persisted['data']['attempt_count'] !== (int) $obligation['attempt_count']
            || $confirmed_retry <= 0) {
            self::clear_retry($order_id);
            self::fail_remote_state($order_id, $obligation, 'fb_document_remote_recovery_unconfirmed');
            return false;
        }

        if (!class_exists(FB_Cerebro_Client::class)) {
            self::fail_remote_state($order_id, $obligation, 'fb_document_client_unavailable');
            return false;
        }

        if (!empty($obligation['recovery_v1'])) {
            $result = FB_Cerebro_Client::recover_pdf($built['payload'], (string) $built['request_id']);
        } elseif (!empty($obligation['output_operation'])) {
            $result = FB_Cerebro_Client::document_regenerate($built['payload'], (string) $built['request_id']);
        } else {
            $result = FB_Cerebro_Client::document_submit($built['payload'], (string) $built['request_id']);
        }
        return self::handle_remote_result($order_id, $obligation, $result);
    }

    private static function handle_remote_result(int $order_id, array $obligation, array $result): bool
    {
        if (!empty($result['ok']) && self::valid_remote_receipt($obligation, $result)) {
            $data = $result['data'];
            $obligation['state'] = 'remote_pending';
            $obligation['receipt_status'] = sanitize_key((string) $data['status']);
            $obligation['job_id'] = sanitize_text_field((string) $data['job_id']);
            $obligation['finalize_attempt_count'] = 0;
            $obligation['finalize_scheduled_at'] = 0;
            $obligation['last_error_code'] = '';
            $obligation['updated_at'] = self::now_mysql();
            if (!self::save_remote_obligation($order_id, $obligation)) {
                return false;
            }
            self::clear_retry($order_id);
            $scheduled = self::schedule_finalizer($order_id, 0);
            if ($scheduled <= 0) {
                $obligation['last_error_code'] = 'fb_document_finalizer_schedule_failed';
                self::save_remote_obligation($order_id, $obligation);
                return false;
            }
            $obligation['finalize_scheduled_at'] = $scheduled;
            self::save_remote_obligation($order_id, $obligation);
            self::log('info', 'remote_document_submitted', [
                'order_id' => $order_id,
                'receipt_status' => $obligation['receipt_status'],
            ]);
            return true;
        }

        $error_code = !empty($result['ok'])
            ? 'fb_document_receipt_invalid'
            : sanitize_key((string) ($result['error_code'] ?? 'fb_document_submit_failed'));
        $retryable = !empty($result['ok']) ? true : self::is_retryable_result($result);

        $obligation['last_error_code'] = $error_code;
        $obligation['updated_at'] = self::now_mysql();
        if ($retryable) {
            if ((int) $obligation['attempt_count'] >= self::MAX_AUTOMATIC_ATTEMPTS) {
                $obligation['state'] = 'pending_reconciliation';
                self::save_remote_obligation($order_id, $obligation);
                self::clear_retry($order_id);
                self::add_failure_note_once($order_id);
            } else {
                $obligation['state'] = 'pending_retry';
                self::save_remote_obligation($order_id, $obligation);
            }
            return false;
        }

        $obligation['state'] = 'failed';
        self::save_remote_obligation($order_id, $obligation);
        self::clear_retry($order_id);
        self::add_failure_note_once($order_id);
        return false;
    }

    private static function valid_remote_receipt(array $obligation, array $result): bool
    {
        $status_code = (int) ($result['status_code'] ?? 0);
        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        return $status_code >= 200
            && $status_code < 300
            && (string) ($result['request_id'] ?? '') === (string) $obligation['request_id']
            && in_array((string) ($data['status'] ?? ''), self::REMOTE_RECEIPT_SUCCESS, true)
            && (string) ($data['document_id'] ?? '') === (string) $obligation['document_id']
            && (string) ($data['payload_hash'] ?? '') === (string) $obligation['payload_hash']
            && preg_match('/^fbjob_[a-f0-9]{32}$/D', (string) ($data['job_id'] ?? '')) === 1;
    }

    private static function is_retryable_result(array $result): bool
    {
        $response = isset($result['response']) && is_array($result['response']) ? $result['response'] : [];
        $error = isset($response['error']) && is_array($response['error']) ? $response['error'] : [];
        if (array_key_exists('retryable', $error) && is_bool($error['retryable'])) {
            return $error['retryable'];
        }

        $local_terminal = [
            'fb_client_version_invalid',
            'fb_connection_credentials_missing',
            'fb_document_request_id_invalid',
            'fb_connection_request_invalid',
        ];
        return !in_array((string) ($result['error_code'] ?? ''), $local_terminal, true);
    }

    private static function resolve_document_intent(int $order_id): array
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Policy')) {
            return ['ok' => false, 'error_code' => 'document_policy_unavailable'];
        }
        $decision = FB_Document_Policy::resolve_for_woocommerce($order_id);
        if (!is_array($decision) || ($decision['decision_status'] ?? '') === 'blocked') {
            return [
                'ok' => false,
                'error_code' => sanitize_key((string) ($decision['error_code'] ?? 'document_policy_blocked')),
            ];
        }

        $map = [
            'simplified_invoice' => 'simplified',
            'standard_invoice' => 'normal',
            'courtesy_document' => 'courtesy',
            'rectified_invoice' => 'rectified',
        ];
        $type = sanitize_key((string) ($decision['document_type'] ?? ''));
        if (!isset($map[$type])) {
            return ['ok' => false, 'error_code' => 'fb_document_intent_invalid'];
        }

        return ['ok' => true, 'document_intent' => $map[$type]];
    }

    /** Visible message shared by the order note and its admin panel. */
    public static function item_limit_message(int $count): string
    {
        return sprintf(
            /* translators: 1: maximum supported product lines, 2: product lines in the order. */
            _x('This document supports a maximum of %1$d items. The order has %2$d; no PDF has been generated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            15,
            $count
        );
    }

    private static function block_new_document_over_item_limit(int $order_id): bool
    {
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order || !method_exists($order, 'get_items')) {
            return false; // The existing payload validation rejects a missing order.
        }
        $count = count($order->get_items('line_item'));
        $code = 'premium_max_items_exceeded';
        $previous_code = (string) $order->get_meta('_dacar_fb_generation_blocked_code', true);
        if ($count <= 15) {
            if ($previous_code === $code) {
                foreach (['code', 'message', 'items_count', 'max_items', 'at'] as $suffix) {
                    $order->delete_meta_data('_dacar_fb_generation_blocked_' . $suffix);
                }
                $order->delete_meta_data(self::GENERATION_FAILURE_NOTED_META);
                $order->save();
            }
            return false;
        }
        $message = self::item_limit_message($count);
        $same_block = $previous_code === $code
            && (int) $order->get_meta('_dacar_fb_generation_blocked_items_count', true) === $count;
        if (!$same_block && method_exists($order, 'add_order_note')) {
            $order->add_order_note($message);
        }
        $order->update_meta_data('_dacar_fb_generation_blocked_code', $code);
        $order->update_meta_data('_dacar_fb_generation_blocked_message', $message);
        $order->update_meta_data('_dacar_fb_generation_blocked_items_count', $count);
        $order->update_meta_data('_dacar_fb_generation_blocked_max_items', 15);
        $order->update_meta_data('_dacar_fb_generation_blocked_at', self::now_mysql());
        $order->save();
        self::set_generation_status($order_id, 'blocked', $code);
        self::clear_retry($order_id);
        return true;
    }

    private static function build_remote_document(
        int $order_id,
        string $intent,
        ?string $document_birth_at = null,
        ?array $document_i18n = null,
        bool $legacy_tax_breakdown = false,
        ?array $document_pricing = null
    ): array {
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Submit_Payload')) {
            return ['ok' => false, 'error_code' => 'fb_document_payload_builder_unavailable'];
        }
        return FB_Document_Submit_Payload::from_woo_order(
            $order_id,
            $intent,
            null,
            null,
            null,
            $document_birth_at,
            $document_i18n,
            $legacy_tax_breakdown,
            $document_pricing
        );
    }

    private static function same_remote_identity(array $obligation, array $built): bool
    {
        $payload = isset($built['payload']) && is_array($built['payload']) ? $built['payload'] : [];
        return (!empty($obligation['output_operation']) || (string) ($obligation['document_intent'] ?? '') === (string) ($payload['document_intent'] ?? ''))
            && (string) ($obligation['request_id'] ?? '') === (string) ($built['request_id'] ?? '')
            && (string) ($obligation['document_id'] ?? '') === (string) ($payload['document_id'] ?? '')
            && (string) ($obligation['payload_hash'] ?? '') === (string) ($payload['payload_hash'] ?? '');
    }

    protected static function read_remote_obligation(int $order_id): array
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return ['status' => 'invalid', 'data' => []];
        }
        $raw = FB_Order_Meta::get($order_id, self::REMOTE_OBLIGATION_META, true, null);
        if ($raw === null || $raw === '' || $raw === []) {
            return ['status' => 'absent', 'data' => []];
        }
        if (!is_array($raw)) {
            return ['status' => 'invalid', 'data' => []];
        }
        $raw = self::normalize_remote_obligation($raw);
        if (!self::valid_remote_obligation($raw)) {
            return ['status' => 'invalid', 'data' => []];
        }
        return ['status' => 'valid', 'data' => $raw];
    }

    private static function normalize_remote_obligation(array $value): array
    {
        if (in_array((string) ($value['state'] ?? ''), self::REMOTE_RECEIPT_SUCCESS, true)) {
            $value['receipt_status'] = (string) $value['state'];
            $value['state'] = 'remote_pending';
        }
        $defaults = [
            'finalize_attempt_count' => 0,
            'finalize_scheduled_at' => 0,
            'last_finalize_at' => '',
            'adoption_relative_path' => '',
            'pdf_sha256' => '',
            'pdf_size_bytes' => 0,
            'document_reference' => [],
            'output_path' => '',
        ];
        foreach ($defaults as $key => $default) {
            if (!array_key_exists($key, $value)) {
                $value[$key] = $default;
            }
        }
        return $value;
    }

    private static function valid_remote_obligation(array $value): bool
    {
        if (array_key_exists('recovery_v1', $value) &&
            ($value['recovery_v1'] !== true || empty($value['output_operation']) || ($value['document_intent'] ?? '') !== 'courtesy')) {
            return false;
        }
        if (array_key_exists('output_operation', $value) &&
            ($value['output_operation'] !== true ||
             preg_match('/^req_fbout_[a-f0-9]{32}$/D', (string) ($value['request_id'] ?? '')) !== 1 ||
             !is_string($value['original_request_id'] ?? null) || $value['original_request_id'] === '')) { return false; }
        if (array_key_exists('document_pricing', $value)
            && (!is_array($value['document_pricing']) || !FB_Document_Submit_Payload::valid_pricing($value['document_pricing']))) {
            return false;
        }
        if (array_key_exists('document_i18n', $value)) {
            if (!is_array($value['document_i18n'])) { return false; }
            try { FB_Premium_Document_I18n::validate($value['document_i18n']); }
            catch (\Throwable $error) { return false; }
        }
        $required_strings = [
            'schema_version', 'lane', 'state', 'document_birth_at', 'document_intent',
            'request_id', 'document_id', 'payload_hash', 'last_attempt_at',
            'receipt_status', 'job_id', 'last_error_code', 'updated_at',
        ];
        foreach ($required_strings as $key) {
            if (!array_key_exists($key, $value) || !is_string($value[$key])) {
                return false;
            }
        }
        if (!array_key_exists('attempt_count', $value) || !is_int($value['attempt_count'])) {
            return false;
        }
        if (!array_key_exists('retry_scheduled_at', $value) || !is_int($value['retry_scheduled_at'])) {
            return false;
        }
        foreach (['finalize_attempt_count', 'finalize_scheduled_at', 'pdf_size_bytes'] as $key) {
            if (!array_key_exists($key, $value) || !is_int($value[$key]) || $value[$key] < 0) {
                return false;
            }
        }
        foreach (['last_finalize_at', 'adoption_relative_path', 'pdf_sha256', 'output_path'] as $key) {
            if (!array_key_exists($key, $value) || !is_string($value[$key])) {
                return false;
            }
        }
        if (!isset($value['document_reference']) || !is_array($value['document_reference'])) {
            return false;
        }
        if ($value['schema_version'] !== self::REMOTE_SCHEMA || $value['lane'] !== 'remote_premium') {
            return false;
        }
        $states = array_merge(self::REMOTE_ACTIVE, self::REMOTE_TERMINAL_SUCCESS, self::REMOTE_TERMINAL_FAILURE, ['pending_reconciliation']);
        if (!in_array($value['state'], $states, true)) {
            return false;
        }
        if (!in_array($value['document_intent'], ['normal', 'simplified', 'courtesy', 'rectified'], true)) {
            return false;
        }
        return $value['document_birth_at'] !== ''
            && $value['request_id'] !== ''
            && $value['document_id'] !== ''
            && preg_match('/^sha256:[a-f0-9]{64}$/', $value['payload_hash']) === 1
            && $value['attempt_count'] >= 0
            && ($value['job_id'] === '' || preg_match('/^fbjob_[a-f0-9]{32}$/D', $value['job_id']) === 1)
            && ($value['pdf_sha256'] === '' || preg_match('/^[a-f0-9]{64}$/D', $value['pdf_sha256']) === 1)
            && ($value['adoption_relative_path'] === '' || preg_match('/^[a-f0-9]{32}\.pdf$/D', $value['adoption_relative_path']) === 1);
    }

    private static function save_remote_obligation(int $order_id, array $obligation): bool
    {
        $obligation = self::normalize_remote_obligation($obligation);
        if (!self::valid_remote_obligation($obligation) || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return false;
        }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order) {
            return false;
        }

        $order->update_meta_data(self::REMOTE_OBLIGATION_META, $obligation);
        $order->update_meta_data(self::GENERATION_STATUS_META, sanitize_key((string) $obligation['state']));
        if ($obligation['last_error_code'] !== '') {
            $order->update_meta_data(self::GENERATION_ERROR_META, sanitize_key((string) $obligation['last_error_code']));
        } else {
            $order->delete_meta_data(self::GENERATION_ERROR_META);
        }
        $order->update_meta_data(self::GENERATION_UPDATED_META, self::now_mysql());
        return (bool) $order->save();
    }

    private static function fail_remote_state(
        int $order_id,
        array $obligation,
        string $error_code,
        string $state = 'failed'
    ): void {
        $obligation['state'] = $state;
        $obligation['last_error_code'] = sanitize_key($error_code);
        $obligation['updated_at'] = self::now_mysql();
        self::save_remote_obligation($order_id, $obligation);
        self::clear_retry($order_id);
        self::add_failure_note_once($order_id);
        self::log('error', 'remote_document_failed', [
            'order_id' => $order_id,
            'reason' => $obligation['last_error_code'],
        ]);
    }

    private static function status_matches_obligation(array $obligation, array $data): bool
    {
        $reference = isset($data['document_reference']) && is_array($data['document_reference'])
            ? $data['document_reference']
            : [];
        $type_by_intent = [
            'normal' => 'standard_invoice',
            'simplified' => 'simplified_invoice',
            'courtesy' => 'courtesy_document',
            'rectified' => 'rectified_invoice',
        ];
        $scope = $obligation['document_intent'] === 'courtesy' ? 'non_fiscal' : 'fiscal_candidate';
        $state = (string) ($data['status'] ?? '');

        if ((string) ($data['job_id'] ?? '') !== $obligation['job_id']
            || (string) ($data['request_id'] ?? '') !== $obligation['request_id']) {
            return false;
        }
        if ($state !== 'completed') {
            return true;
        }
        return (string) ($reference['document_id'] ?? '') === $obligation['document_id']
            && (string) ($reference['request_id'] ?? '') === $obligation['request_id']
            && (string) ($reference['document_type'] ?? '') === ($type_by_intent[$obligation['document_intent']] ?? '')
            && (string) ($reference['document_scope'] ?? '') === $scope
            && trim((string) ($reference['number'] ?? '')) !== '';
    }

    private static function handle_finalize_failure(int $order_id, array $obligation, array $result): bool
    {
        $code = sanitize_key((string) ($result['error_code'] ?? 'fb_document_finalizer_failed'));
        if (!empty($result['retryable'])) {
            return self::return_to_remote_pending($order_id, $obligation, $code);
        }
        $status_code = (int) ($result['status_code'] ?? 0);
        $state = ($status_code === 404 || $status_code === 410 || strpos($code, 'expired') !== false)
            ? 'expired'
            : (strpos($code, 'integrity') !== false ? 'integrity_review' : 'failed');
        self::fail_remote_state($order_id, $obligation, $code, $state);
        self::clear_finalizer($order_id);
        return false;
    }

    private static function return_to_remote_pending(int $order_id, array $obligation, string $error_code): bool
    {
        if ((int) $obligation['finalize_attempt_count'] >= self::MAX_FINALIZE_ATTEMPTS) {
            self::fail_remote_state($order_id, $obligation, 'fb_document_finalization_window_exhausted', 'expired');
            self::clear_finalizer($order_id);
            return false;
        }
        $obligation['state'] = 'remote_pending';
        $obligation['last_error_code'] = sanitize_key($error_code);
        $scheduled = self::schedule_finalizer($order_id, self::FINALIZE_DELAY_SECONDS);
        $obligation['finalize_scheduled_at'] = $scheduled;
        $obligation['updated_at'] = self::now_mysql();
        if ($scheduled <= 0) {
            $obligation['last_error_code'] = 'fb_document_finalizer_schedule_failed';
        }
        self::save_remote_obligation($order_id, $obligation);
        return false;
    }

    private static function defer_remote_storage(int $order_id, array $obligation): bool
    {
        $obligation['last_error_code'] = 'fb_document_private_storage_unavailable';
        $obligation['finalize_scheduled_at'] = 0;
        $obligation['updated_at'] = self::now_mysql();
        if (self::save_remote_obligation($order_id, $obligation)) {
            FB_Remote_Recovery::wait_for_dependency($obligation['document_intent'] === 'courtesy' ? 'courtesy' : 'invoices');
            self::clear_finalizer($order_id);
        }
        return false;
    }

    private static function resume_remote_adoption(int $order_id, array $obligation): bool
    {
        $courtesy = $obligation['document_intent'] === 'courtesy';
        $path = FB_Storage::resolve_remote_pdf(
            $obligation['adoption_relative_path'],
            $courtesy,
            $obligation['pdf_sha256'],
            (int) $obligation['pdf_size_bytes'],
            false
        );
        if ($path === '') {
            if (!FB_Connection_Credentials_Store::has_credentials() && FB_Remote_Recovery::wait_for_dependency('connection')) {
                self::clear_finalizer($order_id);
                return false;
            }
            // The publish did not complete. Return to status/download; the
            // immutable job identity prevents resubmission or renumbering.
            $obligation['state'] = 'remote_pending';
            $obligation['adoption_relative_path'] = '';
            $obligation['pdf_sha256'] = '';
            $obligation['pdf_size_bytes'] = 0;
            $obligation['document_reference'] = [];
            return self::return_to_remote_pending($order_id, $obligation, 'fb_document_adoption_file_missing');
        }
        return self::commit_remote_adoption($order_id, $obligation, $path);
    }

    private static function commit_remote_adoption(int $order_id, array $obligation, string $path): bool
    {
        if (!self::status_matches_obligation($obligation, [
            'job_id' => $obligation['job_id'],
            'request_id' => $obligation['request_id'],
            'status' => 'completed',
            'document_reference' => $obligation['document_reference'],
        ])) {
            self::fail_remote_state($order_id, $obligation, 'fb_document_reference_invalid', 'integrity_review');
            self::clear_finalizer($order_id);
            return false;
        }
        $courtesy = $obligation['document_intent'] === 'courtesy';
        $origin = class_exists(__NAMESPACE__ . '\\FB_Document_Origin')
            ? FB_Document_Origin::woocommerce()
            : null;
        $registered = false;
        if ($origin && $courtesy && class_exists(__NAMESPACE__ . '\\FB_Courtesy_Document_Persistence')) {
            $registered = FB_Courtesy_Document_Persistence::register_output_reference($origin, $order_id, [
                'output_status' => 'courtesy_generated',
                'document_number' => (string) $obligation['document_reference']['number'],
                'storage_path' => $path,
                'generated_at' => self::now_mysql(),
                'output_id' => 'remote-pdf-' . $obligation['job_id'],
                'is_current' => true,
            ]);
        } elseif ($origin && !$courtesy && class_exists(__NAMESPACE__ . '\\FB_Document_Persistence')) {
            $registered = FB_Document_Persistence::register_output_reference($origin, $order_id, [
                'output_status' => 'output_generated',
                'storage_path' => $path,
                'generated_at' => self::now_mysql(),
                'output_id' => 'remote-pdf-' . $obligation['job_id'],
                'is_current' => true,
            ]);
        }
        if (!$registered) {
            $obligation['last_error_code'] = 'fb_document_output_reference_persist_failed';
            $obligation['finalize_scheduled_at'] = self::schedule_finalizer($order_id, self::FINALIZE_DELAY_SECONDS);
            self::save_remote_obligation($order_id, $obligation);
            return false;
        }

        $order = FB_Order_Meta::get_order($order_id);
        if (!$order) {
            return false;
        }
        $reference = $obligation['document_reference'];
        // The admin document list consumes these legacy metas as Unix time.
        $generated_at = time();
        if ($courtesy) {
            $order->update_meta_data('_dacar_fb_courtesy_document_path', $path);
            $order->update_meta_data('_dacar_fb_courtesy_document_generated_at', $generated_at);
            $order->update_meta_data('_dacar_fb_courtesy_document_number', sanitize_text_field((string) $reference['number']));
        } else {
            $order->update_meta_data('_dacar_fb_invoice_path', $path);
            $order->update_meta_data('_dacar_fb_invoice_generated_at', $generated_at);
            $order->update_meta_data('_dacar_fb_invoice_number', sanitize_text_field((string) $reference['number']));
        }
        $obligation['state'] = 'generated';
        $obligation['output_path'] = $path;
        $obligation['finalize_scheduled_at'] = 0;
        $obligation['last_error_code'] = '';
        $obligation['updated_at'] = self::now_mysql();
        $pending = $obligation;
        if (!empty($obligation['output_operation']) && empty($obligation['recovery_v1'])) {
            $obligation = FB_Storage::with_published_cloud_output($order, $obligation);
        }
        $order->update_meta_data(self::REMOTE_OBLIGATION_META, $obligation);
        $order->update_meta_data(self::GENERATION_STATUS_META, 'generated');
        $order->delete_meta_data(self::GENERATION_ERROR_META);
        $order->update_meta_data(self::GENERATION_UPDATED_META, self::now_mysql());
        $saved = $order->save();
        if ($saved && isset($obligation['output_versions'])) {
            $order->read_meta_data(true);
            $saved = $order->get_meta(self::REMOTE_OBLIGATION_META, true) === $obligation;
        }
        if (!$saved) {
            $pending['state'] = 'adopting';
            $pending['last_error_code'] = 'fb_document_metadata_commit_failed';
            $pending['finalize_scheduled_at'] = self::schedule_finalizer($order_id, self::FINALIZE_DELAY_SECONDS);
            self::save_remote_obligation($order_id, $pending);
            return false;
        }

        self::clear_finalizer($order_id);
        self::clear_retry($order_id);
        self::log('info', 'remote_document_generated', ['order_id' => $order_id]);
        return self::generated_output_is_valid($obligation);
    }

    private static function generated_output_is_valid(array $obligation): bool
    {
        if (($obligation['state'] ?? '') !== 'generated' || empty($obligation['output_path'])) {
            return false;
        }
        $courtesy = ($obligation['document_intent'] ?? '') === 'courtesy';
        $path = $courtesy
            ? FB_Storage::resolve_courtesy_document_path($obligation['output_path'])
            : FB_Storage::resolve_invoice_path($obligation['output_path']);
        return $path !== ''
            && (int) filesize($path) === (int) ($obligation['pdf_size_bytes'] ?? 0)
            && hash_equals((string) ($obligation['pdf_sha256'] ?? ''), (string) hash_file('sha256', $path));
    }

    private static function schedule_finalizer(int $order_id, int $delay): int
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return 0;
        }
        $args = [$order_id];
        $scheduled = (int) wp_next_scheduled(self::FINALIZE_HOOK, $args);
        if ($scheduled > 0) {
            return $scheduled;
        }
        $target = time() + max(0, $delay);
        $result = wp_schedule_single_event($target, self::FINALIZE_HOOK, $args);
        if ($result === false || (function_exists('is_wp_error') && is_wp_error($result))) {
            return (int) wp_next_scheduled(self::FINALIZE_HOOK, $args);
        }
        $scheduled = (int) wp_next_scheduled(self::FINALIZE_HOOK, $args);
        return $scheduled > 0 ? $scheduled : $target;
    }

    private static function finalizer_timestamp(int $order_id): int
    {
        return function_exists('wp_next_scheduled')
            ? (int) wp_next_scheduled(self::FINALIZE_HOOK, [$order_id])
            : 0;
    }

    private static function clear_finalizer(int $order_id): void
    {
        if (!function_exists('wp_next_scheduled')) {
            return;
        }
        $args = [$order_id];
        $timestamp = (int) wp_next_scheduled(self::FINALIZE_HOOK, $args);
        if ($timestamp > 0 && function_exists('wp_unschedule_event')) {
            wp_unschedule_event($timestamp, self::FINALIZE_HOOK, $args);
        }
    }

    private static function acquire_finalize_lock(int $order_id): string
    {
        global $wpdb;
        if (!isset($wpdb) || empty($wpdb->options) || !function_exists('get_option')) {
            return '';
        }
        try {
            $token = bin2hex(random_bytes(16));
        } catch (\Throwable $error) {
            return '';
        }
        $name = self::FINALIZE_LOCK_PREFIX . $order_id;
        $value = wp_json_encode(['token' => $token, 'expires_at' => time() + self::FINALIZE_LOCK_TTL_SECONDS]);
        if (!is_string($value)) {
            return '';
        }
        $old = get_option($name, null);
        if ($old !== null) {
            $decoded = is_string($old) ? json_decode($old, true) : null;
            $expires_at = $decoded['expires_at'] ?? null;
            if (!is_int($expires_at) || $expires_at >= time()) {
                return '';
            }
            if (!self::delete_finalize_lock_value($name, $old)) {
                return '';
            }
        }
        $previous_suppression = $wpdb->suppress_errors();
        try {
            // A duplicate option_name inserts zero rows and never changes the owner.
            $inserted = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
                $name,
                $value
            ));
            wp_cache_delete($name, 'options');
            wp_cache_delete('notoptions', 'options');
        } finally {
            $wpdb->suppress_errors($previous_suppression);
        }
        if ($inserted === false) {
            self::log('ERROR', 'finalize_lock_acquisition_failed');
        }

        return $inserted === 1 ? $token : '';
    }

    private static function release_finalize_lock(int $order_id, string $token): void
    {
        global $wpdb;
        if (!isset($wpdb) || empty($wpdb->options) || !function_exists('get_option')) {
            return;
        }
        $name = self::FINALIZE_LOCK_PREFIX . $order_id;
        wp_cache_delete($name, 'options');
        wp_cache_delete('notoptions', 'options');
        $old = get_option($name, '');
        $decoded = is_string($old) ? json_decode($old, true) : null;
        $owner = $decoded['token'] ?? null;
        if (!is_string($owner) || $owner === '' || !hash_equals($owner, $token)) {
            return;
        }
        self::delete_finalize_lock_value($name, $old);
    }

    private static function delete_finalize_lock_value(string $name, string $old): bool
    {
        global $wpdb;
        $previous_suppression = $wpdb->suppress_errors();
        try {
            $deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND BINARY option_value = %s",
                $name,
                $old
            ));
            wp_cache_delete($name, 'options');
            wp_cache_delete('notoptions', 'options');
        } finally {
            $wpdb->suppress_errors($previous_suppression);
        }
        if ($deleted === false) {
            self::log('ERROR', 'finalize_lock_delete_failed');
        }

        return $deleted === 1;
    }

    private static function schedule_retry(int $order_id, string $reason = ''): int
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return 0;
        }
        $args = [$order_id];
        $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
        if ($scheduled_at <= 0) {
            $target = time() + self::RETRY_DELAY_SECONDS;
            $result = wp_schedule_single_event($target, self::RETRY_HOOK, $args);
            if ($result === false || (function_exists('is_wp_error') && is_wp_error($result))) {
                // Another completed-hook process may have won the same unique
                // schedule between our read and write. Its recovery event is
                // sufficient for this obligation too.
                $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
                if ($scheduled_at <= 0) {
                    return 0;
                }
            }
            if ($scheduled_at <= 0) {
                $scheduled_at = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
            }
        }
        self::log('warning', 'schedule_retry', [
            'order_id' => $order_id,
            'reason' => sanitize_key($reason),
        ]);
        return $scheduled_at > 0 ? $scheduled_at : 0;
    }

    private static function retry_timestamp(int $order_id): int
    {
        return function_exists('wp_next_scheduled')
            ? (int) wp_next_scheduled(self::RETRY_HOOK, [$order_id])
            : 0;
    }

    private static function clear_retry(int $order_id): void
    {
        if (!function_exists('wp_next_scheduled')) {
            return;
        }
        $args = [$order_id];
        $timestamp = (int) wp_next_scheduled(self::RETRY_HOOK, $args);
        if ($timestamp > 0 && function_exists('wp_unschedule_event')) {
            wp_unschedule_event($timestamp, self::RETRY_HOOK, $args);
        }
    }

    protected static function document_lane(): string
    {
        if (!class_exists(FB_Entitlement_Provider::class) || !method_exists(FB_Entitlement_Provider::class, 'document_lane')) {
            return 'blocked';
        }
        $decision = FB_Entitlement_Provider::document_lane();
        $lane = is_array($decision)
            ? (string) ($decision['lane'] ?? '')
            : (is_string($decision) ? $decision : '');
        return in_array($lane, ['local_free', 'remote_premium', 'blocked'], true) ? $lane : 'blocked';
    }

    protected static function valid_order_id($order_id): int
    {
        $order_id = function_exists('absint') ? absint($order_id) : abs((int) $order_id);
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return 0;
        }
        return FB_Order_Meta::get_order($order_id) ? $order_id : 0;
    }

    protected static function set_generation_status(int $order_id, string $status, string $error_code = ''): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order) {
            return;
        }
        $order->update_meta_data(self::GENERATION_STATUS_META, sanitize_key($status));
        if ($error_code !== '') {
            $order->update_meta_data(self::GENERATION_ERROR_META, sanitize_key($error_code));
        }
        $order->update_meta_data(self::GENERATION_UPDATED_META, self::now_mysql());
        $order->save();
    }

    private static function mark_terminal_failure(int $order_id, string $fallback_error): void
    {
        $error_code = class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            ? sanitize_key((string) FB_Order_Meta::get($order_id, self::GENERATION_ERROR_META, true, ''))
            : '';
        if ($error_code === '') {
            $error_code = sanitize_key($fallback_error);
        }
        self::set_generation_status($order_id, 'failed', $error_code);
        self::add_failure_note_once($order_id);
        self::log('error', 'invoice_generation_failed_terminal', [
            'order_id' => $order_id,
            'reason' => $error_code,
        ]);
    }

    private static function add_failure_note_once(int $order_id): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return;
        }
        $order = FB_Order_Meta::get_order($order_id);
        if (!$order || FB_Order_Meta::get($order, self::GENERATION_FAILURE_NOTED_META, true, '')) {
            return;
        }
        if (method_exists($order, 'add_order_note')) {
            $error = (string) $order->get_meta(self::GENERATION_ERROR_META, true);
            $numbering = FB_Numbering_Series_Store::has_transfer_intent()
                && in_array($error, ['local_numbering_transferred_to_cerebro', 'document_lane_blocked',
                    'fb_document_state_unavailable', 'fb_document_finalization_unavailable'], true);
            $note = $numbering
                ? _x('This store uses DACAR Digital for numbering. Restore the connection before retrying this document.', 'plugin interface', 'dacar-digital-facturas-bonitas')
                : _x('Facturas Bonitas could not complete the document automatically. Check its status before trying again.', 'plugin interface', 'dacar-digital-facturas-bonitas');
            $order->add_order_note($note);
        }
        $order->update_meta_data(self::GENERATION_FAILURE_NOTED_META, 1);
        $order->save();
    }

    private static function resolve_existing_invoice_path(int $order_id): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta') || !class_exists(__NAMESPACE__ . '\\FB_Storage')) {
            return '';
        }
        $existing = FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '');
        return (string) FB_Storage::resolve_invoice_path($existing);
    }

    private static function now_mysql(): string
    {
        return function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s');
    }

    protected static function log($level, $event, array $context = []): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log($level, $event, $context);
        }
    }
}
