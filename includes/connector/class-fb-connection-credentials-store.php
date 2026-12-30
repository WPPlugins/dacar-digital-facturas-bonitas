<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/dacar-connector/ConnectorException.php';
require_once __DIR__ . '/dacar-connector/DestinationPolicy.php';

final class FB_Connection_Credentials_Store
{
    public const OPTION_CREDENTIALS = 'dacar_fb_cerebro_credentials_v2';
    public const OPTION_LOCAL_IDENTITY = 'dacar_fb_cerebro_local_identity_v1';
    public const OPTION_DEACTIVATION = 'dacar_fb_cerebro_deactivation_pending_v1';

    // Compatibilidad de laboratorio. La activacion productiva escribe un unico
    // documento atomico en OPTION_CREDENTIALS.
    public const OPTION_BASE_URL = 'dacar_fb_cerebro_base_url';
    public const OPTION_INSTALLATION_ID = 'dacar_fb_cerebro_installation_id';
    public const OPTION_LICENSE_ID = 'dacar_fb_cerebro_license_id';
    public const OPTION_SITE_ID = 'dacar_fb_cerebro_site_id';
    public const OPTION_SHARED_SECRET = 'dacar_fb_cerebro_shared_secret';

    public static function ensure_local_identity(): array
    {
        $identity = function_exists('get_option')
            ? get_option(self::OPTION_LOCAL_IDENTITY, [])
            : [];
        $identity = is_array($identity) ? $identity : [];
        $installation_id = self::normalize_string((string) ($identity['installation_id'] ?? ''));
        $site_id = self::normalize_string((string) ($identity['site_id'] ?? ''));
        if (!preg_match('/^fbinst_[A-Za-z0-9_-]{8,96}$/', $installation_id)) {
            $installation_id = self::new_id('fbinst_', 18);
        }
        if (!preg_match('/^fbsite_[A-Za-z0-9_-]{8,96}$/', $site_id)) {
            $site_id = self::new_id('fbsite_', 18);
        }
        $normalized = [
            'installation_id' => $installation_id,
            'site_id' => $site_id,
        ];
        if ($normalized !== $identity && function_exists('update_option')) {
            update_option(self::OPTION_LOCAL_IDENTITY, $normalized, false);
        }
        return $normalized;
    }

    public static function save_activation(array $payload): bool
    {
        $required = [
            'base_url', 'installation_id', 'license_id', 'site_id',
            'kid', 'shared_secret', 'domain', 'environment',
        ];
        foreach ($required as $key) {
            if (!isset($payload[$key]) || !is_scalar($payload[$key]) || trim((string) $payload[$key]) === '') {
                return false;
            }
        }
        $credentials = [
            'version' => 2,
            'state' => 'active',
            'base_url' => self::normalize_url((string) $payload['base_url']),
            'installation_id' => self::normalize_string((string) $payload['installation_id']),
            'license_id' => self::normalize_string((string) $payload['license_id']),
            'site_id' => self::normalize_string((string) $payload['site_id']),
            'kid' => self::normalize_string((string) $payload['kid']),
            'shared_secret' => (string) $payload['shared_secret'],
            'domain' => strtolower(self::normalize_string((string) $payload['domain'])),
            'environment' => strtolower(self::normalize_string((string) $payload['environment'])),
            'activated_at' => gmdate('c'),
        ];
        if (!self::valid_credentials($credentials)) {
            return false;
        }
        $identity = self::ensure_local_identity();
        if ($identity['installation_id'] !== $credentials['installation_id'] ||
            $identity['site_id'] !== $credentials['site_id']) {
            return false;
        }
        return function_exists('update_option')
            ? (bool) update_option(self::OPTION_CREDENTIALS, $credentials, false) || self::credentials() === $credentials
            : false;
    }

    public static function clear_activation(): void
    {
        if (function_exists('delete_option')) {
            delete_option(self::OPTION_CREDENTIALS);
        }
    }

    public static function restore_activation(array $credentials): bool
    {
        if (!self::valid_credentials($credentials)) {
            return false;
        }
        $identity = self::ensure_local_identity();
        if ($identity['installation_id'] !== $credentials['installation_id'] ||
            $identity['site_id'] !== $credentials['site_id']) {
            return false;
        }
        return (bool) update_option(self::OPTION_CREDENTIALS, $credentials, false)
            || self::credentials() === $credentials;
    }

    public static function save_pending_deactivation(string $receipt, string $expires_at): bool
    {
        $receipt = trim($receipt);
        $expires = strtotime($expires_at);
        if (strpos($receipt, 'fbdeact_') !== 0 || strlen($receipt) < 48 || $expires === false) {
            return false;
        }
        $value = [
            'receipt' => $receipt,
            'expires_at' => $expires,
        ];
        return (bool) update_option(self::OPTION_DEACTIVATION, $value, false)
            || get_option(self::OPTION_DEACTIVATION, []) === $value;
    }

