<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolves the WooCommerce store territory used by the Free document policy.
 *
 * The country is the only authority in Free. State is diagnostic only. This resolves document presentation,
 * not fiscal compliance for a jurisdiction.
 */
final class FB_Store_Territory
{
    public static function resolve(): array
    {
        $source = self::read_base_location();
        $location = isset($source['location']) && is_array($source['location'])
            ? $source['location']
            : [];
        $country = self::normalize_country($location['country'] ?? '');
        $state = self::normalize_state($location['state'] ?? '');
        $reason = sanitize_key((string) ($source['reason'] ?? 'base_location_unavailable'));

        if ($country === '') {
            if (in_array($reason, ['', 'woocommerce_base_location', 'woocommerce_countries_fallback'], true)) {
                $reason = 'base_country_unknown';
            }
            return self::build('', $state, 'unknown', $reason);
        }

        return self::build(
            $country,
            $state,
            $country === 'ES' ? 'spain' : 'outside_spain',
            $reason
        );
    }

    private static function read_base_location(): array
    {
        if (function_exists('wc_get_base_location')) {
            try {
                $location = wc_get_base_location();
            } catch (\Throwable $throwable) {
                return ['location' => [], 'reason' => 'base_location_exception'];
            }

            return is_array($location)
                ? ['location' => $location, 'reason' => 'woocommerce_base_location']
                : ['location' => [], 'reason' => 'base_location_invalid'];
        }

        if (function_exists('WC')) {
            try {
                $woocommerce = WC();
                $countries = is_object($woocommerce) && isset($woocommerce->countries)
                    ? $woocommerce->countries
                    : null;
                if (
                    is_object($countries)
                    && method_exists($countries, 'get_base_country')
                    && method_exists($countries, 'get_base_state')
                ) {
                    return [
                        'location' => [
                            'country' => $countries->get_base_country(),
                            'state' => $countries->get_base_state(),
                        ],
                        'reason' => 'woocommerce_countries_fallback',
                    ];
                }
            } catch (\Throwable $throwable) {
                return ['location' => [], 'reason' => 'base_location_exception'];
            }
        }

        return ['location' => [], 'reason' => 'base_location_unavailable'];
    }

    private static function build(string $country, string $state, string $scope, string $reason): array
    {
        return [
            'country' => $country,
            'state' => $state,
            'scope' => in_array($scope, ['spain', 'outside_spain', 'unknown'], true)
                ? $scope
                : 'unknown',
            'reason' => sanitize_key($reason),
        ];
    }

    private static function normalize_country($country): string
    {
        if (!is_scalar($country)) {
            return '';
        }
        $country = strtoupper(trim((string) $country));
        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : '';
    }

    private static function normalize_state($state): string
    {
        if (!is_scalar($state)) {
            return '';
        }
        $state = strtoupper(trim((string) $state));
        $state = preg_replace('/[^A-Z0-9-]/', '', $state);
        return is_string($state) ? substr($state, 0, 32) : '';
    }
}
