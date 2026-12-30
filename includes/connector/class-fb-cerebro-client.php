<?php

namespace DacarDigital\FacturasBonitas;

use Dacar\Connector\ConnectorConfig;
use Dacar\Connector\ConnectorException;
use Dacar\Connector\HttpTransport;
use Dacar\Connector\SignedRequest;
use Dacar\Connector\SignedRequestFactory;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Cerebro_Client
{
    private const PLUGIN_ENDPOINT = '/api/v1/products/facturas-bonitas/plugin';
    private const ACTIVATION_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/activate';
    private const ENTITLEMENT_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/entitlement';
    private const DEACTIVATION_PREPARE_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/deactivation/prepare';
    private const DEACTIVATION_CONFIRM_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/deactivation/confirm';
    private const RECONNECT_PREPARE_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/reconnect/prepare';
    private const RECONNECT_CONFIRM_ENDPOINT = '/api/v1/products/facturas-bonitas/licenses/reconnect/confirm';
    private const DOCUMENT_JOB_ENDPOINT = '/api/v1/products/facturas-bonitas/render/jobs/';
    private const CONTRACT_VERSION = '2026-05-31';
    private const RENDER_JOB_CONTRACT_VERSION = 'fb-render-cloud-mvp-v1';
    private const ENTITLEMENT_TRANSPORT_VERSION = 'fb_entitlement_transport_v2';
    private const CLIENT_VERSION_PREFIX = 'facturas-bonitas-plugin-';
    private const DEFAULT_MAX_RESPONSE_BYTES = 1048576;
    private const DOCUMENT_TOTAL_TIMEOUT_SECONDS = 20;
    private const DOCUMENT_STATUS_MAX_RESPONSE_BYTES = 262144;
    private const DOCUMENT_PDF_MAX_RESPONSE_BYTES = 10485760;
    private const PREVIEW_IMAGE_MAX_RESPONSE_BYTES = 4194304;
    private const PREVIEW_IMAGE_POLL_MAX_ATTEMPTS = 30;
    private const PREVIEW_IMAGE_POLL_INTERVAL_MICROSECONDS = 1000000;
    private const PREVIEW_IMAGE_POLL_DEADLINE_SECONDS = 30;

    /** No version fallback and no accepted/job receipt for this facts-only lane. */
    public static function submit_fiscal_facts(array $prepared): array
    {
        if (!class_exists(FB_VF_Facts::class, false)
            || !class_exists(FB_VF_Operator_Context::class, false)
            || !FB_VF_Operator_Context::available()) {
            return self::failure('vf_module_unavailable', 403, 'module unavailable');
        }
        if (empty($prepared['payload']['order_id']) || empty($prepared['request_id'])) { return self::failure('vf_facts_invalid', 0, 'invalid facts'); }
        // Reserve this local intent before sending, even if the reply is lost.
        $order = wc_get_order((int) $prepared['payload']['order_id']);
        if (!$order instanceof \WC_Order) { return self::failure('vf_facts_invalid', 0, 'invalid facts'); }
        if ($order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) === '' && !FB_Settings::issuer_ready()) {
            return self::failure('fb_issuer_incomplete', 0, 'issuer incomplete');
        }
        $order->update_meta_data('_dacar_fb_vf_facts_reserved_v1', (string) $prepared['payload']['fact_id']); $order->save();
        return self::send_action('fb.document.submit', FB_VF_Facts::WIRE_VERSION, $prepared['payload'], self::DEFAULT_MAX_RESPONSE_BYTES, $prepared['request_id']);
    }

    /** Server-to-server operator action. Credential never comes from a browser field. */
    public static function fiscal_operator(array $payload): array
    {
        if (!class_exists(FB_VF_Operator_Context::class, false) || !current_user_can('manage_options')) {
            return self::failure('vf_operator_not_authorized', 403, 'not authorized');
        }
        unset($payload['credential']);
        $credential = FB_VF_Operator_Context::credential();
        if ($credential === '') {
            return self::failure('vf_operator_not_authorized', 403, 'not authorized');
        }
        $payload['credential'] = $credential;
        $result = self::send_action('fb.verifactu.operator', 'fb_vf_operator_v1', $payload, self::DEFAULT_MAX_RESPONSE_BYTES, null, 20);
        if (empty($result['ok'])) { return $result; }
        $data = $result['data'] ?? null;
        $valid = ($result['action'] ?? '') === 'fb.verifactu.operator'
            && ($result['action_version'] ?? '') === 'fb_vf_operator_v1' && is_array($data)
            && is_string($data['updated_at'] ?? null);
        if (($payload['operation'] ?? '') === 'STATUS') {
            $valid = $valid && is_array($data['identities'] ?? null) && is_array($data['operations'] ?? null)
                && is_bool($data['addon_active'] ?? null) && is_bool($data['more'] ?? null);
            foreach (($data['identities'] ?? []) as $item) {
                $valid = $valid && is_array($item) && is_string($item['id'] ?? null)
                    && is_string($item['state'] ?? null) && is_int($item['revision'] ?? null)
                    && is_array($item['configuration'] ?? null);
                if (($payload['identity_id'] ?? '') !== '') {
                    $valid = $valid && ($item['id'] ?? '') === $payload['identity_id'] && is_array($item['detail'] ?? null);
                }
            }
        } elseif (($payload['operation'] ?? '') === 'DOCUMENT_REVISE') {
            $valid = $valid && ($data['effect_confirmed'] ?? false) === true
                && ($data['identity_id'] ?? null) === ($payload['identity_id'] ?? '')
                && ($data['document_id'] ?? null) === ($payload['document_id'] ?? '')
                && ($data['base_revision'] ?? null) === ($payload['revision_id'] ?? '')
                && is_string($data['revision_id'] ?? null) && is_string($data['data_hash'] ?? null);
        } elseif (($payload['operation'] ?? '') === 'DOCUMENT') {
            $valid = $valid && ($data['identity_id'] ?? null) === ($payload['identity_id'] ?? '')
                && ($data['document_id'] ?? null) === ($payload['document_id'] ?? '')
                && is_string($data['revision_id'] ?? null) && is_string($data['data_hash'] ?? null)
                && is_array($data['data'] ?? null) && is_array($data['progress'] ?? null)
                && is_array($data['revisions'] ?? null) && is_array($data['materials'] ?? null)
                && is_bool($data['more_revisions'] ?? null) && is_bool($data['more_materials'] ?? null);
            if (($payload['revision_id'] ?? '') !== '') { $valid = $valid && ($data['revision_id'] ?? null) === $payload['revision_id']; }
        } else {
            $valid = $valid && ($data['effect_confirmed'] ?? false) === true && is_array($data['identity'] ?? null)
                && is_string($data['identity']['id'] ?? null) && is_int($data['identity']['revision'] ?? null)
                && is_string($data['identity']['state'] ?? null);
        }
        return $valid ? $result : self::failure('vf_operator_response_invalid', 502, 'operator response invalid');
    }

    public static function ping(): array
    {
        return self::send_action('fb.ping', 'fb_ping_v1', []);
    }

    public static function preview_image_get(string $image_ref): array
    {
        $image_ref = trim($image_ref);
        if ($image_ref === '') {
            return self::failure('fb_preview_image_ref_invalid', 0, 'preview image ref invalid');
        }

        $result = self::send_action(
            'fb.preview.image_get',
            'fb_preview_image_get_v1',
            [
                'image_ref' => $image_ref,
            ],
            self::PREVIEW_IMAGE_MAX_RESPONSE_BYTES
        );

        if (empty($result['ok'])) {
            return $result;
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        if (!self::is_valid_preview_image_data($data)) {
            return self::failure('fb_preview_image_response_invalid', (int) ($result['status_code'] ?? 0), 'preview image response invalid');
        }

        return $result;
    }

    public static function visual_session_create(array $payload): array
    {
        return self::send_action('fb.visual.session.create', 'fb_visual_session_create_v1', $payload);
    }

    public static function visual_session_preview(array $payload): array
    {
        return self::send_action('fb.visual.session.preview', 'fb_visual_session_preview_v1', $payload);
    }

    public static function visual_config_save(array $payload): array
    {
        return self::send_action('fb.visual.config.save', 'fb_visual_config_save_v1', $payload);
    }

    public static function visual_config_get(bool $include_visual_config = false): array
    {
        return self::send_action('fb.visual.config.get', 'fb_visual_config_get_v1', [
            'include_visual_config' => $include_visual_config,
        ]);
    }

    public static function billing_settings_save(array $payload): array
    {
        return self::send_action('fb.billing.settings.save', 'fb_billing_settings_save_v1', $payload);
    }

    public static function billing_settings_get(): array
    {
        return self::send_action('fb.billing.settings.get', 'fb_billing_settings_get_v1', []);
    }

    public static function document_mode_get(): array
    {
        return self::send_action('fb.document.mode.get', 'fb_document_mode_get_v1', []);
    }

    public static function reconnect_state_adopt(): array
    {
        return self::send_action('fb.reconnect.state.adopt', 'fb_reconnect_state_adopt_v1', []);
    }

    public static function reconnect_prepare(array $payload, string $token, string $base_url): array
    {
        $token = trim($token);
        if (preg_match('/^fbman2:[A-Za-z0-9_-]{24,120}$/', $token) !== 1) {
            return self::failure('fb_manual_reconnect_token_invalid', 0, 'reconnect token invalid');
        }
        $body = self::encode_json($payload);
        if ($body === '') {
            return self::failure('fb_manual_reconnect_request_invalid', 0, 'reconnect request invalid');
        }
        return self::send_contract_raw(
            $base_url,
            self::RECONNECT_PREPARE_ENDPOINT,
            $body,
            ['content-type' => 'application/json', 'authorization' => 'Bearer ' . $token],
            'prepare'
        );
    }

    public static function reconnect_confirm(array $payload, array $credentials, string $base_url): array
    {
        $body = self::encode_json($payload);
        $request_id = trim((string) ($payload['request_id'] ?? ''));
        if ($body === '' || $request_id === '' || !self::valid_contract_credentials($credentials)) {
            return self::failure('fb_connection_credentials_missing', 0, 'reconnect credentials invalid');
        }
        return self::send_signed_contract(
            $base_url,
            self::RECONNECT_CONFIRM_ENDPOINT,
            $body,
            $request_id,
            $credentials
        );
    }

    /** A check is signed but cannot start a render. */
    public static function check_pdf_recovery(array $payload): array
    {
        $id = 'req_fbout_' . bin2hex(random_bytes(16));
        return self::send_action('fb.document.regenerate', 'fb_document_recovery_check_v1',
            $payload, self::DEFAULT_MAX_RESPONSE_BYTES, $id, self::DOCUMENT_TOTAL_TIMEOUT_SECONDS);
    }

    public static function recover_pdf(array $payload, string $id): array
    {
        if (preg_match('/^req_fbout_[a-f0-9]{32}$/D', $id) !== 1) {
            return self::failure('fb_document_request_id_invalid', 0, 'document request id invalid');
        }
        return self::send_action('fb.document.regenerate', 'fb_document_recovery_v1',
            $payload, self::DEFAULT_MAX_RESPONSE_BYTES, $id, self::DOCUMENT_TOTAL_TIMEOUT_SECONDS);
    }

    public static function document_regenerate(array $payload, string $request_id): array
    {
        if (preg_match('/^req_fbout_[a-f0-9]{32}$/D', $request_id) !== 1) {
            return self::failure('fb_document_request_id_invalid', 0, 'document request id invalid');
        }
        return self::send_action('fb.document.regenerate', 'fb_document_regenerate_v1', $payload,
            self::DEFAULT_MAX_RESPONSE_BYTES, $request_id, self::DOCUMENT_TOTAL_TIMEOUT_SECONDS);
    }

    public static function numbering_transfer(array $payload): array
    {
        return self::send_action('fb.numbering.transfer', 'fb_numbering_transfer_v1', $payload);
    }

    public static function document_commit_local(array $payload, string $request_id): array
    {
        if ($request_id === '') {
            return self::failure('fb_document_request_id_invalid', 0, 'document request id invalid');
        }
        return self::send_action('fb.document.commit.local', 'fb_document_commit_local_v1', $payload,
            self::DEFAULT_MAX_RESPONSE_BYTES, $request_id, self::DOCUMENT_TOTAL_TIMEOUT_SECONDS);
    }

    public static function document_submit(array $payload, string $request_id): array
    {
        $request_id = trim($request_id);
        if ($request_id === '') {
            return self::failure('fb_document_request_id_invalid', 0, 'document request id invalid');
        }

        return self::send_action(
            'fb.document.submit',
            'fb_document_submit_v1',
            $payload,
            self::DEFAULT_MAX_RESPONSE_BYTES,
            $request_id,
            self::DOCUMENT_TOTAL_TIMEOUT_SECONDS
        );
    }

    /**
     * Read the state of an already accepted document job.
     *
     * The path is built locally from a strict identifier. Remote URLs are
     * never accepted or followed.
     */
    public static function document_job_status(string $job_id): array
    {
        return self::document_job_get($job_id, false);
    }

    /**
     * Download the PDF of an already completed document job.
     */
    public static function document_pdf_download(string $job_id): array
    {
        return self::document_job_get($job_id, true);
    }

    private static function document_job_get(string $job_id, bool $download): array
    {
        $job_id = trim($job_id);
        if (preg_match('/^fbjob_[a-f0-9]{32}$/D', $job_id) !== 1) {
            return self::failure('fb_document_job_id_invalid', 0, 'document job id invalid');
        }
        if (!class_exists(FB_Connection_Credentials_Store::class)
            || !FB_Connection_Credentials_Store::has_credentials()) {
            return self::failure('fb_connection_credentials_missing', 0, 'connection credentials missing');
        }

        self::load_connector();
        $path = self::DOCUMENT_JOB_ENDPOINT . $job_id . ($download ? '/download' : '');
        $request_id = self::new_request_id();
        $timestamp = (string) time();
        $body_hash = hash('sha256', '');
        $headers = [
            'accept' => $download ? 'application/pdf' : 'application/json',
            'x-fb-contract-version' => self::RENDER_JOB_CONTRACT_VERSION,
            'x-fb-request-id' => $request_id,
            'x-fb-timestamp' => $timestamp,
            'x-fb-license-id' => FB_Connection_Credentials_Store::license_id(),
            'x-fb-site-id' => FB_Connection_Credentials_Store::site_id(),
            'x-fb-domain' => FB_Connection_Credentials_Store::domain(),
            'x-fb-environment' => FB_Connection_Credentials_Store::environment(),
            'x-fb-body-sha256' => $body_hash,
        ];
        $canonical = implode("\n", [
            'GET',
            $path,
            $timestamp,
            $request_id,
            $headers['x-fb-license-id'],
            $headers['x-fb-site-id'],
            strtolower($headers['x-fb-domain']),
            strtolower($headers['x-fb-environment']),
            $body_hash,
            self::RENDER_JOB_CONTRACT_VERSION,
        ]);
        $signature = hash_hmac('sha256', $canonical, FB_Connection_Credentials_Store::shared_secret());
        $headers['x-fb-signature'] = $signature;

        try {
            $request = new SignedRequest(
                'GET',
                $path,
                [],
                '',
                $headers,
                $request_id,
                $canonical,
                $body_hash,
                $signature
            );
            $response = (new HttpTransport(
                self::DOCUMENT_TOTAL_TIMEOUT_SECONDS,
                $download ? self::DOCUMENT_PDF_MAX_RESPONSE_BYTES : self::DOCUMENT_STATUS_MAX_RESPONSE_BYTES
            ))->send(FB_Connection_Credentials_Store::base_url(), $request);
        } catch (\Throwable $error) {
            return self::failure('fb_connection_internal_error', 0, 'connection failed');
        }

        if ($response->isTransportError()) {
            return self::document_get_failure($response->errorCode(), $response->statusCode());
        }
        if ($download) {
            return self::normalize_document_pdf($response, $job_id);
        }
        return self::normalize_document_status($response, $job_id);
    }

    private static function normalize_document_status($response, string $job_id): array
    {
        $status_code = (int) $response->statusCode();
        $content_type = strtolower(self::first_header($response->headers(), 'content-type'));
        $decoded = json_decode($response->body(), true);
        if ($status_code < 200 || $status_code >= 300) {
            $code = is_array($decoded) ? (string) ($decoded['error']['code'] ?? '') : '';
            return self::document_get_failure($code !== '' ? $code : 'fb_document_status_http_error', $status_code);
        }
        if (strpos($content_type, 'application/json') !== 0
            || !is_array($decoded)
            || ($decoded['ok'] ?? false) !== true) {
            return self::document_get_failure('fb_document_status_response_invalid', $status_code, false);
        }

        $status = sanitize_key((string) ($decoded['status'] ?? ''));
        $allowed = ['render_pending', 'accepted', 'running', 'completed', 'failed', 'timeout', 'expired'];
        $reference = isset($decoded['document_reference']) && is_array($decoded['document_reference'])
            ? self::normalize_document_reference($decoded['document_reference'])
            : [];
        $expires_at = trim((string) ($decoded['expires_at'] ?? ''));
        if ((string) ($decoded['job_id'] ?? '') !== $job_id
            || !in_array($status, $allowed, true)
            || trim((string) ($decoded['request_id'] ?? '')) === ''
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})$/D', $expires_at) !== 1) {
            return self::document_get_failure('fb_document_status_response_invalid', $status_code, false);
        }

        $raw_hash = $decoded['pdf_sha256'] ?? '';
        $raw_size = $decoded['pdf_size_bytes'] ?? 0;
        $hash_present = is_string($raw_hash) && trim($raw_hash) !== '';
        $size_present = is_int($raw_size) && $raw_size > 0;
        $hash_absent = !array_key_exists('pdf_sha256', $decoded) || $raw_hash === null || $raw_hash === '';
        $size_absent = !array_key_exists('pdf_size_bytes', $decoded) || $raw_size === null || $raw_size === '' || $raw_size === 0;
        $integrity_absent = $hash_absent && $size_absent;
        $integrity_valid = $hash_present
            && $size_present
            && preg_match('/^[a-f0-9]{64}$/D', strtolower(trim($raw_hash))) === 1
            && $raw_size <= self::DOCUMENT_PDF_MAX_RESPONSE_BYTES;

        $data = [
            'job_id' => $job_id,
            'request_id' => sanitize_text_field((string) $decoded['request_id']),
            'status' => $status,
            'pdf_ready' => ($decoded['pdf_ready'] ?? false) === true,
            'expires_at' => sanitize_text_field($expires_at),
            'error_code' => sanitize_key((string) ($decoded['error_code'] ?? '')),
            'retryable' => ($decoded['retryable'] ?? false) === true,
            'pdf_sha256' => $hash_present ? strtolower(trim($raw_hash)) : '',
            'pdf_size_bytes' => $size_present ? $raw_size : 0,
            'document_reference' => $reference,
        ];
        if ($status === 'completed') {
            if (!$data['pdf_ready']
                || (!$integrity_absent && !$integrity_valid)
                || !self::valid_document_reference($reference)) {
                return self::document_get_failure('fb_document_status_integrity_invalid', $status_code, false);
            }
        }

        return ['ok' => true, 'status_code' => $status_code, 'data' => $data];
    }

    private static function normalize_document_pdf($response, string $job_id): array
    {
        $status_code = (int) $response->statusCode();
        if ($status_code < 200 || $status_code >= 300) {
            $decoded = json_decode($response->body(), true);
            $code = is_array($decoded) ? (string) ($decoded['error']['code'] ?? '') : '';
            return self::document_get_failure($code !== '' ? $code : 'fb_document_download_http_error', $status_code);
        }

        $headers = $response->headers();
        $content_type = strtolower(self::first_header($headers, 'content-type'));
        $response_job = self::first_header($headers, 'x-fb-job-id');
        $response_hash = strtolower(self::first_header($headers, 'x-fb-pdf-sha256'));
        $length_header = self::first_header($headers, 'content-length');
        $pdf = $response->body();
        $size = strlen($pdf);
        if (strpos($content_type, 'application/pdf') !== 0
            || $response_job !== $job_id
            || preg_match('/^[a-f0-9]{64}$/D', $response_hash) !== 1
            || ($length_header !== '' && (!ctype_digit($length_header) || (int) $length_header !== $size))
            || $size < 1
            || $size > self::DOCUMENT_PDF_MAX_RESPONSE_BYTES
            || strpos($pdf, '%PDF-') !== 0
            || strpos(substr($pdf, -2048), '%%EOF') === false
            || !hash_equals($response_hash, hash('sha256', $pdf))) {
            return self::document_get_failure('fb_document_pdf_integrity_invalid', $status_code, false);
        }

        return [
            'ok' => true,
            'status_code' => $status_code,
            'job_id' => $job_id,
            'pdf' => $pdf,
            'sha256' => $response_hash,
            'size_bytes' => $size,
        ];
    }

    private static function valid_document_reference(array $reference): bool
    {
        $types = ['standard_invoice', 'simplified_invoice', 'courtesy_document', 'rectified_invoice'];
        $scopes = ['fiscal_candidate', 'non_fiscal'];
        return trim((string) ($reference['document_id'] ?? '')) !== ''
            && trim((string) ($reference['request_id'] ?? '')) !== ''
            && trim((string) ($reference['number'] ?? '')) !== ''
            && in_array((string) ($reference['document_type'] ?? ''), $types, true)
            && in_array((string) ($reference['document_scope'] ?? ''), $scopes, true);
    }

    private static function normalize_document_reference(array $reference): array
    {
        $types = [
            'normal' => 'standard_invoice',
            'simplified' => 'simplified_invoice',
            'courtesy' => 'courtesy_document',
            'rectified' => 'rectified_invoice',
            'standard_invoice' => 'standard_invoice',
            'simplified_invoice' => 'simplified_invoice',
            'courtesy_document' => 'courtesy_document',
            'rectified_invoice' => 'rectified_invoice',
        ];
        $scopes = [
            'fiscal' => 'fiscal_candidate',
            'fiscal_candidate' => 'fiscal_candidate',
            'non_fiscal' => 'non_fiscal',
        ];
        $type = (string) ($reference['document_type'] ?? '');
        $scope = (string) ($reference['document_scope'] ?? '');
        if (!isset($types[$type], $scopes[$scope])) {
            return [];
        }

        return [
            'document_id' => trim((string) ($reference['document_id'] ?? '')),
            'request_id' => trim((string) ($reference['request_id'] ?? '')),
            'number' => trim((string) ($reference['number'] ?? '')),
            'document_type' => $types[$type],
            'document_scope' => $scopes[$scope],
        ];
    }

    private static function first_header(array $headers, string $name): string
    {
        $value = $headers[strtolower($name)] ?? [];
        if (is_array($value)) {
            $value = reset($value);
        }
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function document_get_failure(string $code, int $status_code, ?bool $retryable = null): array
    {
        if ($retryable === null) {
            $retryable = $status_code === 0 || $status_code === 409 || $status_code === 429 || $status_code >= 500;
        }
        return [
            'ok' => false,
            'error_code' => sanitize_key($code !== '' ? $code : 'fb_document_get_failed'),
            'status_code' => $status_code,
            'retryable' => $retryable,
        ];
    }

    public static function visual_session_preview_image(array $payload): array
    {
        $preview = self::visual_session_preview($payload);
        if (empty($preview['ok'])) {
            return $preview;
        }

        $data = isset($preview['data']) && is_array($preview['data']) ? $preview['data'] : [];
        $preview_data = isset($data['preview']) && is_array($data['preview']) ? $data['preview'] : [];
        $image_ref = isset($preview_data['image_ref']) ? trim((string) $preview_data['image_ref']) : '';
        if ($image_ref === '') {
            return self::failure('fb_visual_image_ref_missing', (int) ($preview['status_code'] ?? 0), 'visual image ref missing');
        }

        $deadline = microtime(true) + self::PREVIEW_IMAGE_POLL_DEADLINE_SECONDS;
        $attempts = 0;
        do {
            $attempts++;
            $image = self::preview_image_get($image_ref);
            if (!empty($image['ok'])) {
                $image['visual_preview'] = $data;
                return $image;
            }
            if (($image['error_code'] ?? '') !== 'fb_preview_image_not_ready') {
                return $image;
            }
            if ($attempts >= self::PREVIEW_IMAGE_POLL_MAX_ATTEMPTS || microtime(true) >= $deadline) {
                return $image;
            }
            usleep(self::PREVIEW_IMAGE_POLL_INTERVAL_MICROSECONDS);
        } while (microtime(true) < $deadline);

        if (isset($image) && is_array($image)) {
            return $image;
        }
        return self::failure('fb_preview_image_not_ready', 409, 'preview image not ready');
    }

    public static function activate(string $token): array
    {
        if (!class_exists(FB_Entitlement_Store::class) || !FB_Entitlement_Store::acquire_lock()) {
            return self::failure('fb_entitlement_lifecycle_busy', 0, 'entitlement lifecycle busy');
        }
        try {
            return self::activate_locked($token);
        } finally {
            FB_Entitlement_Store::release_lock();
        }
    }

    private static function activate_locked(string $token): array
    {
        if (class_exists(FB_Reconnect_Lifecycle::class) && FB_Reconnect_Lifecycle::is_token($token)) {
            return FB_Reconnect_Lifecycle::activate_locked($token);
        }
        if (class_exists(FB_Reconnect_Store::class) && FB_Reconnect_Store::has()) {
            return self::failure('fb_manual_reconnect_recovery_required', 0, 'reconnect recovery required');
        }
        self::load_connector();
        if (str_starts_with(trim($token), 'fbman1:') && FB_Connection_Credentials_Store::has_credentials()) {
            $applied = self::send_action('fb.billing.manual.activate', 'fb_billing_manual_activate_v1', [
                'activation_token' => trim($token),
            ]);
            if (empty($applied['ok'])) {
                return $applied;
            }
            return self::fetch_entitlement_locked(true);
        }
        $plugin_version = self::plugin_version();
        if ($plugin_version === '') {
            return self::failure('fb_client_version_invalid', 0, 'plugin version invalid');
        }
        $base_url = FB_Connection_Credentials_Store::activation_base_url();
        if ($base_url === '') {
            return self::failure('cerebro_base_url_missing', 0, 'Cerebro URL missing');
        }
        $identity = FB_Connection_Credentials_Store::ensure_local_identity();
        $domain = FB_Connection_Credentials_Store::current_domain();
        $environment = FB_Connection_Credentials_Store::current_environment();
        if ($domain === '' || trim($token) === '') {
            return self::failure('fb_activation_input_invalid', 0, 'activation input invalid');
        }
        $request_id = self::new_request_id();
        $body = self::encode_json([
            'contract_version' => self::CONTRACT_VERSION,
            'entitlement_transport_version' => self::ENTITLEMENT_TRANSPORT_VERSION,
            'request_id' => $request_id,
            'activation_token' => trim($token),
            'installation_id' => $identity['installation_id'],
            'site' => [
                'site_id' => $identity['site_id'],
                'domain' => $domain,
                'home_url' => function_exists('home_url') ? home_url('/') : 'https://' . $domain,
                'environment' => $environment,
            ],
            'plugin' => [
                'version' => $plugin_version,
                'wp_version' => function_exists('get_bloginfo') ? (string) get_bloginfo('version') : '',
                'wc_version' => defined('WC_VERSION') ? WC_VERSION : '',
            ],
        ]);
        if ($body === '') {
            return self::failure('fb_activation_request_invalid', 0, 'activation request invalid');
        }
        $response = self::send_raw($base_url, self::ACTIVATION_ENDPOINT, $body, [
            'content-type' => 'application/json',
        ]);
        if (empty($response['ok'])) {
            return $response;
        }
        $data = $response['decoded'];
        $auth = isset($data['fb_auth']) && is_array($data['fb_auth']) ? $data['fb_auth'] : [];
        $assigned = isset($data['assigned_cerebro']) && is_array($data['assigned_cerebro']) ? $data['assigned_cerebro'] : [];
        $entitlement = isset($data['entitlement']) && is_array($data['entitlement']) ? $data['entitlement'] : [];
		$previous_credentials = FB_Connection_Credentials_Store::credentials();
		$previous_envelope = class_exists(FB_Entitlement_Store::class) ? FB_Entitlement_Store::verified_envelope() : [];
        $credentials = [
            'base_url' => (string) ($assigned['base_url'] ?? ''),
            'installation_id' => (string) ($data['installation_id'] ?? ''),
            'license_id' => (string) ($data['license_id'] ?? ''),
            'site_id' => (string) ($data['site_id'] ?? ''),
            'kid' => (string) ($auth['kid'] ?? ''),
            'shared_secret' => (string) ($auth['secret'] ?? ''),
            'domain' => $domain,
            'environment' => $environment,
        ];
        if (($data['ok'] ?? false) !== true ||
			($data['entitlement_transport_version'] ?? '') !== self::ENTITLEMENT_TRANSPORT_VERSION ||
            $credentials['installation_id'] !== $identity['installation_id'] ||
            preg_match('/^fbsite_[A-Za-z0-9_-]{8,96}$/D', $credentials['site_id']) !== 1 ||
            ($auth['alg'] ?? '') !== 'HMAC-SHA256' ||
			!class_exists(FB_Entitlement_Verifier::class)) {
            return self::failure('fb_activation_response_invalid', $response['status_code'], 'activation response invalid');
        }
		$verified = FB_Entitlement_Verifier::verify($entitlement, [
			'license_id' => $credentials['license_id'],
			'installation_id' => $identity['installation_id'],
			'site_id' => $credentials['site_id'],
			'domain' => $domain,
			'environment' => $environment,
		]);
		if (empty($verified['ok'])) {
			return self::failure('fb_activation_entitlement_invalid', $response['status_code'], 'activation entitlement invalid');
		}
        $recovered_identity = $credentials['site_id'] !== $identity['site_id'];
        if ($recovered_identity) {
            $payload = $verified['entitlement'] ?? $verified['payload'] ?? [];
            if (($payload['effective']['source'] ?? '') !== 'free_visual_license_v1') {
                return self::failure('fb_activation_response_invalid', $response['status_code'], 'site recovery not authorized');
            }
            update_option(FB_Connection_Credentials_Store::OPTION_LOCAL_IDENTITY, [
                'installation_id' => $identity['installation_id'], 'site_id' => $credentials['site_id'],
            ], false);
        }
        if (!FB_Connection_Credentials_Store::save_activation($credentials) ||
            !class_exists(FB_Entitlement_Store::class) ||
            !FB_Entitlement_Store::save($entitlement)) {
            if ($recovered_identity) { update_option(FB_Connection_Credentials_Store::OPTION_LOCAL_IDENTITY, $identity, false); }
			self::restore_previous_activation($previous_credentials, $previous_envelope);
            return self::failure('fb_activation_persistence_failed', $response['status_code'], 'activation persistence failed');
        }
        return [
            'ok' => true,
            'status_code' => $response['status_code'],
            'request_id' => $request_id,
        ];
    }

    public static function fetch_entitlement(bool $force = false): array
    {
        if (!class_exists(FB_Entitlement_Store::class) || !FB_Entitlement_Store::acquire_lock()) {
            return self::failure('fb_entitlement_lifecycle_busy', 0, 'entitlement lifecycle busy');
        }
        try {
            return self::fetch_entitlement_locked($force);
        } finally {
            FB_Entitlement_Store::release_lock();
        }
    }

    private static function fetch_entitlement_locked(bool $force = false): array
    {
        if (!FB_Connection_Credentials_Store::has_credentials()) {
            return self::failure('license_credentials_missing', 0, 'license credentials missing');
        }
        $request_id = self::new_request_id();
        $body = self::encode_json([
            'contract_version' => self::CONTRACT_VERSION,
            'entitlement_transport_version' => self::ENTITLEMENT_TRANSPORT_VERSION,
            'request_id' => $request_id,
            'force_refresh' => $force,
			'installation_id' => FB_Connection_Credentials_Store::installation_id(),
        ]);
        $response = self::send_signed_license_request(self::ENTITLEMENT_ENDPOINT, $body, $request_id);
        if (empty($response['ok'])) {
            if (class_exists(FB_Entitlement_Store::class)) {
                FB_Entitlement_Store::save_error((string) ($response['error_code'] ?? 'entitlement_sync_failed'));
            }
            return $response;
        }
		$envelope = $response['decoded'];
		if (!class_exists(FB_Entitlement_Store::class) || !FB_Entitlement_Store::save($envelope)) {
            return self::failure('fb_entitlement_response_invalid', $response['status_code'], 'entitlement response invalid');
        }
		$entitlement = FB_Entitlement_Store::cached();
        return [
            'ok' => true,
            'status_code' => $response['status_code'],
            'entitlement' => $entitlement,
        ];
    }

    public static function deactivate(): array
    {
		if (!class_exists(FB_Entitlement_Store::class) || !FB_Entitlement_Store::acquire_lock()) {
			return self::failure('fb_entitlement_lifecycle_busy', 0, 'entitlement lifecycle busy');
		}
		try {
			return self::deactivate_locked();
		} finally {
			FB_Entitlement_Store::release_lock();
		}
	}

	private static function deactivate_locked(): array
    {
        if (class_exists(FB_Reconnect_Store::class) && FB_Reconnect_Store::has()) {
            return self::failure('fb_manual_reconnect_recovery_required', 0, 'reconnect recovery required');
        }
        if (!FB_Connection_Credentials_Store::has_credentials()) {
            return ['ok' => true, 'already_deactivated' => true, 'status_code' => 200];
        }
        $pending = FB_Connection_Credentials_Store::pending_deactivation();
        if (empty($pending['receipt'])) {
            $request_id = self::new_request_id();
            $body = self::encode_json([
                'contract_version' => self::CONTRACT_VERSION,
                'request_id' => $request_id,
                'installation_id' => FB_Connection_Credentials_Store::installation_id(),
            ]);
            $prepare = self::send_signed_license_request(self::DEACTIVATION_PREPARE_ENDPOINT, $body, $request_id);
            if (empty($prepare['ok'])) {
                return $prepare;
            }
            $data = $prepare['decoded'];
            if (!empty($data['already_deactivated'])) {
                self::complete_local_deactivation();
                return ['ok' => true, 'already_deactivated' => true, 'status_code' => 200];
            }
            if (!FB_Connection_Credentials_Store::save_pending_deactivation(
                (string) ($data['receipt'] ?? ''),
                (string) ($data['expires_at'] ?? '')
            )) {
                return self::failure('fb_deactivation_receipt_invalid', $prepare['status_code'], 'deactivation receipt invalid');
            }
            $pending = FB_Connection_Credentials_Store::pending_deactivation();
        }
        $body = self::encode_json([
            'contract_version' => self::CONTRACT_VERSION,
            'receipt' => (string) $pending['receipt'],
        ]);
        $confirm = self::send_raw(
            FB_Connection_Credentials_Store::base_url(),
            self::DEACTIVATION_CONFIRM_ENDPOINT,
            $body,
            ['content-type' => 'application/json']
        );
        if (empty($confirm['ok']) || ($confirm['decoded']['status'] ?? '') !== 'completed') {
            return $confirm;
        }
        self::complete_local_deactivation();
        return ['ok' => true, 'status_code' => $confirm['status_code']];
    }

    private static function send_action(
        string $action,
        string $action_version,
        array $payload,
        int $max_response_bytes = self::DEFAULT_MAX_RESPONSE_BYTES,
        ?string $request_id = null,
        int $total_timeout_seconds = 10
    ): array
    {
        self::load_connector();

        $client_version = self::client_version();
        if ($client_version === '') {
            return self::failure('fb_client_version_invalid', 0, 'plugin version invalid');
        }

        if (!class_exists(FB_Connection_Credentials_Store::class) || !FB_Connection_Credentials_Store::has_credentials()) {
            return [
                'ok' => false,
                'error_code' => 'fb_connection_credentials_missing',
                'status_code' => 0,
            ];
        }

        try {
            $config = new ConnectorConfig(
                FB_Connection_Credentials_Store::installation_id(),
                FB_Connection_Credentials_Store::shared_secret(),
                $client_version
            );
            $factory = new SignedRequestFactory($config);
            $request = $factory->create(
                'POST',
                self::PLUGIN_ENDPOINT,
                [
                    'action' => $action,
                    'action_version' => $action_version,
                    'payload' => $payload === [] ? (object) [] : $payload,
                ],
                [],
                null,
                null,
                $request_id
            );
            $transport = new HttpTransport(
                $total_timeout_seconds,
                $max_response_bytes
            );
            $response = $transport->send(FB_Connection_Credentials_Store::base_url(), $request);
        } catch (ConnectorException $e) {
            return self::failure('fb_connection_request_invalid', 0, $e->getMessage());
        } catch (\Throwable $e) {
            return self::failure('fb_connection_internal_error', 0, 'connection failed');
        }

        if ($response->isTransportError()) {
            return self::failure($response->errorCode(), $response->statusCode(), $response->errorMessagePublic());
        }

        $decoded = json_decode($response->body(), true);
        if (!is_array($decoded)) {
            return self::failure('fb_connection_response_invalid', $response->statusCode(), 'invalid response');
        }

        $ok = $response->statusCode() >= 200 && $response->statusCode() < 300 && ($decoded['status'] ?? '') === 'ok';
        if (!$ok) {
            $error = isset($decoded['error']['code']) ? sanitize_key((string) $decoded['error']['code']) : 'fb_connection_error';
            return self::failure($error, $response->statusCode(), 'connection error', $decoded);
        }

        if (in_array($action_version, ['fb_document_recovery_check_v1', 'fb_document_recovery_v1'], true)
            && (($decoded['action_version'] ?? null) !== $action_version
                || ($decoded['action'] ?? null) !== $action
                || ($decoded['request_id'] ?? null) !== $request->requestId())) {
            return self::failure('fb_connection_response_invalid', $response->statusCode(), 'invalid recovery response');
        }

        return [
            'ok' => true,
            'request_id' => isset($decoded['request_id']) ? sanitize_text_field((string) $decoded['request_id']) : $request->requestId(),
            'action' => isset($decoded['action']) ? sanitize_text_field((string) $decoded['action']) : $action,
            'action_version' => isset($decoded['action_version']) ? sanitize_text_field((string) $decoded['action_version']) : $action_version,
            'status_code' => $response->statusCode(),
            'data' => isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : [],
        ];
    }

    private static function plugin_version(): string
    {
        if (!defined('DACAR_FACTURAS_BONITAS_VERSION')) {
            return '';
        }

        $version = trim((string) DACAR_FACTURAS_BONITAS_VERSION);
        return preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version) === 1
            ? $version
            : '';
    }

    private static function client_version(): string
    {
        return self::format_client_version(self::plugin_version());
    }

    private static function format_client_version(string $version): string
    {
        $version = trim($version);
        if (preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version) !== 1) {
            return '';
        }

        return self::CLIENT_VERSION_PREFIX . $version;
    }

    private static function is_valid_preview_image_data(array $data): bool
    {
        $image_data_uri = isset($data['image_data_uri']) ? (string) $data['image_data_uri'] : '';
        $prefix = 'data:image/png;base64,';
        if (strpos($image_data_uri, $prefix) !== 0) {
            return false;
        }

        $encoded = substr($image_data_uri, strlen($prefix));
        if ($encoded === '' || preg_match('/[^A-Za-z0-9+\/=]/', $encoded) === 1) {
            return false;
        }

        $decoded = base64_decode($encoded, true);
        if (!is_string($decoded) || strncmp($decoded, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return false;
        }

        $image_bytes = isset($data['image_bytes']) ? (int) $data['image_bytes'] : 0;
        if ($image_bytes < 1 || $image_bytes !== strlen($decoded) || $image_bytes > self::PREVIEW_IMAGE_MAX_RESPONSE_BYTES) {
            return false;
        }

        if (isset($data['content_type']) && (string) $data['content_type'] !== 'image/png') {
            return false;
        }

        $image_info = @getimagesizefromstring($decoded);
        if (!is_array($image_info)
            || ($image_info['mime'] ?? '') !== 'image/png'
            || (int) ($image_info[0] ?? 0) < 1
            || (int) ($image_info[1] ?? 0) < 1
            || (int) ($image_info[0] ?? 0) > 4096
            || (int) ($image_info[1] ?? 0) > 4096
        ) {
            return false;
        }

        if (array_key_exists('image_sha256', $data)) {
            $hash = strtolower((string) $data['image_sha256']);
            if ($hash !== ''
                && (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1 || !hash_equals($hash, hash('sha256', $decoded)))
            ) {
                return false;
            }
        }

        return true;
    }

    private static function send_signed_license_request(string $path, string $body, string $request_id): array
    {
        $timestamp = (string) time();
        $body_hash = hash('sha256', $body);
        $headers = [
            'content-type' => 'application/json',
            'x-fb-contract-version' => self::CONTRACT_VERSION,
            'x-fb-request-id' => $request_id,
            'x-fb-timestamp' => $timestamp,
            'x-fb-site-id' => FB_Connection_Credentials_Store::site_id(),
            'x-fb-license-id' => FB_Connection_Credentials_Store::license_id(),
            'x-fb-domain' => FB_Connection_Credentials_Store::domain(),
            'x-fb-environment' => FB_Connection_Credentials_Store::environment(),
            'x-fb-body-sha256' => $body_hash,
        ];
        $canonical = implode("\n", [
            'POST',
            $path,
            $timestamp,
            $request_id,
            $headers['x-fb-license-id'],
            $headers['x-fb-site-id'],
            strtolower($headers['x-fb-domain']),
            strtolower($headers['x-fb-environment']),
            $body_hash,
            self::CONTRACT_VERSION,
        ]);
        $headers['x-fb-signature'] = hash_hmac(
            'sha256',
            $canonical,
            FB_Connection_Credentials_Store::shared_secret()
        );
        return self::send_raw(FB_Connection_Credentials_Store::base_url(), $path, $body, $headers);
    }

    private static function send_signed_contract(
        string $base_url,
        string $path,
        string $body,
        string $request_id,
        array $credentials
    ): array {
        $timestamp = (string) time();
        $body_hash = hash('sha256', $body);
        $headers = [
            'content-type' => 'application/json',
            'x-fb-contract-version' => self::CONTRACT_VERSION,
            'x-fb-request-id' => $request_id,
            'x-fb-timestamp' => $timestamp,
            'x-fb-site-id' => (string) $credentials['site_id'],
            'x-fb-license-id' => (string) $credentials['license_id'],
            'x-fb-domain' => (string) $credentials['domain'],
            'x-fb-environment' => (string) $credentials['environment'],
            'x-fb-body-sha256' => $body_hash,
        ];
        $canonical = implode("\n", [
            'POST', $path, $timestamp, $request_id,
            $headers['x-fb-license-id'], $headers['x-fb-site-id'],
            strtolower($headers['x-fb-domain']), strtolower($headers['x-fb-environment']),
            $body_hash, self::CONTRACT_VERSION,
        ]);
        $headers['x-fb-signature'] = hash_hmac('sha256', $canonical, (string) $credentials['shared_secret']);
        return self::send_contract_raw($base_url, $path, $body, $headers, 'confirm');
    }

    private static function valid_contract_credentials(array $credentials): bool
    {
        return trim((string) ($credentials['license_id'] ?? '')) !== ''
            && preg_match('/^fbsite_[A-Za-z0-9_-]{8,96}$/', (string) ($credentials['site_id'] ?? '')) === 1
            && trim((string) ($credentials['domain'] ?? '')) !== ''
            && in_array((string) ($credentials['environment'] ?? ''), ['production', 'staging', 'local', 'lab'], true)
            && strlen((string) ($credentials['shared_secret'] ?? '')) >= 32;
    }

    private static function send_contract_raw(
        string $base_url,
        string $path,
        string $body,
        array $headers,
        string $operation
    ): array {
        self::load_connector();
        try {
            $request = new SignedRequest('POST', $path, [], $body, $headers, '', '', hash('sha256', $body), '');
            $response = (new HttpTransport(10, self::DEFAULT_MAX_RESPONSE_BYTES))->send($base_url, $request);
        } catch (\Throwable $error) {
            return self::failure('fb_connection_internal_error', 0, 'connection failed');
        }
        if ($response->isTransportError()) {
            return self::failure($response->errorCode(), $response->statusCode(), $response->errorMessagePublic());
        }
        $decoded = json_decode($response->body(), true);
        if (!is_array($decoded)) {
            return self::failure('fb_connection_response_invalid', $response->statusCode(), 'invalid response');
        }
        if ($response->statusCode() < 200 || $response->statusCode() >= 300) {
            $code = (string) ($decoded['error']['code'] ?? 'fb_connection_error');
            return self::failure($code, $response->statusCode(), 'connection error', $decoded);
        }
        $valid = $operation === 'prepare'
            ? (($decoded['schema'] ?? '') === 'fb-manual-reconnect-prepare.v1')
            : (($decoded['ok'] ?? false) === true);
        return $valid
            ? ['ok' => true, 'status_code' => $response->statusCode(), 'decoded' => $decoded]
            : self::failure('fb_connection_response_invalid', $response->statusCode(), 'invalid response', $decoded);
    }

    private static function send_raw(string $base_url, string $path, string $body, array $headers): array
    {
        self::load_connector();
        try {
            $request = new SignedRequest('POST', $path, [], $body, $headers, '', '', hash('sha256', $body), '');
            $response = (new HttpTransport(10, self::DEFAULT_MAX_RESPONSE_BYTES))->send($base_url, $request);
        } catch (\Throwable $e) {
            return self::failure('fb_connection_internal_error', 0, 'connection failed');
        }
        if ($response->isTransportError()) {
            return self::failure($response->errorCode(), $response->statusCode(), $response->errorMessagePublic());
        }
        $decoded = json_decode($response->body(), true);
        if (!is_array($decoded)) {
            return self::failure('fb_connection_response_invalid', $response->statusCode(), 'invalid response');
        }
		$is_entitlement_envelope = $path === self::ENTITLEMENT_ENDPOINT &&
			($decoded['schema'] ?? '') === 'fb_entitlement_envelope_v1';
        if ($response->statusCode() < 200 || $response->statusCode() >= 300 ||
			(($decoded['ok'] ?? false) !== true && !$is_entitlement_envelope)) {
            $error = isset($decoded['error']['code']) ? (string) $decoded['error']['code'] : 'fb_connection_error';
            return self::failure($error, $response->statusCode(), 'connection error', $decoded);
        }
        return ['ok' => true, 'status_code' => $response->statusCode(), 'decoded' => $decoded];
    }

    private static function complete_local_deactivation(): void
    {
        FB_Connection_Credentials_Store::clear_pending_deactivation();
        FB_Connection_Credentials_Store::clear_activation();
        if (class_exists(FB_Entitlement_Store::class)) {
            FB_Entitlement_Store::clear();
        }
    }

	private static function restore_previous_activation(array $credentials, array $envelope): void
	{
		FB_Connection_Credentials_Store::clear_activation();
		if (class_exists(FB_Entitlement_Store::class)) {
			FB_Entitlement_Store::clear();
		}
		if ($credentials !== [] && $envelope !== [] &&
			FB_Connection_Credentials_Store::restore_activation($credentials) &&
			class_exists(FB_Entitlement_Store::class)) {
			FB_Entitlement_Store::restore_verified($envelope);
		}
	}

    private static function encode_json(array $data): string
    {
        $json = wp_json_encode($data, JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '';
    }

    private static function new_request_id(): string
    {
        try {
            return 'fbreq_' . rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        } catch (\Throwable $e) {
            return 'fbreq_' . hash('sha256', uniqid('', true) . microtime(true));
        }
    }

    private static function failure(string $code, int $status_code, string $message, array $raw = []): array
    {
        $result = [
            'ok' => false,
            'error_code' => sanitize_key($code !== '' ? $code : 'fb_connection_error'),
            'status_code' => $status_code,
            'message' => sanitize_text_field($message),
            'response' => $raw,
        ];
        if ($result['error_code'] === 'fb_cloud_integration_pending') {
            $result['retryable'] = false;
        }
        return $result;
    }

    private static function load_connector(): void
    {
        $files = [
            'ConnectorException.php',
            'Hkdf.php',
            'ConnectorConfig.php',
            'CanonicalRequest.php',
            'EnvelopeBuilder.php',
            'NonceGenerator.php',
            'RequestId.php',
            'Signer.php',
            'SignedRequest.php',
            'SignedRequestFactory.php',
            'TransportResponse.php',
            'DestinationPolicy.php',
            'HttpTransport.php',
        ];
        foreach ($files as $file) {
            $path = DACAR_FACTURAS_BONITAS_PATH . 'includes/connector/dacar-connector/' . $file;
            if (file_exists($path)) {
                require_once $path;
            }
        }
    }
}
