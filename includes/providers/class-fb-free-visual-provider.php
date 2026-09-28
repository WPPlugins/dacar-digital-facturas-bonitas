<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adapter for the existing Free visual implementation.
 */
final class FB_Free_Visual_Provider implements FB_Visual_Provider_Interface {
    public function provider_id() {
        return FB_Provider_Contract::PROVIDER_FREE_VISUAL;
    }

    public function contract_version() {
        return FB_Provider_Contract::VERSION;
    }

    public function is_available(array $context = []) {
        return class_exists(__NAMESPACE__ . '\\FB_Bonitas');
    }

    public function supports($operation) {
        return in_array($operation, [
            FB_Provider_Contract::VISUAL_OPERATION_SETTINGS_SCHEMA,
            FB_Provider_Contract::VISUAL_OPERATION_SANITIZE_SETTINGS,
            FB_Provider_Contract::VISUAL_OPERATION_RENDER_ADMIN,
            FB_Provider_Contract::VISUAL_OPERATION_RENDER_PREVIEW,
            FB_Provider_Contract::VISUAL_OPERATION_BUILD_CONTEXT,
        ], true);
    }

    public function execute($operation, array $context = []) {
        if (!$this->supports($operation)) {
            return false;
        }

        if (FB_Provider_Contract::VISUAL_OPERATION_SETTINGS_SCHEMA === $operation) {
            return class_exists(__NAMESPACE__ . '\\FB_Settings')
                ? FB_Settings::get_defaults()
                : false;
        }

        if (FB_Provider_Contract::VISUAL_OPERATION_SANITIZE_SETTINGS === $operation) {
            $incoming = isset($context['input']) && is_array($context['input']) ? $context['input'] : [];
            $stored = isset($context['stored']) && is_array($context['stored']) ? $context['stored'] : [];
            $sanitized = class_exists(__NAMESPACE__ . '\\FB_Settings')
                ? FB_Settings::sanitize($incoming)
                : [];

            if (isset($stored['_fb_visual_providers']) && is_array($stored['_fb_visual_providers'])) {
                $known = [];
                foreach ($stored['_fb_visual_providers'] as $provider_id => $provider_settings) {
                    $provider_id = is_string($provider_id) ? $provider_id : '';
                    if (
                        is_array($provider_settings)
                        && null !== FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_VISUAL, $provider_id)
                    ) {
                        $known[$provider_id] = $provider_settings;
                    }
                }
                if ([] !== $known) {
                    $sanitized['_fb_visual_providers'] = $known;
                }
            }
            return $sanitized;
        }

        if (FB_Provider_Contract::VISUAL_OPERATION_RENDER_ADMIN === $operation) {
            return [
                'provider_id' => $this->provider_id(),
                'variant' => 'free',
                'assets' => [],
            ];
        }

        $settings = isset($context['settings']) && is_array($context['settings'])
            ? $context['settings']
            : [];

        if (FB_Provider_Contract::VISUAL_OPERATION_RENDER_PREVIEW === $operation) {
            return FB_Bonitas::render_preview($settings);
        }

        return FB_Bonitas::context($settings);
    }
}
