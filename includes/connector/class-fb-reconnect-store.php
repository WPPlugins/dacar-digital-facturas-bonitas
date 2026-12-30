<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Durable recovery journal for fbman2. The bearer token is never persisted. */
final class FB_Reconnect_Store
{
    public const OPTION = 'dacar_fb_manual_reconnect_pending_v1';
    private const PHASES = ['prepared', 'confirming', 'promoting', 'synchronizing'];

    public static function get(): array
    {
        $value = function_exists('get_option') ? get_option(self::OPTION, []) : [];
        $value = is_array($value) ? self::normalize($value) : [];
        return self::valid($value) ? $value : [];
    }

    public static function has(): bool
    {
        return self::get() !== [];
    }

    public static function save_prepared(array $value): bool
    {
        $value['version'] = 1;
        $value['operation'] = 'manual_reconnect';
        $value['phase'] = 'prepared';
        $value['updated_at'] = time();
        return self::persist(self::normalize($value));
    }

    public static function transition(string $expected, string $next): bool
    {
        $allowed = [
            'prepared' => ['confirming'],
            'confirming' => ['promoting'],
            'promoting' => ['synchronizing'],
            'synchronizing' => [],
        ];
        $value = self::get();
        if ($value === [] || ($value['phase'] ?? '') !== $expected || !in_array($next, $allowed[$expected] ?? [], true)) {
            return false;
        }
        $value['phase'] = $next;
        $value['updated_at'] = time();
        return self::persist($value);
    }

    public static function provisional_credentials(array $value = []): array
    {
        $value = $value !== [] ? self::normalize($value) : self::get();
        if (!self::valid($value)) {
            return [];
        }
        return [
            'license_id' => $value['manual_license_id'],
            'site_id' => $value['site_id'],
            'domain' => $value['domain'],
            'environment' => $value['environment'],
            'shared_secret' => $value['shared_secret'],
        ];
    }

    public static function clear(): void
    {
        if (function_exists('delete_option')) {
            delete_option(self::OPTION);
        }
    }

    private static function persist(array $value): bool
    {
        if (!self::valid($value) || !function_exists('update_option')) {
            return false;
        }
        update_option(self::OPTION, $value, false);
        return self::get() === $value;
    }

    private static function normalize(array $value): array
    {
        return [
            'version' => (int) ($value['version'] ?? 1),
            'operation' => trim((string) ($value['operation'] ?? '')),
            'phase' => strtolower(trim((string) ($value['phase'] ?? ''))),
            'base_url' => rtrim(trim((string) ($value['base_url'] ?? '')), '/'),
            'reconnect_token_id' => trim((string) ($value['reconnect_token_id'] ?? '')),
            'manual_license_id' => trim((string) ($value['manual_license_id'] ?? '')),
            'prepare_request_id' => trim((string) ($value['prepare_request_id'] ?? '')),
            'confirm_request_id' => trim((string) ($value['confirm_request_id'] ?? '')),
            'installation_id' => trim((string) ($value['installation_id'] ?? '')),
            'site_id' => trim((string) ($value['site_id'] ?? '')),
            'domain' => strtolower(trim((string) ($value['domain'] ?? ''))),
            'home_url' => trim((string) ($value['home_url'] ?? '')),
            'environment' => strtolower(trim((string) ($value['environment'] ?? ''))),
            'kid' => trim((string) ($value['kid'] ?? '')),
            'shared_secret' => (string) ($value['shared_secret'] ?? ''),
            'expires_at' => (int) ($value['expires_at'] ?? 0),
            'updated_at' => (int) ($value['updated_at'] ?? 0),
        ];
    }

    private static function valid(array $value): bool
    {
        $base = wp_parse_url((string) ($value['base_url'] ?? ''));
        $home = wp_parse_url((string) ($value['home_url'] ?? ''));
        $base_valid = is_array($base)
            && in_array(strtolower((string) ($base['scheme'] ?? '')), ['http', 'https'], true)
            && (string) ($base['host'] ?? '') !== ''
            && !isset($base['user']) && !isset($base['pass'])
            && !isset($base['query']) && !isset($base['fragment'])
            && in_array((string) ($base['path'] ?? ''), ['', '/'], true);
        $home_valid = is_array($home)
            && in_array(strtolower((string) ($home['scheme'] ?? '')), ['http', 'https'], true)
            && strtolower((string) ($home['host'] ?? '')) === (string) ($value['domain'] ?? '')
            && !isset($home['user']) && !isset($home['pass'])
            && !isset($home['query']) && !isset($home['fragment']);
        return (int) ($value['version'] ?? 0) === 1
            && ($value['operation'] ?? '') === 'manual_reconnect'
            && in_array((string) ($value['phase'] ?? ''), self::PHASES, true)
            && $base_valid
            && preg_match('/^fbmanreconnect_[a-f0-9]{32}$/', (string) ($value['reconnect_token_id'] ?? '')) === 1
            && preg_match('/^fbmanlicense_[a-f0-9]{32}$/', (string) ($value['manual_license_id'] ?? '')) === 1
            && preg_match('/^[A-Za-z0-9._:-]{8,128}$/', (string) ($value['prepare_request_id'] ?? '')) === 1
            && preg_match('/^[A-Za-z0-9._:-]{8,128}$/', (string) ($value['confirm_request_id'] ?? '')) === 1
            && preg_match('/^fbinst_[A-Za-z0-9_-]{8,96}$/', (string) ($value['installation_id'] ?? '')) === 1
            && preg_match('/^fbsite_[A-Za-z0-9_-]{8,96}$/', (string) ($value['site_id'] ?? '')) === 1
            && preg_match('/^[a-z0-9.-]+$/', (string) ($value['domain'] ?? '')) === 1
            && $home_valid
            && in_array((string) ($value['environment'] ?? ''), ['production', 'staging', 'local', 'lab'], true)
            && preg_match('/^[A-Za-z0-9._-]{3,96}$/', (string) ($value['kid'] ?? '')) === 1
            && strlen((string) ($value['shared_secret'] ?? '')) >= 32
            && strlen((string) ($value['shared_secret'] ?? '')) <= 512
            && (int) ($value['expires_at'] ?? 0) > 0
            && (int) ($value['updated_at'] ?? 0) > 0;
    }
}
