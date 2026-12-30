<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Document_Mode_State
{
    public const SCHEMA = 'fb-document-mode-v1';
    public const OPTION = 'dacar_fb_document_mode_state_v1';

    public static function authority(): string
    {
        if (!class_exists(FB_Plan::class)) {
            return 'unavailable';
        }
        $tier = FB_Plan::sanitize_tier(FB_Plan::resolve_tier());
        if ($tier === '') {
            return 'unavailable';
        }
        return $tier === 'free' ? 'free' : 'premium';
    }

    public static function refresh(): array
    {
        if (self::authority() !== 'premium' || !class_exists(FB_Cerebro_Client::class)) {
            self::store_error('fb_document_mode_authority_unavailable');
            return self::error('fb_document_mode_authority_unavailable');
        }
        $response = FB_Cerebro_Client::document_mode_get();
        if (empty($response['ok'])) {
            $code = (string) ($response['error_code'] ?? 'fb_document_mode_unavailable');
            self::store_error($code);
            return self::error($code);
        }
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        $projection = self::normalize_projection($data);
        if (empty($projection['ok'])) {
            self::store_error('fb_document_mode_response_invalid');
            return self::error('fb_document_mode_response_invalid');
        }

        $state = [
            'status' => 'confirmed',
            'error_code' => '',
            'owner_fingerprint' => class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '',
            'projection' => $projection['data'],
            'updated_at' => gmdate('c'),
        ];
        self::write_state($state);
        return ['ok' => true, 'status' => 'confirmed', 'data' => $projection['data']];
    }

    public static function should_refresh(int $ttl_seconds = 300): bool
    {
        if (self::authority() !== 'premium') {
            return false;
        }
        $state = self::state();
        if (($state['status'] ?? '') !== 'confirmed'
            || empty($state['projection'])
            || !class_exists(FB_Owner_Context::class)
            || !FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')) {
            return true;
        }
        $updated = isset($state['updated_at']) ? strtotime((string) $state['updated_at']) : false;
        return $updated === false || $updated < (time() - max(30, $ttl_seconds));
    }

    public static function effective(): array
    {
        $authority = self::authority();
        if ($authority === 'free') {
            $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
            $enabled = !empty($settings['document']['courtesy_enabled']);
            return [
                'ok' => true,
                'authority' => 'free_local',
                'selected_mode' => $enabled ? 'courtesy_document' : 'legal_invoice',
                'courtesy_effective' => $enabled,
            ];
        }
        if ($authority !== 'premium') {
            return self::error('fb_document_mode_authority_unavailable');
        }
        $state = self::state();
        $projection = isset($state['projection']) && is_array($state['projection'])
            ? $state['projection']
            : [];
        if (($state['status'] ?? '') !== 'confirmed' || $projection === []) {
            return self::error((string) ($state['error_code'] ?? 'fb_document_mode_not_confirmed'));
        }
        if (!class_exists(FB_Owner_Context::class) || !FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')) {
            return self::error('fb_document_mode_owner_changed');
        }
        return [
            'ok' => true,
            'authority' => 'cerebro_postgres',
            'selected_mode' => (string) ($projection['selected_mode'] ?? ''),
            'courtesy_effective' => !empty($projection['courtesy_effective']),
            'projection' => $projection,
        ];
    }

    public static function state(): array
    {
        $state = function_exists('get_option') ? get_option(self::OPTION, []) : [];
        return is_array($state) ? $state : [];
    }

    private static function normalize_projection(array $data): array
    {
        $country = strtoupper(trim((string) ($data['country_code'] ?? '')));
        $region = sanitize_key((string) ($data['region_code'] ?? ''));
        if (($data['schema'] ?? '') !== self::SCHEMA
            || preg_match('/^[A-Z]{2}$/', $country) !== 1
            || $region === ''
            || !isset($data['allowed_modes'])
            || !is_array($data['allowed_modes'])) {
            return self::error('fb_document_mode_response_invalid');
        }
        $allowed = array_values(array_unique(array_filter(array_map('sanitize_key', $data['allowed_modes']))));
        $default = sanitize_key((string) ($data['default_mode'] ?? ''));
        $selected = sanitize_key((string) ($data['selected_mode'] ?? ''));
        if ($allowed === []
            || $default === '' || !in_array($default, $allowed, true)
            || $selected === '' || !in_array($selected, $allowed, true)) {
            return self::error('fb_document_mode_response_invalid');
        }
        $hash = trim((string) ($data['courtesy_config_hash'] ?? ''));
        if ($hash !== '' && preg_match('/^sha256:[a-f0-9]{64}$/', $hash) !== 1) {
            return self::error('fb_document_mode_response_invalid');
        }
        $types = [];
        if (array_key_exists('allowed_document_types', $data)) {
            if (!is_array($data['allowed_document_types'])) {
                return self::error('fb_document_mode_response_invalid');
            }
            foreach ($data['allowed_document_types'] as $type) {
                if (!is_string($type) || !in_array($type, ['normal', 'simplified', 'courtesy'], true)) {
                    return self::error('fb_document_mode_response_invalid');
                }
                $types[] = $type;
            }
            $types = array_values(array_unique($types));
        }
        if ($selected === 'simplified_invoice'
            && (!in_array('simplified', $types, true) || in_array('normal', $types, true))) {
            return self::error('fb_document_mode_response_invalid');
        }
        return ['ok' => true, 'data' => [
            'allowed_document_types' => $types,
            'schema' => self::SCHEMA,
            'country_code' => $country,
            'region_code' => $region,
            'default_mode' => $default,
            'allowed_modes' => $allowed,
            'courtesy_required' => !empty($data['courtesy_required']),
            'selected_mode' => $selected,
            'selected_mode_requires_issuer' => !empty($data['selected_mode_requires_issuer']),
            'courtesy_effective' => !empty($data['courtesy_effective']),
            'courtesy_config_status' => sanitize_key((string) ($data['courtesy_config_status'] ?? '')),
            'courtesy_config_hash' => $hash,
            'reason_code' => sanitize_key((string) ($data['reason_code'] ?? '')),
        ]];
    }

    private static function store_error(string $error_code): void
    {
        $owner = class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '';
        $state = [
            'status' => 'error',
            'error_code' => sanitize_key($error_code),
            'owner_fingerprint' => $owner,
            'updated_at' => gmdate('c'),
        ];
        if (in_array($error_code, ['transport_connection_failed', 'transport_request_blocked', 'fb_document_mode_authority_unavailable'], true)) {
            $previous = self::state();
            if ($owner !== '' && ($previous['owner_fingerprint'] ?? '') === $owner) {
                $projection = ($previous['status'] ?? '') === 'confirmed'
                    ? ($previous['projection'] ?? [])
                    : ($previous['last_confirmed_projection'] ?? []);
                if ($projection !== []) {
                    $state['last_confirmed_projection'] = $projection;
                }
            }
        }
        self::write_state($state);
    }

    private static function write_state(array $state): void
    {
        if (function_exists('update_option')) {
            update_option(self::OPTION, $state, false);
        }
    }

    private static function error(string $code): array
    {
        return ['ok' => false, 'error_code' => $code];
    }
}
