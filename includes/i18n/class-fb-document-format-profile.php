<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Propietario único del formato visible documental.
 */
final class FB_Document_Format_Profile
{
    public const SCHEMA_VERSION = 1;

    public static function validate_manifest_entry(string $locale, array $entry): array
    {
        $descriptor = self::descriptor($locale);
        if (empty($descriptor)) {
            return ['ok' => false, 'error_code' => 'unsupported_format_profile'];
        }

        $expected_hash = FB_Document_Catalog::canonical_hash($descriptor);
        $manifest_hash = isset($entry['format_profile_sha256']) && is_string($entry['format_profile_sha256'])
            ? strtolower($entry['format_profile_sha256'])
            : '';
        $html_lang = (string) ($entry['html_lang'] ?? '');
        $direction = (string) ($entry['text_direction'] ?? '');

        if (
            empty($entry['profile_complete'])
            || !preg_match('/^[a-f0-9]{64}$/', $manifest_hash)
            || !hash_equals($expected_hash, $manifest_hash)
            || !hash_equals((string) $descriptor['html_lang'], $html_lang)
            || !hash_equals((string) $descriptor['text_direction'], $direction)
            || trim((string) ($entry['profile_revision'] ?? '')) === ''
        ) {
            return ['ok' => false, 'error_code' => 'invalid_format_profile_manifest'];
        }

        return [
            'ok' => true,
            'error_code' => '',
            'descriptor' => $descriptor,
            'format_profile_sha256' => $expected_hash,
        ];
    }

    public static function resolve(string $locale, array $manifest_entry): array
    {
        $validation = self::validate_manifest_entry($locale, $manifest_entry);
        if (empty($validation['ok'])) {
            return $validation + ['profile' => []];
        }

        $descriptor = $validation['descriptor'];
        $decimals = function_exists('wc_get_price_decimals')
            ? (int) wc_get_price_decimals()
            : (int) get_option('woocommerce_price_num_decimals', 2);
        if ($decimals < 0 || $decimals > 8) {
            return ['ok' => false, 'error_code' => 'invalid_woocommerce_decimals', 'profile' => []];
        }

        $profile = [
            'schema_version' => self::SCHEMA_VERSION,
            'date_pattern' => (string) $descriptor['date_pattern'],
            'decimal_separator' => (string) $descriptor['decimal_separator'],
            'thousands_separator' => (string) $descriptor['thousands_separator'],
            'currency_pattern' => (string) $descriptor['currency_pattern'],
            'currency_spacing' => (string) $descriptor['currency_spacing'],
            'percent_pattern' => (string) $descriptor['percent_pattern'],
            'decimals' => $decimals,
        ];

        return [
            'ok' => true,
            'error_code' => '',
            'profile' => $profile,
            'profile_sha256' => FB_Document_Catalog::canonical_hash($profile),
            'format_profile_sha256' => (string) $validation['format_profile_sha256'],
            'html_lang' => (string) $descriptor['html_lang'],
            'text_direction' => (string) $descriptor['text_direction'],
            'profile_revision' => (string) $manifest_entry['profile_revision'],
        ];
    }

    public static function descriptor(string $locale): array
    {
        $locale = FB_Document_Locale_Context::normalize_locale($locale);
        $profiles = [
            'es_ES' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{amount}{space}{symbol}',
                'currency_spacing' => ' ',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-ES',
                'text_direction' => 'ltr',
            ],
            'en_US' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'm/d/Y',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'en-US',
                'text_direction' => 'ltr',
            ],
            'en_GB' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'en-GB',
                'text_direction' => 'ltr',
            ],
            'fr_FR' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => "\u{202F}",
                'currency_pattern' => '{amount}{space}{symbol}',
                'currency_spacing' => "\u{00A0}",
                'percent_pattern' => "{value}\u{00A0}%",
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'fr-FR',
                'text_direction' => 'ltr',
            ],
            'de_DE' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd.m.Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{amount}{space}{symbol}',
                'currency_spacing' => "\u{00A0}",
                'percent_pattern' => "{value}\u{00A0}%",
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'de-DE',
                'text_direction' => 'ltr',
            ],
            'it_IT' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{amount}{space}{symbol}',
                'currency_spacing' => "\u{00A0}",
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'it-IT',
                'text_direction' => 'ltr',
            ],
            'pt_PT' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => "\u{00A0}",
                'currency_pattern' => '{amount}{space}{symbol}',
                'currency_spacing' => "\u{00A0}",
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'pt-PT',
                'text_direction' => 'ltr',
            ],
            'pt_BR' => [
                'schema_version' => self::SCHEMA_VERSION,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => "\u{00A0}",
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'pt-BR',
                'text_direction' => 'ltr',
            ],
            'es_AR' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => ' ',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-AR',
                'text_direction' => 'ltr',
            ],
            'es_MX' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-MX',
                'text_direction' => 'ltr',
            ],
            'es_UY' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => ' ',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-UY',
                'text_direction' => 'ltr',
            ],
            'es_PE' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => ' ',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-PE',
                'text_direction' => 'ltr',
            ],
            'es_CO' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => ' ',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-CO',
                'text_direction' => 'ltr',
            ],
            'es_CL' => [
                'schema_version' => 1,
                'date_pattern' => 'd-m-Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-CL',
                'text_direction' => 'ltr',
            ],
            'es_PR' => [
                'schema_version' => 1,
                'date_pattern' => 'm/d/Y',
                'decimal_separator' => '.',
                'thousands_separator' => ',',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-PR',
                'text_direction' => 'ltr',
            ],
            'es_EC' => [
                'schema_version' => 1,
                'date_pattern' => 'd/m/Y',
                'decimal_separator' => ',',
                'thousands_separator' => '.',
                'currency_pattern' => '{symbol}{space}{amount}',
                'currency_spacing' => '',
                'percent_pattern' => '{value}%',
                'decimals_source' => 'woocommerce_setting',
                'html_lang' => 'es-EC',
                'text_direction' => 'ltr',
            ],
        ];

        return $profiles[$locale] ?? [];
    }
}
