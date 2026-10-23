<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Single request-local gateway to the effective providers.
 */
final class FB_Provider_Coordinator {
    private static $effective = [
        'document' => null,
        'visual' => null,
    ];
    private static $document_selector = null;
    private static $visual_selector = null;
    private static $visual_selection = null;
    private static $support_admin_provider = null;
    private static $premium_bundle_identity = null;

    public static function bundle_registration_api_version() {
        return FB_Provider_Contract::VERSION;
    }

    public static function document_selection_api_version() {
        return FB_Provider_Contract::VERSION;
    }

    public static function document_binding_api_version() {
        return class_exists(__NAMESPACE__ . '\\FB_Document_Operation_Binding')
            ? FB_Document_Operation_Binding::API_VERSION
            : '';
    }

    public static function document_output_api_version() {
        return class_exists(__NAMESPACE__ . '\\FB_Document_Output_Facade')
            ? FB_Document_Output_Facade::API_VERSION
            : '';
    }

    public static function register_document_selector($selector) {
        if (
            self::$document_selector !== null
            || !($selector instanceof FB_Document_Provider_Selector_Interface)
        ) {
            return false;
        }

        self::$document_selector = $selector;
        return true;
    }

    public static function register_visual_selector($selector) {
        if (!($selector instanceof FB_Visual_Provider_Selector_Interface)) {
            return false;
        }
        if (null === self::$visual_selector) {
            self::$visual_selector = $selector;
            return true;
        }
        if (get_class(self::$visual_selector) === get_class($selector)) {
            return true;
        }
        self::block_visual_selection('visual_selector_conflict');
        return false;
    }

    /**
     * Registers B+, C+ and their support contribution as one request-local unit.
     */
    public static function register_premium_bundle(array $bundle) {
        $required = [
            'document_provider', 'document_selector', 'visual_provider',
            'visual_selector', 'support_admin_provider',
        ];
        $keys = array_keys($bundle);
        sort($keys, SORT_STRING);
        $expected = $required;
        sort($expected, SORT_STRING);
        if ($keys !== $expected) {
            return false;
        }

        $document_provider = $bundle['document_provider'];
        $document_selector = $bundle['document_selector'];
        $visual_provider = $bundle['visual_provider'];
        $visual_selector = $bundle['visual_selector'];
        $support = $bundle['support_admin_provider'];

        if (
            !($document_selector instanceof FB_Document_Provider_Selector_Interface)
            || !($visual_selector instanceof FB_Visual_Provider_Selector_Interface)
            || !($support instanceof FB_Support_Admin_Provider_Interface)
            || !self::valid_support_admin($support)
        ) {
            return false;
        }

        $identity = self::bundle_identity($bundle);
        if (null !== self::$premium_bundle_identity) {
            return self::$premium_bundle_identity === $identity;
        }

        if (
            null !== self::$document_selector
            || null !== self::$visual_selector
            || null !== self::$support_admin_provider
            || null !== self::$effective['document']
            || null !== self::$effective['visual']
            || null !== self::$visual_selection
            || 'empty' !== FB_Provider_Registry::bundle_state($document_provider, $visual_provider)
        ) {
            return false;
        }

        if (!FB_Provider_Registry::register_bundle($document_provider, $visual_provider)) {
            return false;
        }

        self::$document_selector = $document_selector;
        self::$visual_selector = $visual_selector;
        self::$support_admin_provider = $support;
        self::$premium_bundle_identity = $identity;

        return true;
    }

    public static function support_admin_provider() {
        return self::$support_admin_provider;
    }

    public static function block_visual_selection($reason_code) {
        if (null !== self::$visual_selection) {
            return false;
        }
        self::$visual_selection = [
            'provider_id' => '',
            'hard_block' => true,
            'reason_code' => self::key($reason_code),
        ];
        return true;
    }

