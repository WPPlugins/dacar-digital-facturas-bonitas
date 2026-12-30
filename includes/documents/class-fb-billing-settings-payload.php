<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Billing_Settings_Payload
{
    public const SCHEMA = 'fb-billing-settings-v1';
    public const SCHEMA_VERSION = 1;

    public static function build(array $settings = []): array
    {
        if (!class_exists(FB_Settings::class)) {
            return ['ok' => false, 'error_code' => 'fb_billing_settings_unavailable'];
        }

        $effective = FB_Settings::sanitize($settings === [] ? FB_Settings::get() : $settings);
        if (FB_Settings::has_numbering_validation_errors()) {
            return ['ok' => false, 'error_code' => 'fb_billing_settings_series_invalid'];
        }
        $seller = isset($effective['seller']) && is_array($effective['seller']) ? $effective['seller'] : [];
        $fiscal = isset($effective['fiscal']) && is_array($effective['fiscal']) ? $effective['fiscal'] : [];
        $document = isset($effective['document']) && is_array($effective['document']) ? $effective['document'] : [];
        $numbering = isset($effective['numbering']) && is_array($effective['numbering']) ? $effective['numbering'] : [];
        $is_free = class_exists(FB_Plan::class) && FB_Plan::resolve_tier() === 'free';
        // Bonitas' visual tier is independent of the billing authority.
        if (class_exists(FB_Entitlement_Provider::class)) {
            $entitlement = FB_Entitlement_Provider::effective_entitlement();
            $billing_level = (string) ($entitlement['effective']['billing_level'] ?? '');
            if (in_array($billing_level, ['free', 'none', 'basic', 'pro', 'pro_plus'], true)) {
                $is_free = in_array($billing_level, ['free', 'none'], true);
            }
        }
        if ($is_free) {
            // Match the existing server normalization before comparing hashes.
            // This modifies only the outgoing copy, never stored numbering.
            $numbering['simplificada']['prefix'] = 'FSFR/';
            $numbering['courtesy']['prefix'] = 'DCFR/';
        }

        // Settings already verifies the saved prefix locally. Cerebro
        // verifies ownership and the historical configuration on save.
        $simplified = self::line($numbering, 'simplificada', 'FS', 'FSFR');
        $normal = self::line($numbering, 'normal', 'FN');
        $rectified = self::line($numbering, 'rectificativa', 'FR');
        $courtesy = self::line($numbering, 'courtesy', 'DC', 'DCFR');
        foreach ([$simplified, $normal, $rectified, $courtesy] as $line) {
            if (empty($line['ok'])) {
                return ['ok' => false, 'error_code' => 'fb_billing_settings_series_invalid'];
            }
        }

        $payload = [
            'schema' => self::SCHEMA,
            'schema_version' => self::SCHEMA_VERSION,
            'seller' => [
                'name' => (string) ($seller['name'] ?? ''),
                'vat' => (string) ($seller['vat'] ?? ''),
                'address' => (string) ($seller['address'] ?? ''),
                'city' => (string) ($seller['city'] ?? ''),
                'postcode' => (string) ($seller['postcode'] ?? ''),
                'state' => (string) ($seller['state'] ?? ''),
                'country' => (string) ($seller['country'] ?? 'ES'),
                'email' => (string) ($seller['email'] ?? ''),
                'phone' => (string) ($seller['phone'] ?? ''),
            ],
            'fiscal' => [
                'country' => (string) ($fiscal['country'] ?? 'ES'),
                'simplified_limit_mode' => (string) ($fiscal['simplified_limit_mode'] ?? 'general'),
            ],
            'document' => [
                'courtesy_enabled' => !empty($document['courtesy_enabled'])
                    || (class_exists(FB_Store_Territory::class) && FB_Store_Territory::resolve()['country'] !== 'ES'),
            ],
            'numbering' => [
                'simplified' => self::public_line($simplified),
                'normal' => [
                    'series' => $normal['series'],
                    'padding' => $normal['padding'],
                    'enable_on_request' => !empty($numbering['normal']['enable_on_request']),
                    'recapitulativa_enabled' => !empty($numbering['normal']['recapitulativa_enabled']),
                ],
                'rectified' => [
                    'series' => $rectified['series'],
                    'padding' => $rectified['padding'],
                    'manual_enabled' => !empty($numbering['rectificativa']['manual_enabled']),
                    'rectification_type' => (string) ($numbering['rectificativa']['rectification_type'] ?? 'R4'),
                    'rectification_mode' => (string) ($numbering['rectificativa']['rectification_mode'] ?? 'S'),
                ],
                'courtesy' => self::public_line($courtesy),
            ],
        ];

        // Match the existing Go JSON encoding used for the persisted config hash.
        $json = function_exists('wp_json_encode')
            ? wp_json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($json)) {
            $json = str_replace(['&', '<', '>'], ['\u0026', '\u003c', '\u003e'], $json);
        }

        return [
            'ok' => true,
            'payload' => $payload,
            'local_config_hash' => 'sha256:' . hash('sha256', (string) $json),
        ];
    }

    private static function line(array $numbering, string $key, string $fallback, string $continued = ''): array
    {
        $line = isset($numbering[$key]) && is_array($numbering[$key]) ? $numbering[$key] : [];
        $value = $line['prefix'] ?? $fallback . '/';
        $normalized = FB_Numbering_Series::canonicalize($value);
        if ($continued !== '' && empty($normalized['ok'])) {
            $candidate = FB_Numbering_Series::canonicalize($value, false);
            if ($candidate['series'] === $continued) {
                $normalized = $candidate;
            }
        }

        return [
            'ok' => !empty($normalized['ok']),
            'series' => (string) ($normalized['series'] ?? ''),
            'padding' => (int) ($line['padding'] ?? 6),
        ];
    }

    private static function public_line(array $line): array
    {
        return ['series' => $line['series'], 'padding' => $line['padding']];
    }
}
