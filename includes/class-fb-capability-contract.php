<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Local compatibility contract for the Free runtime and UI.
 */
class FB_Capability_Contract {

    private const FALLBACK_TIER = 'free';
    private const DEFAULT_TEMPLATE = 'minimal-free-v3';

    private const LEVELS_BY_TIER = [
        'free' => [
            'billing_level' => 'free',
            'bonitas_level' => 'free',
        ],
    ];

    private const LEGACY_TO_CANONICAL = [
        'colors_mode' => 'bonitas.colors_mode',
        'fonts_mode' => 'bonitas.typography_mode',
        'pdf_auto_generate' => 'pdf.auto_generate',
        'pdf_local_render' => 'pdf.local_render',
        'pdf_admin_lookup' => 'pdf.admin_lookup',
        'pdf_admin_download' => 'pdf.admin_download',
        'pdf_preview' => 'pdf.preview',
        'pdf_print' => 'pdf.print',
        'pdf_email_completed_order' => 'pdf.email_completed_order',
        'pdf_my_account' => 'pdf.my_account',
        'pdf_simple_listing' => 'pdf.simple_listing',
    ];

    private const FREE_CAPABILITIES = [
        'core.wp_settings' => true,
        'core.woocommerce_flow' => true,
        'document.simplified_invoice' => true,
        'document.courtesy' => true,
        'document.fiscal_numbering' => true,
        'document.courtesy_numbering' => true,
        'pdf.auto_generate' => true,
        'pdf.local_render' => true,
        'pdf.admin_lookup' => true,
        'pdf.admin_download' => true,
        'pdf.preview' => true,
        'pdf.print' => true,
        'pdf.email_completed_order' => true,
        'pdf.my_account' => true,
        'pdf.simple_listing' => true,
        'bonitas.template_policy.free_only' => true,
        'bonitas.logo_text' => true,
        'bonitas.logo_align' => true,
        'bonitas.typography_fixed' => true,
        'bonitas.colors_mode' => 'preset',
        'bonitas.background_presets' => true,
        'bonitas.watermark_text' => true,
        'bonitas.watermark_standard_mode' => true,
        'render.local_dompdf' => true,
        'colors_mode' => 'preset',
        'fonts_mode' => 'fixed',
        'pdf_auto_generate' => true,
        'pdf_local_render' => true,
        'pdf_admin_lookup' => true,
        'pdf_admin_download' => true,
        'pdf_preview' => true,
        'pdf_print' => true,
        'pdf_email_completed_order' => true,
        'pdf_my_account' => true,
        'pdf_simple_listing' => true,
    ];

    private const FREE_TEMPLATE_SLUGS = [
        self::DEFAULT_TEMPLATE,
    ];

    public static function normalize_legacy_tier($tier): string
    {
        return self::FALLBACK_TIER;
    }

    public static function resolve_levels($tier): array
    {
        $tier = self::normalize_legacy_tier($tier);
        return self::LEVELS_BY_TIER[$tier];
    }

    public static function legacy_to_canonical($capability): string
    {
        $capability = is_string($capability) ? trim($capability) : '';
        return self::LEGACY_TO_CANONICAL[$capability] ?? $capability;
    }

    public static function can($capability, $tier = null): bool
    {
        $value = self::value($capability, $tier, false);
        return $value === true;
    }

    public static function value($capability, $tier = null, $default = null)
    {
        $canonical = self::legacy_to_canonical($capability);
        $caps = self::capabilities_for_tier($tier);

        if (array_key_exists($canonical, $caps)) {
            return $caps[$canonical];
        }

        $capability = is_string($capability) ? trim($capability) : '';
        return array_key_exists($capability, $caps) ? $caps[$capability] : $default;
    }

    public static function capabilities_for_tier($tier): array
    {
        $capabilities = self::FREE_CAPABILITIES;
        $bonitas_capabilities = self::bonitas_capabilities_for_level('free');

        foreach ($bonitas_capabilities as $key => $value) {
            $capabilities['bonitas.' . $key] = $value;
            $capabilities[$key] = $value;
        }

        $capabilities['colors_mode'] = (string) $bonitas_capabilities['colors_mode'];
        $capabilities['fonts_mode'] = (string) $bonitas_capabilities['typography_mode'];
        return self::finalize_capabilities($capabilities);
    }

    public static function get_allowed_template_slugs($tier = null): array
    {
        return self::FREE_TEMPLATE_SLUGS;
    }

    public static function normalize_template_slug($slug, $tier = null): string
    {
        $slug = self::sanitize_key($slug);
        $allowed = self::get_allowed_template_slugs($tier);
        return in_array($slug, $allowed, true) ? $slug : self::get_default_template_slug($tier);
    }

    public static function get_default_template_slug($tier = null): string
    {
        return self::DEFAULT_TEMPLATE;
    }

    public static function allowed_tiers(): array
    {
        return [self::FALLBACK_TIER];
    }

    private static function bonitas_capabilities_for_level(string $level): array
    {
        return [
            'template_policy' => 'free_only',
            'allowed_templates' => self::FREE_TEMPLATE_SLUGS,
            'logo_text' => true,
            'logo_align' => true,
            'typography_mode' => 'fixed',
            'colors_mode' => 'preset',
            'background_presets' => true,
            'watermark_text' => true,
            'watermark_standard_mode' => true,
        ];
    }

    private static function finalize_capabilities(array $capabilities): array
    {
        foreach (self::LEGACY_TO_CANONICAL as $legacy => $canonical) {
            if (array_key_exists($canonical, $capabilities)) {
                $capabilities[$legacy] = $capabilities[$canonical];
            }
        }

        return $capabilities;
    }

    private static function sanitize_key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key') ? sanitize_key($value) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $value));
    }
}