    public static function register_free_defaults() {
        $document = FB_Provider_Registry::resolve(
            FB_Provider_Contract::DOMAIN_DOCUMENT,
            FB_Provider_Contract::PROVIDER_FREE_DOCUMENT
        );
        $visual = FB_Provider_Registry::resolve(
            FB_Provider_Contract::DOMAIN_VISUAL,
            FB_Provider_Contract::PROVIDER_FREE_VISUAL
        );

        if (
            !self::is_expected_document_default($document)
            || !self::is_expected_visual_default($visual)
        ) {
            return false;
        }

        if (null === $document) {
            $document = new FB_Free_Document_Provider();
        }
        if (null === $visual) {
            $visual = new FB_Free_Visual_Provider();
        }

        if (
            null === FB_Provider_Registry::resolve(
                FB_Provider_Contract::DOMAIN_DOCUMENT,
                FB_Provider_Contract::PROVIDER_FREE_DOCUMENT
            )
            && !FB_Provider_Registry::register(FB_Provider_Contract::DOMAIN_DOCUMENT, $document)
        ) {
            return false;
        }

        if (
            null === FB_Provider_Registry::resolve(
                FB_Provider_Contract::DOMAIN_VISUAL,
                FB_Provider_Contract::PROVIDER_FREE_VISUAL
            )
            && !FB_Provider_Registry::register(FB_Provider_Contract::DOMAIN_VISUAL, $visual)
        ) {
            return false;
        }

        return true;
    }

