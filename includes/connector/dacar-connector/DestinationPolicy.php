<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class DestinationPolicy
{
    private const PRODUCTION_BASE_URL = 'https://api-bis.dacardigital.com';
    private const ALLOWED_PATHS = [
        '/api/v1/products/facturas-bonitas/plugin',
        '/api/v1/products/facturas-bonitas/licenses/activate',
        '/api/v1/products/facturas-bonitas/licenses/entitlement',
        '/api/v1/products/facturas-bonitas/licenses/deactivation/prepare',
        '/api/v1/products/facturas-bonitas/licenses/deactivation/confirm',
        '/api/v1/products/facturas-bonitas/licenses/reconnect/prepare',
        '/api/v1/products/facturas-bonitas/licenses/reconnect/confirm',
    ];

    public static function productionBaseUrl(): string
    {
        return self::PRODUCTION_BASE_URL;
    }

    public static function normalizeBaseUrl(string $value): string
    {
        return self::normalizeProductionBaseUrl($value);
    }

    public static function normalizeProductionBaseUrl(string $value): string
    {
        $candidate = self::normalizeUrlSyntax($value);
        return $candidate === self::PRODUCTION_BASE_URL ? $candidate : '';
    }

    public static function activationOriginOverride(): string
    {
        return '';
    }

    public static function onboardingPortalUrl(): string
    {
        return 'https://dacardigital.com/bonitas-gratis/';
    }

    public static function postOnboardingExchange(string $portal, array $args)
    {
        if ($portal !== self::onboardingPortalUrl()) {
            throw new ConnectorException('transport_destination_not_allowed');
        }
        return wp_safe_remote_post($portal . 'wp-json/dacar-bonitas/v1/exchange', $args);
    }

    public static function requestFunction(string $baseUrl): string
    {
        self::requiresSafeTransport($baseUrl);
        return 'wp_safe_remote_request';
    }

    public static function buildUrl(string $baseUrl, string $path, array $query): string
    {
        $baseUrl = self::normalizeBaseUrl($baseUrl);
        if ($baseUrl === '') {
            throw new ConnectorException('transport_destination_not_allowed');
        }
        $renderOutputPath = preg_match(
            '#^/api/v1/products/facturas-bonitas/render/jobs/fbjob_[a-f0-9]{32}(?:/download)?$#D',
            $path
        ) === 1;
        if (!in_array($path, self::ALLOWED_PATHS, true) && !$renderOutputPath) {
            throw new ConnectorException('transport_path_not_allowed');
        }
        if ($renderOutputPath && $query !== []) {
            throw new ConnectorException('transport_query_not_allowed');
        }

        $url = $baseUrl . $path;
        $normalizedQuery = CanonicalRequest::normalizeQuery($query);
        return $normalizedQuery === '' ? $url : $url . '?' . $normalizedQuery;
    }

    public static function requiresSafeTransport(string $baseUrl): bool
    {
        $normalized = self::normalizeBaseUrl($baseUrl);
        if ($normalized === '') {
            throw new ConnectorException('transport_destination_not_allowed');
        }
        return true;
    }

    private static function normalizeUrlSyntax(string $value): string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1 ||
            preg_match('/%(?:2e|2f|5c)/i', $value) === 1) {
            return '';
        }

        $parts = wp_parse_url($value);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) ||
            isset($parts['query']) || isset($parts['fragment'])) {
            return '';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        if ($scheme !== 'https' || $host === '' ||
            substr($host, -1) === '.' ||
            preg_match('/^[a-z0-9.-]+$/', $host) !== 1 ||
            !in_array($path, ['', '/'], true) ||
            ($port !== null && ($port < 1 || $port > 65535))) {
            return '';
        }

        $canonical = $scheme . '://' . $host;
        if ($port !== null) {
            $canonical .= ':' . $port;
        }
        return $canonical;
    }

}