    public static function pending_deactivation(): array
    {
        $value = get_option(self::OPTION_DEACTIVATION, []);
        if (!is_array($value) || empty($value['receipt']) || (int) ($value['expires_at'] ?? 0) <= time()) {
            delete_option(self::OPTION_DEACTIVATION);
            return [];
        }
        return $value;
    }

    public static function clear_pending_deactivation(): void
    {
        delete_option(self::OPTION_DEACTIVATION);
    }

    public static function credentials(): array
    {
        $value = function_exists('get_option')
            ? get_option(self::OPTION_CREDENTIALS, [])
            : [];
        return is_array($value) && self::valid_credentials($value) ? $value : [];
    }

    public static function activation_base_url(): string
    {
        $active = self::credentials();
        if (!empty($active['base_url'])) {
            return (string) $active['base_url'];
        }
        $origin_override = \Dacar\Connector\DestinationPolicy::activationOriginOverride();
        if ($origin_override !== '') {
            return $origin_override;
        }
        if (defined('FB_CEREBRO_BASE_URL')) {
            return self::normalize_url((string) FB_CEREBRO_BASE_URL);
        }
        $configured_url = (string) (function_exists('get_option') ? get_option(self::OPTION_BASE_URL, '') : '');
        if (trim($configured_url) === '') {
            return \Dacar\Connector\DestinationPolicy::productionBaseUrl();
        }
        return \Dacar\Connector\DestinationPolicy::normalizeProductionBaseUrl($configured_url);
    }

    public static function base_url(): string
    {
        $credentials = self::credentials();
        return $credentials['base_url'] ?? self::activation_base_url();
    }

    public static function installation_id(): string
    {
        $credentials = self::credentials();
        if (!empty($credentials['installation_id'])) {
            return (string) $credentials['installation_id'];
        }
        return self::ensure_local_identity()['installation_id'];
    }

    public static function license_id(): string
    {
        $credentials = self::credentials();
        return $credentials['license_id'] ?? '';
    }

    public static function site_id(): string
    {
        $credentials = self::credentials();
        if (!empty($credentials['site_id'])) {
            return (string) $credentials['site_id'];
        }
        return self::ensure_local_identity()['site_id'];
    }

    public static function kid(): string
    {
        $credentials = self::credentials();
        return $credentials['kid'] ?? '';
    }

    public static function shared_secret(): string
    {
        $credentials = self::credentials();
        return $credentials['shared_secret'] ?? '';
    }

    public static function domain(): string
    {
        $credentials = self::credentials();
        return $credentials['domain'] ?? self::current_domain();
    }

    public static function environment(): string
    {
        $credentials = self::credentials();
        return $credentials['environment'] ?? self::current_environment();
    }

    public static function has_credentials(): bool
    {
        $credentials = self::credentials();
        // Keep the stored owner intact for historical data and explicit recovery.
        // A copied connection must not act for the original site automatically.
        return $credentials !== []
            && strtolower((string) $credentials['domain']) === self::current_domain()
            && (string) $credentials['environment'] === self::current_environment();
    }

    public static function has_document_identity(): bool
    {
        return self::has_credentials();
    }

    public static function current_domain(): string
    {
        $url = function_exists('home_url') ? (string) home_url('/') : '';
        $host = wp_parse_url($url, PHP_URL_HOST);
        return is_string($host) ? strtolower(trim($host)) : '';
    }

    public static function current_environment(): string
    {
        $environment = function_exists('wp_get_environment_type')
            ? strtolower((string) wp_get_environment_type())
            : 'production';
        return in_array($environment, ['production', 'staging', 'local'], true)
            ? $environment
            : 'lab';
    }

    private static function valid_credentials(array $value): bool
    {
        return (int) ($value['version'] ?? 0) === 2
            && ($value['state'] ?? '') === 'active'
            && self::normalize_url((string) ($value['base_url'] ?? '')) !== ''
            && preg_match('/^fbinst_[A-Za-z0-9_-]{8,96}$/', (string) ($value['installation_id'] ?? '')) === 1
            && preg_match('/^fbsite_[A-Za-z0-9_-]{8,96}$/', (string) ($value['site_id'] ?? '')) === 1
            && self::normalize_string((string) ($value['license_id'] ?? '')) !== ''
            && self::normalize_string((string) ($value['kid'] ?? '')) !== ''
            && strlen((string) ($value['shared_secret'] ?? '')) >= 32
            && self::normalize_string((string) ($value['domain'] ?? '')) !== ''
            && in_array((string) ($value['environment'] ?? ''), ['production', 'staging', 'local', 'lab'], true);
    }

    private static function normalize_url(string $value): string
    {
        return \Dacar\Connector\DestinationPolicy::normalizeBaseUrl($value);
    }

    private static function new_id(string $prefix, int $bytes): string
    {
        try {
            return $prefix . rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
        } catch (\Throwable $e) {
            return $prefix . hash('sha256', uniqid('', true) . microtime(true));
        }
    }

    private static function normalize_string(string $value): string
    {
        return trim($value);
    }
}
