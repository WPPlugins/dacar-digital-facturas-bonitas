<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Stable owner of all state derived from the Cerebro.
 *
 * Every field comes from the same already validated credential document. This
 * deliberately avoids mixing a stored license with the current WordPress URL.
 */
final class FB_Owner_Context
{
    public static function fingerprint(): string
    {
        if (!class_exists(FB_Connection_Credentials_Store::class)) {
            return '';
        }
        $credentials = FB_Connection_Credentials_Store::credentials();
        if ($credentials === []) {
            return '';
        }
        $owner = [
            'domain' => strtolower(trim((string) ($credentials['domain'] ?? ''))),
            'environment' => strtolower(trim((string) ($credentials['environment'] ?? ''))),
            'license_id' => trim((string) ($credentials['license_id'] ?? '')),
            'site_id' => trim((string) ($credentials['site_id'] ?? '')),
        ];
        foreach ($owner as $value) {
            if ($value === '') {
                return '';
            }
        }
        ksort($owner, SORT_STRING);
        $json = function_exists('wp_json_encode')
            ? wp_json_encode($owner, JSON_UNESCAPED_SLASHES)
            : json_encode($owner, JSON_UNESCAPED_SLASHES);
        return is_string($json) && $json !== ''
            ? 'sha256:' . hash('sha256', $json)
            : '';
    }

    public static function matches($fingerprint): bool
    {
        $current = self::fingerprint();
        $stored = self::sanitize($fingerprint);
        return $current !== '' && $stored !== '' && hash_equals($current, $stored);
    }

    public static function sanitize($fingerprint): string
    {
        $fingerprint = is_scalar($fingerprint) ? strtolower(trim((string) $fingerprint)) : '';
        return preg_match('/^sha256:[a-f0-9]{64}$/', $fingerprint) === 1
            ? $fingerprint
            : '';
    }
}