    public static function document_provider(array $context = [], $operation = '') {
        $provider_id = self::document_provider_id($context, $operation);
        if ('' === $provider_id) {
            return null;
        }

        return FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_DOCUMENT, $provider_id);
    }

    public static function visual_provider(array $context = []) {
        $selection = self::visual_selection($context);
        if (!empty($selection['hard_block']) || empty($selection['provider_id'])) {
            return null;
        }

        return self::provider_for_domain(
            FB_Provider_Contract::DOMAIN_VISUAL,
            (string) $selection['provider_id']
        );
    }

    public static function visual_selection(array $context = []) {
        if (null !== self::$visual_selection) {
            return self::$visual_selection;
        }

        $selection = [
            'provider_id' => FB_Provider_Contract::PROVIDER_FREE_VISUAL,
            'hard_block' => false,
            'reason_code' => 'free_visual_default',
        ];
        if (self::$visual_selector instanceof FB_Visual_Provider_Selector_Interface) {
            try {
                $candidate = self::$visual_selector->select($context);
            } catch (\Throwable $throwable) {
                $candidate = null;
            }
            if (!is_array($candidate)) {
                $selection = [
                    'provider_id' => '',
                    'hard_block' => true,
                    'reason_code' => 'visual_selector_invalid',
                ];
            } else {
                $selection = [
                    'provider_id' => isset($candidate['provider_id']) ? self::key($candidate['provider_id']) : '',
                    'hard_block' => !empty($candidate['hard_block']),
                    'reason_code' => isset($candidate['reason_code']) ? self::key($candidate['reason_code']) : 'visual_selection_invalid',
                ];
            }
        }

        if (
            empty($selection['hard_block'])
            && (
                !FB_Provider_Contract::is_valid_provider_id($selection['provider_id'])
                || null === FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_VISUAL, $selection['provider_id'])
            )
        ) {
            $selection = [
                'provider_id' => '',
                'hard_block' => true,
                'reason_code' => 'visual_provider_unavailable',
            ];
        }

        self::$visual_selection = $selection;
        return self::$visual_selection;
    }

    public static function execute_document($operation, array $context = []) {
        return self::execute(FB_Provider_Contract::DOMAIN_DOCUMENT, $operation, $context);
    }

    public static function execute_visual($operation, array $context = []) {
        return self::execute(FB_Provider_Contract::DOMAIN_VISUAL, $operation, $context);
    }

    private static function provider_for_domain($domain, $provider_id) {
        if (null !== self::$effective[$domain]) {
            return self::$effective[$domain];
        }

        $provider = FB_Provider_Registry::resolve($domain, $provider_id);
        if (null === $provider) {
            return null;
        }

        self::$effective[$domain] = $provider;

        return self::$effective[$domain];
    }

    private static function execute($domain, $operation, array $context) {
        if (!FB_Provider_Contract::is_valid_operation($domain, $operation)) {
            return false;
        }

        $provider = FB_Provider_Contract::DOMAIN_DOCUMENT === $domain
            ? self::document_provider($context, $operation)
            : self::visual_provider($context);
        if (null === $provider) {
            return false;
        }

        try {
            if (!$provider->is_available($context) || !$provider->supports($operation)) {
                return false;
            }

            return $provider->execute($operation, $context);
        } catch (\Throwable $throwable) {
            return false;
        }
    }

    private static function document_provider_id(array $context, $operation) {
        $free = FB_Provider_Contract::PROVIDER_FREE_DOCUMENT;
        $order_id = isset($context['order_id'])
            ? (function_exists('absint') ? absint($context['order_id']) : abs((int) $context['order_id']))
            : 0;
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Document_Operation_Binding')) {
            return $free;
        }

        $existing = FB_Document_Operation_Binding::read($order_id);
        if ('invalid' === $existing['status']) {
            return '';
        }
        if ('valid' === $existing['status']) {
            $provider_id = (string) $existing['binding']['provider_id'];
            return null !== FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_DOCUMENT, $provider_id)
                ? $provider_id
                : '';
        }

        if (FB_Document_Operation_Binding::has_free_evidence($order_id)) {
            return FB_Document_Operation_Binding::bind($order_id, $free) ? $free : '';
        }

        $is_birth = in_array($operation, [
            FB_Provider_Contract::DOCUMENT_OPERATION_GENERATE,
            FB_Provider_Contract::DOCUMENT_OPERATION_REGENERATE,
        ], true);
        if (!$is_birth) {
            return $free;
        }

        $provider_id = $free;
        $intent = self::document_intent($order_id, $context);
        if ('' === $intent) {
            return '';
        }
        $context['document_intent'] = $intent;
        if (self::$document_selector instanceof FB_Document_Provider_Selector_Interface) {
            try {
                $selection = self::$document_selector->select($context);
            } catch (\Throwable $throwable) {
                return '';
            }
            if (!is_array($selection) || !empty($selection['hard_block'])) {
                return '';
            }
            $provider_id = isset($selection['provider_id']) ? (string) $selection['provider_id'] : '';
        }

        if (
            !FB_Provider_Contract::is_valid_provider_id($provider_id)
            || null === FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_DOCUMENT, $provider_id)
        ) {
            return '';
        }

        return FB_Document_Operation_Binding::bind($order_id, $provider_id, $intent)
            ? $provider_id
            : '';
    }

    private static function document_intent($order_id, array $context) {
        if (class_exists(__NAMESPACE__ . '\\FB_Document_Policy')) {
            try {
                $decision = FB_Document_Policy::resolve_for_woocommerce($order_id);
            } catch (\Throwable $throwable) {
                return '';
            }
            $map = [
                'generic_invoice' => 'simplified', // Same local Free capability and numbering series.
                'simplified_invoice' => 'simplified',
                'standard_invoice' => 'normal',
                'courtesy_document' => 'courtesy',
            ];
            $type = isset($decision['document_type'])
                ? self::key($decision['document_type'])
                : '';
            return isset($map[$type]) ? $map[$type] : '';
        }

        $intent = isset($context['document_intent'])
            ? self::key($context['document_intent'])
            : '';
        return in_array($intent, ['normal', 'simplified', 'courtesy'], true)
            ? $intent
            : '';
    }

    private static function key($value) {
        return function_exists('sanitize_key')
            ? sanitize_key((string) $value)
            : strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) $value));
    }

    private static function is_expected_document_default($provider) {
        return null === $provider
            || (
                get_class($provider) === FB_Free_Document_Provider::class
                && FB_Provider_Contract::is_compatible_version($provider->contract_version())
            );
    }

    private static function is_expected_visual_default($provider) {
        return null === $provider
            || (
                get_class($provider) === FB_Free_Visual_Provider::class
                && FB_Provider_Contract::is_compatible_version($provider->contract_version())
            );
    }

    private static function valid_support_admin($provider) {
        try {
            $definition = $provider->tab_definition();
            return FB_Provider_Contract::is_valid_provider_id($provider->provider_id())
                && FB_Provider_Contract::is_compatible_version($provider->contract_version())
                && is_array($definition)
                && isset($definition['slug'], $definition['title'], $definition['capability'])
                && is_string($definition['slug'])
                && 1 === preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $definition['slug'])
                && is_string($definition['title'])
                && '' !== trim($definition['title'])
                && 'manage_options' === $definition['capability'];
        } catch (\Throwable $throwable) {
            return false;
        }
    }

    private static function bundle_identity(array $bundle) {
        try {
            return implode('|', [
                get_class($bundle['document_provider']),
                (string) $bundle['document_provider']->provider_id(),
                get_class($bundle['document_selector']),
                get_class($bundle['visual_provider']),
                (string) $bundle['visual_provider']->provider_id(),
                get_class($bundle['visual_selector']),
                get_class($bundle['support_admin_provider']),
                (string) $bundle['support_admin_provider']->provider_id(),
            ]);
        } catch (\Throwable $throwable) {
            return '';
        }
    }
}
