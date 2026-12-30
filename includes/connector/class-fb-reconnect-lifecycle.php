<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Crash-safe fbman2 reconnect integrated into the current Premium runtime. */
final class FB_Reconnect_Lifecycle
{
    private const CONTRACT_VERSION = '2026-05-31';
    private const ENTITLEMENT_TRANSPORT_VERSION = 'fb_entitlement_transport_v2';

    public static function is_token(string $token): bool
    {
        return preg_match('/^fbman2:[A-Za-z0-9_-]{24,120}$/', trim($token)) === 1;
    }

    /** Called while the entitlement lifecycle lock is already held. */
    public static function activate_locked(string $token): array
    {
        $token = trim($token);
        if (!self::is_token($token)) {
            return self::failure('fb_manual_reconnect_token_invalid');
        }
        if (FB_Reconnect_Store::has()) {
            return self::resume_locked();
        }

        $identity = FB_Connection_Credentials_Store::ensure_local_identity();
        $domain = FB_Connection_Credentials_Store::current_domain();
        $environment = FB_Connection_Credentials_Store::current_environment();
        $base_url = FB_Connection_Credentials_Store::activation_base_url();
        $home_url = function_exists('home_url') ? (string) home_url('/') : 'https://' . $domain;
        if ($domain === '' || $base_url === '' || $home_url === '') {
            return self::failure('fb_activation_input_invalid');
        }

        $prepare_request_id = self::request_id();
        $response = FB_Cerebro_Client::reconnect_prepare([
            'schema' => 'fb-manual-reconnect-prepare-request.v1',
            'request_id' => $prepare_request_id,
            'installation_id' => $identity['installation_id'],
            'site_id' => $identity['site_id'],
            'domain' => $domain,
            'home_url' => $home_url,
            'environment' => $environment,
        ], $token, $base_url);
        if (empty($response['ok'])) {
            return $response;
        }
        $data = isset($response['decoded']) && is_array($response['decoded']) ? $response['decoded'] : [];
        $expires = strtotime((string) ($data['expires_at'] ?? ''));
        if (
            ($data['schema'] ?? '') !== 'fb-manual-reconnect-prepare.v1'
            || preg_match('/^fbmanreconnect_[a-f0-9]{32}$/', (string) ($data['reconnect_token_id'] ?? '')) !== 1
            || preg_match('/^fbmanlicense_[a-f0-9]{32}$/', (string) ($data['manual_license_id'] ?? '')) !== 1
            || ($data['installation_id'] ?? '') !== $identity['installation_id']
            || ($data['site_id'] ?? '') !== $identity['site_id']
            || !hash_equals($domain, strtolower((string) ($data['domain'] ?? '')))
            || strlen((string) ($data['auth_secret'] ?? '')) < 32
            || preg_match('/^[A-Za-z0-9._-]{3,96}$/', (string) ($data['auth_kid'] ?? '')) !== 1
            || $expires === false || $expires <= time() || $expires > time() + 7200
            || !is_bool($data['idempotent'] ?? null)
        ) {
            return self::failure('fb_manual_reconnect_prepare_invalid', (int) ($response['status_code'] ?? 0));
        }
        $active = FB_Connection_Credentials_Store::credentials();
        if ($active !== [] && !hash_equals((string) $active['license_id'], (string) $data['manual_license_id'])) {
            return self::failure('fb_manual_reconnect_active_license_conflict');
        }
        if (!FB_Reconnect_Store::save_prepared([
            'base_url' => $base_url,
            'reconnect_token_id' => (string) $data['reconnect_token_id'],
            'manual_license_id' => (string) $data['manual_license_id'],
            'prepare_request_id' => $prepare_request_id,
            'confirm_request_id' => self::request_id(),
            'installation_id' => $identity['installation_id'],
            'site_id' => $identity['site_id'],
            'domain' => $domain,
            'home_url' => $home_url,
            'environment' => $environment,
            'kid' => (string) $data['auth_kid'],
            'shared_secret' => (string) $data['auth_secret'],
            'expires_at' => (int) $expires,
        ])) {
            return self::failure('fb_manual_reconnect_persistence_failed');
        }
        return self::resume_locked();
    }

    public static function resume(): array
    {
        if (!class_exists(FB_Entitlement_Store::class) || !FB_Entitlement_Store::acquire_lock()) {
            return self::failure('fb_entitlement_lifecycle_busy');
        }
        try {
            return self::resume_locked();
        } finally {
            FB_Entitlement_Store::release_lock();
        }
    }

