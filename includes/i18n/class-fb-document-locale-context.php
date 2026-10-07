<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resuelve precedencia y aísla temporalmente el locale documental.
 *
 * La disponibilidad lingüística se recibe como evidencia externa. Esta clase
 * no abre catálogos ni mantiene una lista comercial de idiomas soportados.
 */
final class FB_Document_Locale_Context
{
    public const SOURCE_LOCALE = 'en_US';
    public const LEGACY_LOCALE = 'es_ES';

    public static function resolve(array $input = []): array
    {
        $snapshot = isset($input['existing_snapshot']) && is_array($input['existing_snapshot'])
            ? $input['existing_snapshot']
            : [];

        if (!empty($input['existing_snapshot_valid']) && !empty($snapshot)) {
            $effective_locale = self::normalize_locale((string) ($snapshot['effective_locale'] ?? ''));
            if ($effective_locale !== '') {
                return [
                    'ok' => true,
                    'requested_locale' => self::normalize_locale((string) ($snapshot['requested_locale'] ?? $effective_locale)),
                    'effective_locale' => $effective_locale,
                    'fallback_reason' => (string) ($snapshot['fallback_reason'] ?? 'none'),
                    'source' => 'snapshot',
                ];
            }
        }

        if (!empty($input['has_documentary_evidence'])) {
            return [
                'ok' => true,
                'requested_locale' => self::LEGACY_LOCALE,
                'effective_locale' => self::LEGACY_LOCALE,
                'fallback_reason' => 'legacy_without_snapshot',
                'source' => 'legacy',
            ];
        }

        $requested_raw = array_key_exists('requested_locale', $input)
            ? (string) $input['requested_locale']
            : self::site_locale();
        $requested_locale = self::normalize_locale($requested_raw);

        if ($requested_locale === '') {
            return self::fallback('', 'invalid_locale');
        }

        $coverage = isset($input['coverage_decision']) && is_array($input['coverage_decision'])
            ? $input['coverage_decision']
            : [];
        $coverage_locale = self::normalize_locale((string) ($coverage['locale'] ?? ''));
        $coverage_status = sanitize_key((string) ($coverage['status'] ?? 'incomplete'));
        $profile_complete = !empty($coverage['profile_complete']);

        if (
            $coverage_status === 'complete'
            && $profile_complete
            && $coverage_locale !== ''
            && hash_equals($requested_locale, $coverage_locale)
        ) {
            return [
                'ok' => true,
                'requested_locale' => $requested_locale,
                'effective_locale' => $requested_locale,
                'fallback_reason' => 'none',
                'source' => 'site',
            ];
        }

        $reason = $coverage_status === 'unsupported'
            ? 'unsupported_locale'
            : 'incomplete_document_catalog';

        return self::fallback($requested_locale, $reason);
    }

    public static function run_in_locale(string $locale, callable $callback): array
    {
        $locale = self::normalize_locale($locale);
        if ($locale === '') {
            return [
                'ok' => false,
                'error_code' => 'invalid_locale',
                'locale' => '',
                'value' => null,
            ];
        }

        $previous_locale = self::site_locale();
        if ($previous_locale !== '' && hash_equals($previous_locale, $locale)) {
            return [
                'ok' => true,
                'error_code' => '',
                'locale' => $locale,
                'value' => $callback(),
            ];
        }

        if (!function_exists('switch_to_locale') || !function_exists('restore_previous_locale')) {
            return [
                'ok' => false,
                'error_code' => 'locale_switch_unavailable',
                'locale' => $locale,
                'value' => null,
            ];
        }

        if (!switch_to_locale($locale)) {
            return [
                'ok' => false,
                'error_code' => 'locale_switch_failed',
                'locale' => $locale,
                'value' => null,
            ];
        }

        $value = null;
        $caught = null;
        $restored = false;

        try {
            $value = $callback();
        } catch (\Throwable $error) {
            $caught = $error;
        } finally {
            $restored = (bool) restore_previous_locale();
        }

        if (!$restored) {
            throw new \RuntimeException('document_locale_restore_failed', 0, $caught);
        }

        if ($caught instanceof \Throwable) {
            throw $caught;
        }

        return [
            'ok' => true,
            'error_code' => '',
            'locale' => $locale,
            'value' => $value,
        ];
    }

    public static function normalize_locale(string $locale): string
    {
        $locale = trim(str_replace('-', '_', $locale));
        if ($locale === '' || !preg_match('/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,16}){0,2}$/', $locale)) {
            return '';
        }

        $parts = explode('_', $locale);
        $parts[0] = strtolower($parts[0]);
        if (isset($parts[1]) && strlen($parts[1]) === 2) {
            $parts[1] = strtoupper($parts[1]);
        }

        return implode('_', $parts);
    }

    private static function site_locale(): string
    {
        return function_exists('get_locale')
            ? self::normalize_locale((string) get_locale())
            : '';
    }

    private static function fallback(string $requested_locale, string $reason): array
    {
        return [
            'ok' => true,
            'requested_locale' => $requested_locale,
            'effective_locale' => self::SOURCE_LOCALE,
            'fallback_reason' => $reason,
            'source' => 'fallback',
        ];
    }
}
