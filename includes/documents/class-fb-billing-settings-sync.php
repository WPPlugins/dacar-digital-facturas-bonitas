<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Billing_Settings_Sync
{
    public const SYNC_OPTION = 'dacar_fb_billing_settings_sync_v1';
    public const PENDING_STALE_SECONDS = 600;

    public static function should_sync(): bool
    {
        return class_exists(FB_Connection_Credentials_Store::class)
            && FB_Connection_Credentials_Store::has_credentials();
    }

    public static function should_sync_tab(string $tab): bool
    {
        return in_array(sanitize_key($tab), ['general', 'facturas', 'documento-cortesia'], true);
    }

    public static function state(): array
    {
        $state = function_exists('get_option') ? get_option(self::SYNC_OPTION, []) : [];
        $state = is_array($state) ? self::sanitize_state($state) : [];
        $stored_owner = (string) ($state['owner_fingerprint'] ?? '');
        $current_owner = class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '';
        if ($stored_owner !== '' && $current_owner !== '' && !hash_equals($stored_owner, $current_owner)) {
            $state = [
                'status' => 'unavailable',
                'local_config_hash' => '',
                'remote_config_hash' => '',
                'last_error_code' => 'fb_billing_settings_owner_changed',
                'owner_fingerprint' => $current_owner,
                'updated_at' => gmdate('c'),
            ];
            self::write_state($state);
            return $state;
        }
        if (($state['status'] ?? '') !== 'pending') {
            return $state;
        }
        $updated = isset($state['updated_at']) ? strtotime((string) $state['updated_at']) : false;
        if ($updated !== false && $updated >= time() - self::PENDING_STALE_SECONDS) {
            return $state;
        }
        $state['status'] = 'unavailable';
        $state['last_error_code'] = 'fb_billing_settings_pending_stale';
        $state['updated_at'] = gmdate('c');
        self::write_state($state);
        return $state;
    }

    /**
     * GET-first reconciliation for a freshly activated/reconnected owner.
     * It never overwrites a different remote document and never creates a new
     * version merely to attach the local owner fingerprint.
     */
    public static function refresh_for_current_owner(array $settings, bool $allow_adoption = true): array
    {
        $built = self::build($settings);
        $owner = class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '';
        if (empty($built['ok'])) {
            return $built;
        }
        if ($owner === '') {
            return self::error('fb_billing_settings_owner_unavailable', 'unavailable');
        }
        $local_hash = (string) $built['local_config_hash'];
        $response = FB_Cerebro_Client::billing_settings_get();
        if (!empty($response['ok'])) {
            $remote = self::valid_remote_data($response['data'] ?? []);
            if (empty($remote['ok'])) {
                self::store_state('error_visible', 'fb_billing_settings_remote_response_invalid', $local_hash, '');
                return self::error('fb_billing_settings_remote_response_invalid', 'error_visible', $local_hash);
            }
            if ($remote['config_hash'] === $local_hash) {
                self::store_state('synced', '', $local_hash, $remote['config_hash']);
                return ['ok' => true, 'status' => 'synced', 'data' => $remote, 'legacy_owner_attached' => true];
            }
            self::store_state('conflict', 'fb_billing_settings_native_conflict', $local_hash, $remote['config_hash']);
            return self::error('fb_billing_settings_native_conflict', 'conflict', $local_hash);
        }

        $code = sanitize_key((string) ($response['error_code'] ?? 'fb_billing_settings_sync_failed'));
        if ($code !== 'fb_billing_settings_not_found') {
            self::store_state('unavailable', $code, $local_hash, '');
            return self::error($code, 'unavailable', $local_hash);
        }
        if (!$allow_adoption || !method_exists(FB_Cerebro_Client::class, 'reconnect_state_adopt')) {
            self::store_state('remote_missing', '', $local_hash, '');
            return self::error('fb_billing_settings_not_found', 'remote_missing', $local_hash);
        }

        $adoption = FB_Cerebro_Client::reconnect_state_adopt();
        if (empty($adoption['ok'])) {
            $adopt_code = sanitize_key((string) ($adoption['error_code'] ?? 'fb_reconnect_state_unavailable'));
            $status = $adopt_code === 'fb_reconnect_state_lineage_not_found' ? 'remote_missing' : 'unavailable';
            self::store_state($status, $adopt_code, $local_hash, '');
            return self::error($adopt_code, $status, $local_hash);
        }
        $result = sanitize_key((string) ($adoption['data']['result'] ?? ''));
        if (!in_array($result, ['adopted', 'already_adopted'], true)) {
            self::store_state('error_visible', 'fb_reconnect_state_response_invalid', $local_hash, '');
            return self::error('fb_reconnect_state_response_invalid', 'error_visible', $local_hash);
        }

        // The adoption response is not authority for the document: read it back.
        return self::refresh_for_current_owner($settings, false);
    }

    public static function save(array $settings, string $expected_config_hash = ''): array
    {
        $built = self::build($settings);
        if (empty($built['ok'])) {
            self::store_state('error_visible', (string) ($built['error_code'] ?? 'fb_billing_settings_invalid'), '', '');
            return $built;
        }
        $local_hash = (string) $built['local_config_hash'];
        $expected = self::safe_hash($expected_config_hash);
        if ($expected_config_hash !== '' && $expected === '') {
            self::store_state('error_visible', 'fb_billing_settings_expected_hash_invalid', $local_hash, '');
            return self::error('fb_billing_settings_expected_hash_invalid', 'error_visible', $local_hash);
        }
        self::store_state('local_dirty', '', $local_hash, $expected);
        if (!self::should_sync() || !class_exists(FB_Cerebro_Client::class)) {
            self::store_state('unavailable', 'fb_billing_settings_client_unavailable', $local_hash, $expected);
            return self::error('fb_billing_settings_client_unavailable', 'unavailable', $local_hash);
        }

        if ($expected === '') {
            $bootstrap = self::bootstrap_remote($settings, $built);
            if (empty($bootstrap['ok'])) {
                if (($bootstrap['status'] ?? '') !== 'remote_missing') {
                    return $bootstrap;
                }
            } else {
                if (!empty($bootstrap['already_synced'])) {
                    self::store_state('synced', '', $local_hash, $bootstrap['expected_config_hash']);
                    return ['ok' => true, 'status' => 'synced', 'data' => $bootstrap['data'], 'config_hash' => $local_hash];
                }
                $settings = $bootstrap['settings'];
                $built = $bootstrap['built'];
                $local_hash = (string) $built['local_config_hash'];
                $expected = (string) $bootstrap['expected_config_hash'];
                if (class_exists(FB_Settings::class)) {
                    FB_Settings::update($settings);
                }
                self::store_state('local_dirty', '', $local_hash, $expected);
            }
        }

        self::store_state('pending', '', $local_hash, $expected);
        $response = FB_Cerebro_Client::billing_settings_save([
            'billing_settings' => $built['payload'],
            'expected_config_hash' => $expected,
        ]);
        if (empty($response['ok'])) {
            $code = sanitize_key((string) ($response['error_code'] ?? 'fb_billing_settings_sync_failed'));
            if (in_array($code, ['fb_billing_settings_conflict', 'fb_billing_settings_series_in_use'], true)) {
                $status = 'conflict';
            } elseif ($code === 'fb_billing_settings_payload_invalid') {
                $status = 'error_visible';
            } else {
                $status = 'unavailable';
            }
            self::store_state($status, $code, $local_hash, $expected);
            return self::error($code, $status, $local_hash);
        }

        $data = self::valid_remote_data($response['data'] ?? []);
        if (empty($data['ok']) || $data['config_hash'] !== $local_hash) {
            self::store_state('error_visible', 'fb_billing_settings_remote_hash_mismatch', $local_hash, (string) ($data['config_hash'] ?? ''));
            return self::error('fb_billing_settings_remote_hash_mismatch', 'error_visible', $local_hash);
        }

        self::store_state('synced', '', $local_hash, $data['config_hash']);
        return ['ok' => true, 'status' => 'synced', 'data' => $data, 'config_hash' => $data['config_hash']];
    }

    public static function get_remote(): array
    {
        if (!self::should_sync() || !class_exists(FB_Cerebro_Client::class)) {
            return self::error('fb_billing_settings_client_unavailable', 'unavailable');
        }
        $response = FB_Cerebro_Client::billing_settings_get();
        if (empty($response['ok'])) {
            $code = sanitize_key((string) ($response['error_code'] ?? 'fb_billing_settings_sync_failed'));
            if ($code === 'fb_billing_settings_not_found') {
                self::store_state('remote_missing', '', (string) (self::state()['local_config_hash'] ?? ''), '');
                return ['ok' => false, 'status' => 'remote_missing', 'error_code' => $code];
            }
            self::store_state('unavailable', $code, (string) (self::state()['local_config_hash'] ?? ''), '');
            return self::error($code, 'unavailable');
        }
        $data = self::valid_remote_data($response['data'] ?? []);
        if (empty($data['ok'])) {
            self::store_state('error_visible', 'fb_billing_settings_remote_response_invalid', '', '');
            return self::error('fb_billing_settings_remote_response_invalid', 'error_visible');
        }
        $state = self::state();
        $local_hash = self::safe_hash((string) ($state['local_config_hash'] ?? ''));
        if (in_array((string) ($state['status'] ?? ''), ['local_dirty', 'pending', 'conflict'], true)) {
            return ['ok' => true, 'status' => (string) $state['status'], 'data' => $data];
        }
        $status = $local_hash !== '' && $local_hash === $data['config_hash'] ? 'synced' : 'conflict';
        self::store_state($status, '', $local_hash, $data['config_hash']);
        return ['ok' => true, 'status' => $status, 'data' => $data];
    }

    public static function reconcile(array $settings, array $remote_data): array
    {
        $remote = self::valid_remote_data($remote_data);
        if (empty($remote['ok'])) {
            return self::error('fb_billing_settings_remote_response_invalid', 'error_visible');
        }
        if ($remote['origin'] !== 'courtesy_migration') {
            return self::error('fb_billing_settings_native_conflict', 'conflict');
        }
        $built = self::build($settings);
        if (empty($built['ok'])) {
            return $built;
        }
        $merged = $built['payload'];
        $remote_config = $remote['billing_settings'];
        $merged['document']['courtesy_enabled'] = !empty($remote_config['document']['courtesy_enabled']);
        $merged['numbering']['courtesy'] = $remote_config['numbering']['courtesy'];
        return ['ok' => true, 'billing_settings' => $merged, 'expected_config_hash' => $remote['config_hash']];
    }

    private static function bootstrap_remote(array $settings, array $built): array
    {
        $response = FB_Cerebro_Client::billing_settings_get();
        if (empty($response['ok'])) {
            $code = sanitize_key((string) ($response['error_code'] ?? 'fb_billing_settings_sync_failed'));
            if ($code === 'fb_billing_settings_not_found') {
                self::store_state('remote_missing', '', (string) $built['local_config_hash'], '');
                return ['ok' => false, 'status' => 'remote_missing', 'error_code' => $code];
            }
            self::store_state('unavailable', $code, (string) $built['local_config_hash'], '');
            return self::error($code, 'unavailable', (string) $built['local_config_hash']);
        }
        $remote = self::valid_remote_data($response['data'] ?? []);
        if (empty($remote['ok'])) {
            self::store_state('error_visible', 'fb_billing_settings_remote_response_invalid', (string) $built['local_config_hash'], '');
            return self::error('fb_billing_settings_remote_response_invalid', 'error_visible', (string) $built['local_config_hash']);
        }
        if ($remote['origin'] === 'billing_native') {
            if ($remote['config_hash'] === (string) $built['local_config_hash']) {
                return [
                    'ok' => true, 'already_synced' => true,
                    'expected_config_hash' => $remote['config_hash'], 'data' => $remote,
                    'settings' => $settings, 'built' => $built,
                ];
            }
            self::store_state('conflict', 'fb_billing_settings_native_conflict', (string) $built['local_config_hash'], $remote['config_hash']);
            return self::error('fb_billing_settings_native_conflict', 'conflict', (string) $built['local_config_hash']);
        }
        $settings = self::merge_migrated_courtesy_into_settings($settings, $remote['billing_settings']);
        $rebuilt = self::build($settings);
        if (empty($rebuilt['ok'])) {
            return $rebuilt;
        }
        return [
            'ok' => true, 'already_synced' => false,
            'expected_config_hash' => $remote['config_hash'], 'data' => $remote,
            'settings' => $settings, 'built' => $rebuilt,
        ];
    }

    private static function merge_migrated_courtesy_into_settings(array $settings, array $remote): array
    {
        $enabled = !empty($remote['document']['courtesy_enabled']);
        $line = isset($remote['numbering']['courtesy']) && is_array($remote['numbering']['courtesy'])
            ? $remote['numbering']['courtesy']
            : [];
        $normalized = FB_Numbering_Series::canonicalize($line['series'] ?? '', true);
        $padding = (int) ($line['padding'] ?? 0);
        if (empty($normalized['ok']) || $padding < 6 || $padding > 12) {
            return $settings;
        }
        if (!isset($settings['document']) || !is_array($settings['document'])) {
            $settings['document'] = [];
        }
        if (!isset($settings['numbering']) || !is_array($settings['numbering'])) {
            $settings['numbering'] = [];
        }
        $settings['document']['courtesy_enabled'] = $enabled;
        $settings['numbering']['courtesy'] = ['prefix' => $normalized['prefix'], 'padding' => $padding];
        return $settings;
    }

    private static function build(array $settings): array
    {
        if (!class_exists(FB_Billing_Settings_Payload::class)) {
            return self::error('fb_billing_settings_builder_unavailable', 'error_visible');
        }
        if (FB_Settings::missing_issuer_fields($settings['seller'] ?? [])) {
            return self::error('fb_issuer_incomplete');
        }
        return FB_Billing_Settings_Payload::build($settings);
    }

    private static function valid_remote_data($value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $hash = self::safe_hash((string) ($value['config_hash'] ?? ''));
        $origin = sanitize_key((string) ($value['origin'] ?? ''));
        $config = isset($value['billing_settings']) && is_array($value['billing_settings']) ? $value['billing_settings'] : [];
        if ($hash === '' || !in_array($origin, ['billing_native', 'courtesy_migration'], true) || $config === []) {
            return [];
        }
        return ['ok' => true, 'config_hash' => $hash, 'origin' => $origin, 'billing_settings' => $config];
    }

    private static function sanitize_state(array $state): array
    {
        $allowed = ['synced', 'local_dirty', 'pending', 'conflict', 'error_visible', 'remote_missing', 'unavailable'];
        $status = sanitize_key((string) ($state['status'] ?? ''));
        return [
            'status' => in_array($status, $allowed, true) ? $status : 'unavailable',
            'local_config_hash' => self::safe_hash((string) ($state['local_config_hash'] ?? '')),
            'remote_config_hash' => self::safe_hash((string) ($state['remote_config_hash'] ?? '')),
            'last_error_code' => sanitize_key((string) ($state['last_error_code'] ?? '')),
            'owner_fingerprint' => class_exists(FB_Owner_Context::class)
                ? FB_Owner_Context::sanitize($state['owner_fingerprint'] ?? '')
                : '',
            'updated_at' => sanitize_text_field((string) ($state['updated_at'] ?? '')),
        ];
    }

    private static function store_state(string $status, string $error_code, string $local_hash, string $remote_hash): void
    {
        self::write_state([
            'status' => $status,
            'local_config_hash' => self::safe_hash($local_hash),
            'remote_config_hash' => self::safe_hash($remote_hash),
            'last_error_code' => sanitize_key($error_code),
            'owner_fingerprint' => class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '',
            'updated_at' => gmdate('c'),
        ]);
    }

    private static function write_state(array $state): void
    {
        if (!function_exists('update_option')) {
            return;
        }
        update_option(self::SYNC_OPTION, self::sanitize_state($state), false);
    }

    private static function safe_hash(string $hash): string
    {
        $hash = strtolower(trim($hash));
        return preg_match('/^sha256:[a-f0-9]{64}$/', $hash) === 1 ? $hash : '';
    }

    private static function error(string $code, string $status = 'error_visible', string $local_hash = ''): array
    {
        return ['ok' => false, 'status' => $status, 'error_code' => sanitize_key($code), 'local_config_hash' => $local_hash];
    }
}
