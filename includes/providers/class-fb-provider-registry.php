<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Request-local registry. It does not select or instantiate providers.
 */
final class FB_Provider_Registry {
    private static $providers = [
        'document' => [],
        'visual' => [],
    ];

    public static function register($domain, $provider) {
        if (!FB_Provider_Contract::is_valid_domain($domain)) {
            return false;
        }

        if (!self::implements_domain_contract($domain, $provider)) {
            return false;
        }

        try {
            $provider_id = $provider->provider_id();
            $version = $provider->contract_version();
        } catch (\Throwable $throwable) {
            return false;
        }

        if (
            !FB_Provider_Contract::is_valid_provider_id($provider_id)
            || !FB_Provider_Contract::is_compatible_version($version)
            || isset(self::$providers[$domain][$provider_id])
        ) {
            return false;
        }

        self::$providers[$domain][$provider_id] = $provider;

        return true;
    }

    public static function resolve($domain, $provider_id) {
        if (
            !FB_Provider_Contract::is_valid_domain($domain)
            || !FB_Provider_Contract::is_valid_provider_id($provider_id)
        ) {
            return null;
        }

        return isset(self::$providers[$domain][$provider_id])
            ? self::$providers[$domain][$provider_id]
            : null;
    }

    public static function all($domain) {
        if (!FB_Provider_Contract::is_valid_domain($domain)) {
            return [];
        }

        $providers = self::$providers[$domain];
        ksort($providers, SORT_STRING);

        return $providers;
    }

    /**
     * Returns empty, complete_exact, partial or conflict without mutating state.
     */
    public static function bundle_state($document_provider, $visual_provider) {
        if (
            !self::valid_provider(FB_Provider_Contract::DOMAIN_DOCUMENT, $document_provider)
            || !self::valid_provider(FB_Provider_Contract::DOMAIN_VISUAL, $visual_provider)
        ) {
            return 'conflict';
        }

        $document_id = $document_provider->provider_id();
        $visual_id = $visual_provider->provider_id();
        $document = self::resolve(FB_Provider_Contract::DOMAIN_DOCUMENT, $document_id);
        $visual = self::resolve(FB_Provider_Contract::DOMAIN_VISUAL, $visual_id);

        if (null === $document && null === $visual) {
            return 'empty';
        }
        if (null === $document || null === $visual) {
            return 'partial';
        }

        return get_class($document) === get_class($document_provider)
            && get_class($visual) === get_class($visual_provider)
                ? 'complete_exact'
                : 'conflict';
    }

    /**
     * Atomically commits both provider slots after all validation succeeds.
     */
    public static function register_bundle($document_provider, $visual_provider) {
        $state = self::bundle_state($document_provider, $visual_provider);
        if ('complete_exact' === $state) {
            return true;
        }
        if ('empty' !== $state) {
            return false;
        }

        $document_id = $document_provider->provider_id();
        $visual_id = $visual_provider->provider_id();
        self::$providers[FB_Provider_Contract::DOMAIN_DOCUMENT][$document_id] = $document_provider;
        self::$providers[FB_Provider_Contract::DOMAIN_VISUAL][$visual_id] = $visual_provider;

        return true;
    }

    private static function implements_domain_contract($domain, $provider) {
        if (FB_Provider_Contract::DOMAIN_DOCUMENT === $domain) {
            return $provider instanceof FB_Document_Provider_Interface;
        }

        if (FB_Provider_Contract::DOMAIN_VISUAL === $domain) {
            return $provider instanceof FB_Visual_Provider_Interface;
        }

        return false;
    }

    private static function valid_provider($domain, $provider) {
        if (!self::implements_domain_contract($domain, $provider)) {
            return false;
        }
        try {
            return FB_Provider_Contract::is_valid_provider_id($provider->provider_id())
                && FB_Provider_Contract::is_compatible_version($provider->contract_version());
        } catch (\Throwable $throwable) {
            return false;
        }
    }
}