    /** Called with the entitlement lifecycle lock held. */
    public static function resume_locked(): array
    {
        $pending = FB_Reconnect_Store::get();
        if ($pending === []) {
            return self::failure('fb_manual_reconnect_pending_missing');
        }

        if (($pending['phase'] ?? '') === 'synchronizing') {
            return self::finish_synchronization();
        }
        if (($pending['phase'] ?? '') === 'prepared') {
            if ((int) $pending['expires_at'] <= time()) {
                FB_Reconnect_Store::clear();
                return self::failure('fb_manual_reconnect_token_expired', 410);
            }
            if (!FB_Reconnect_Store::transition('prepared', 'confirming')) {
                return self::failure('fb_manual_reconnect_persistence_failed');
            }
            $pending = FB_Reconnect_Store::get();
        }

        $active = FB_Connection_Credentials_Store::credentials();
        if ($active !== [] && !hash_equals((string) $active['license_id'], (string) $pending['manual_license_id'])) {
            return self::failure('fb_manual_reconnect_active_license_conflict');
        }
        $provisional = FB_Reconnect_Store::provisional_credentials($pending);
        $response = FB_Cerebro_Client::reconnect_confirm([
            'schema' => 'fb-manual-reconnect-confirm-request.v1',
            'reconnect_token_id' => $pending['reconnect_token_id'],
            'request_id' => $pending['confirm_request_id'],
            'installation_id' => $pending['installation_id'],
            'site_id' => $pending['site_id'],
            'domain' => $pending['domain'],
            'home_url' => $pending['home_url'],
            'environment' => $pending['environment'],
        ], $provisional, $pending['base_url']);
        if (empty($response['ok'])) {
            $terminal = (int) ($response['status_code'] ?? 0) === 410
                && in_array((string) ($response['error_code'] ?? ''), [
                    'manual_reconnect_token_expired',
                    'manual_reconnect_token_superseded',
                ], true);
            if ($terminal) {
                FB_Reconnect_Store::clear();
            }
            return $response;
        }

        $data = isset($response['decoded']) && is_array($response['decoded']) ? $response['decoded'] : [];
        $auth = isset($data['fb_auth']) && is_array($data['fb_auth']) ? $data['fb_auth'] : [];
        $assigned = isset($data['assigned_cerebro']) && is_array($data['assigned_cerebro']) ? $data['assigned_cerebro'] : [];
        $envelope = isset($data['entitlement']) && is_array($data['entitlement']) ? $data['entitlement'] : [];
        $credentials = [
            'base_url' => (string) ($assigned['base_url'] ?? ''),
            'installation_id' => (string) ($data['installation_id'] ?? ''),
            'license_id' => (string) ($data['license_id'] ?? ''),
            'site_id' => (string) ($data['site_id'] ?? ''),
            'kid' => (string) ($auth['kid'] ?? ''),
            'shared_secret' => (string) ($auth['secret'] ?? ''),
            'domain' => (string) $pending['domain'],
            'environment' => (string) $pending['environment'],
        ];
        $expected = [
            'license_id' => $pending['manual_license_id'],
            'installation_id' => $pending['installation_id'],
            'site_id' => $pending['site_id'],
            'domain' => $pending['domain'],
            'environment' => $pending['environment'],
        ];
        $verified = class_exists(FB_Entitlement_Verifier::class)
            ? FB_Entitlement_Verifier::verify($envelope, $expected)
            : ['ok' => false];
        if (
            ($data['ok'] ?? false) !== true
            || ($data['contract_version'] ?? '') !== self::CONTRACT_VERSION
            || ($data['entitlement_transport_version'] ?? '') !== self::ENTITLEMENT_TRANSPORT_VERSION
            || ($data['request_id'] ?? '') !== $pending['confirm_request_id']
            || $credentials['license_id'] !== $pending['manual_license_id']
            || $credentials['installation_id'] !== $pending['installation_id']
            || $credentials['site_id'] !== $pending['site_id']
            || $credentials['kid'] !== $pending['kid']
            || !hash_equals((string) $pending['shared_secret'], $credentials['shared_secret'])
            || ($auth['alg'] ?? '') !== 'HMAC-SHA256'
            || empty($verified['ok'])
        ) {
            return self::failure('fb_manual_reconnect_confirm_invalid', (int) ($response['status_code'] ?? 0));
        }

        if (($pending['phase'] ?? '') === 'confirming' && !FB_Reconnect_Store::transition('confirming', 'promoting')) {
            return self::failure('fb_manual_reconnect_persistence_failed');
        }
        if (!FB_Connection_Credentials_Store::save_activation($credentials)) {
            return self::failure('fb_manual_reconnect_promotion_failed');
        }
        // From this point B is durable; the revoked A snapshot must never return.
        if (!FB_Entitlement_Store::save($envelope, $expected)) {
            return self::failure('fb_manual_reconnect_promotion_failed');
        }
        FB_Connection_Credentials_Store::clear_pending_deactivation();
        if (!FB_Reconnect_Store::transition('promoting', 'synchronizing')) {
            return self::failure('fb_manual_reconnect_persistence_failed');
        }
        return self::finish_synchronization();
    }

    private static function finish_synchronization(): array
    {
        if (!class_exists(FB_Document_State_Coordinator::class)) {
            return self::failure('fb_document_state_coordinator_unavailable');
        }
        $sync = FB_Document_State_Coordinator::ensure_ready(true, false);
        if (empty($sync['ok'])) {
            // B remains active and the journal makes the synchronization retryable.
            return [
                'ok' => true,
                'status_code' => 200,
                'reconnected' => true,
                'synchronization_pending' => true,
                'error_code' => sanitize_key((string) ($sync['error_code'] ?? 'fb_document_state_unavailable')),
            ];
        }
        FB_Reconnect_Store::clear();
        return ['ok' => true, 'status_code' => 200, 'reconnected' => true];
    }

    private static function request_id(): string
    {
        try {
            return 'fbreq_' . rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        } catch (\Throwable $error) {
            return 'fbreq_' . hash('sha256', uniqid('', true) . microtime(true));
        }
    }

    private static function failure(string $code, int $status = 0): array
    {
        return [
            'ok' => false,
            'error_code' => function_exists('sanitize_key') ? sanitize_key($code) : strtolower($code),
            'status_code' => $status,
        ];
    }
}
