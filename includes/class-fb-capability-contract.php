<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Local compatibility contract for plugin UX.
 *
 * This is not the commercial/licensing authority. It only keeps the local
 * Bonitas UI coherent while Cerebro remains the source of truth for apply,
 * preview and sealed configurations.
 */
class FB_Capability_Contract {

    private const FALLBACK_TIER = 'free';
    private const DEFAULT_TEMPLATE = 'minimal-free-v3';
    private const PREMIUM_DEFAULT_TEMPLATE = 'basic-normal-01';

    private const LEVELS_BY_TIER = [
        'open_visual_v1' => ['billing_level' => 'free', 'bonitas_level' => 'open_visual_v1'],
        'free' => [
            'billing_level' => 'free',
            'bonitas_level' => 'free',
        ],
        'basic' => [
            'billing_level' => 'free',
            'bonitas_level' => 'basic',
        ],
        'pro' => [
            'billing_level' => 'free',
            'bonitas_level' => 'pro',
        ],
        'proplus' => [
            'billing_level' => 'free',
            'bonitas_level' => 'pro_plus',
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
        'document_normal_recapitulativa' => 'document.normal_recapitulativa',
        'document_rectificativa_manual' => 'document.rectificativa',
        'pdf_regenerate_single' => 'pdf.regenerate_single',
        'pdf_manual_resend_email' => 'pdf.manual_resend_email',
        'pdf_simple_listing' => 'pdf.simple_listing',
        'pdf_invoice_filters' => 'pdf.invoice_filters',
        'pdf_global_listing' => 'pdf.global_listing',
        'pdf_bulk_regenerate' => 'pdf.bulk_regenerate',
        'pdf_retry_failed' => 'pdf.retry_failed',
        'pdf_zip_selected' => 'pdf.zip_selected',
        'pdf_zip_filtered' => 'pdf.zip_filtered',
        'pdf_manifest_csv' => 'pdf.manifest_csv',
        'pdf_logs_visible' => 'pdf.logs_visible',
        'pdf_logs_export' => 'pdf.logs_export',
        'pdf_version_download' => 'pdf.version_download',
        'pdf_version_restore' => 'pdf.version_restore',
        'pdf_cloud_premium' => 'render.cloud_enabled',
    ];

    private const FREE_CAPABILITIES = [
        'core.wp_settings' => true,
        'core.woocommerce_flow' => true,
        'document.simplified_invoice' => true,
        'document.courtesy' => true,
        'document.fiscal_numbering' => true,
        'document.courtesy_numbering' => true,
        'document.normal_invoice' => false,
        'document.rectificativa' => false,
        'document.normal_recapitulativa' => false,
        'pdf.auto_generate' => true,
        'pdf.local_render' => true,
        'pdf.admin_lookup' => true,
        'pdf.admin_download' => true,
        'pdf.preview' => true,
        'pdf.print' => true,
        'pdf.email_completed_order' => true,
        'pdf.my_account' => true,
        'pdf.regenerate_single' => false,
        'pdf.manual_resend_email' => false,
        'pdf.simple_listing' => true,
        'pdf.invoice_filters' => false,
        'pdf.global_listing' => false,
        'pdf.bulk_regenerate' => false,
        'pdf.retry_failed' => false,
        'pdf.zip_selected' => false,
        'pdf.zip_filtered' => false,
        'pdf.manifest_csv' => false,
        'pdf.logs_visible' => false,
        'pdf.logs_export' => false,
        'pdf.version_download' => false,
        'pdf.version_restore' => false,
        'bonitas.template_policy.free_only' => true,
        'bonitas.logo_text' => true,
        'bonitas.logo_align' => true,
        'bonitas.logo_image' => false,
        'bonitas.typography_fixed' => true,
        'bonitas.colors_palette_free' => true,
        'bonitas.colors_mode' => 'palette_free',
        'bonitas.watermark_text' => true,
        'bonitas.watermark_standard_mode' => true,
        'bonitas.footer_editable' => false,
        'render.local_dompdf' => true,
        'render.cloud_eligible' => false,
        'render.cloud_enabled' => false,
        'colors_mode' => 'palette_free',
        'fonts_mode' => 'fixed',
        'pdf_auto_generate' => true,
        'pdf_local_render' => true,
        'pdf_admin_lookup' => true,
        'pdf_admin_download' => true,
        'pdf_preview' => true,
        'pdf_print' => true,
        'pdf_email_completed_order' => true,
        'pdf_my_account' => true,
        'document_normal_recapitulativa' => false,
        'document_rectificativa_manual' => false,
        'pdf_simple_listing' => true,
        'pdf_retry_failed' => false,
        'pdf_logs_visible' => false,
        'pdf_cloud_premium' => false,
    ];

    private const FREE_TEMPLATE_SLUGS = [
        self::DEFAULT_TEMPLATE,
    ];

    private const PREMIUM_TEMPLATE_SLUGS = [
        'basic-normal-01',
        'basic-normal-02',
        'basic-normal-03',
        'basic-normal-04',
    ];

    public static function normalize_legacy_tier($tier): string
    {
        $tier = self::sanitize_key($tier);
        if ($tier === 'pro_plus') {
            $tier = 'proplus';
        }

        return array_key_exists($tier, self::LEVELS_BY_TIER)
            ? $tier
            : self::FALLBACK_TIER;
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
        $tier = self::normalize_legacy_tier($tier);
        $levels = self::resolve_levels($tier);
        $bonitas = $levels['bonitas_level'];
        $capabilities = self::FREE_CAPABILITIES;
        $bonitas_capabilities = self::bonitas_capabilities_for_level($bonitas);

        foreach ($bonitas_capabilities as $key => $value) {
            $capabilities['bonitas.' . $key] = $value;
            $capabilities[$key] = $value;
        }

        $capabilities['colors_mode'] = (string) $bonitas_capabilities['colors_mode'];
        $capabilities['fonts_mode'] = (string) $bonitas_capabilities['typography_mode'];
        $capabilities['pdf_cloud_premium'] = false;
        $capabilities['render.cloud_eligible'] = $bonitas !== 'free';
        $capabilities['render.cloud_enabled'] = false;

        if (!class_exists(FB_Entitlement_Provider::class)) {
            return self::finalize_capabilities($capabilities);
        }

        $premium = FB_Entitlement_Provider::capabilities();
        if (!is_array($premium) || empty($premium)) {
            return self::finalize_capabilities($capabilities);
        }

        return self::finalize_capabilities(array_merge($capabilities, self::normalize_legacy_capabilities($premium)));
    }

    public static function get_allowed_template_slugs($tier = null): array
    {
        $levels = self::resolve_levels($tier);
        return $levels['bonitas_level'] === 'free'
            ? self::FREE_TEMPLATE_SLUGS
            : self::PREMIUM_TEMPLATE_SLUGS;
    }

    public static function normalize_template_slug($slug, $tier = null): string
    {
        $slug = self::sanitize_key($slug);
        $allowed = self::get_allowed_template_slugs($tier);
        return in_array($slug, $allowed, true) ? $slug : self::get_default_template_slug($tier);
    }

    public static function get_default_template_slug($tier = null): string
    {
        $levels = self::resolve_levels($tier);
        return $levels['bonitas_level'] === 'free'
            ? self::DEFAULT_TEMPLATE
            : self::PREMIUM_DEFAULT_TEMPLATE;
    }

    public static function allowed_tiers(): array
    {
        return array_keys(self::LEVELS_BY_TIER);
    }

    private static function bonitas_capabilities_for_level(string $level): array
    {
        if ($level === 'pro_plus' || $level === 'open_visual_v1') {
            return [
                'template_policy' => 'premium_catalog',
                'allowed_templates' => self::PREMIUM_TEMPLATE_SLUGS,
                'cloud_render' => false,
                'logo_text' => true,
                'logo_align' => true,
                'logo_image' => true,
                'logo_size_preset' => true,
                'logo_fit_cover' => true,
                'logo_text_weight' => true,
                'logo_on_corporate_background' => true,
                'typography_mode' => 'curated_proplus',
                'typography_user_selectable' => true,
                'typography_cloud_catalog' => true,
                'typography_fixed_pack' => false,
                'typography_zones' => false,
                'typography_regions' => false,
                'colors_mode' => 'picker_proplus',
                'colors_palette' => 'custom',
                'colors_intensity' => false,
                'colors_background_picker' => true,
                'colors_secondary_background' => true,
                'colors_text_picker' => false,
                'colors_region_palette' => false,
                'watermark_text' => true,
                'watermark_image' => true,
                'watermark_standard_mode' => true,
                'watermark_premium_mode' => true,
                'watermark_opacity_control' => true,
                'footer_editable' => true,
                'footer_max_chars' => 240,
                'corporate_background' => true,
                'corporate_background_opacity_control' => true,
                'corporate_background_full_page' => true,
            ];
        }

        if ($level === 'pro') {
            return array_merge(self::bonitas_capabilities_for_level('basic'), [
                'logo_fit_cover' => true,
                'logo_text_weight' => true,
                'typography_mode' => 'curated_pro',
                'typography_fixed_pack' => false,
                'colors_mode' => 'picker_pro',
                'colors_palette' => 'custom',
                'colors_intensity' => false,
                'colors_background_picker' => true,
                'colors_secondary_background' => true,
                'watermark_premium_mode' => true,
                'footer_max_chars' => 240,
            ]);
        }

        if ($level === 'basic') {
            return array_merge(self::bonitas_capabilities_for_level('free'), [
                'template_policy' => 'premium_catalog',
                'allowed_templates' => self::PREMIUM_TEMPLATE_SLUGS,
                'logo_image' => true,
                'logo_size_preset' => true,
                'typography_mode' => 'curated_basic',
                'typography_user_selectable' => true,
                'typography_fixed_pack' => true,
                'colors_mode' => 'palette_basic',
                'colors_palette' => 'basic',
                'colors_intensity' => true,
                'watermark_image' => true,
                'watermark_opacity_control' => true,
                'footer_editable' => true,
                'footer_max_chars' => 160,
            ]);
        }

        return [
            'template_policy' => 'free_only',
            'allowed_templates' => self::FREE_TEMPLATE_SLUGS,
            'cloud_render' => false,
            'logo_text' => true,
            'logo_align' => true,
            'logo_image' => false,
            'logo_size_preset' => false,
            'logo_fit_cover' => false,
            'logo_text_weight' => false,
            'logo_on_corporate_background' => false,
            'typography_mode' => 'fixed',
            'typography_user_selectable' => false,
            'typography_cloud_catalog' => false,
            'typography_fixed_pack' => false,
            'typography_zones' => false,
            'typography_regions' => false,
            'colors_mode' => 'palette_free',
            'colors_palette' => 'free',
            'colors_intensity' => false,
            'colors_background_picker' => false,
            'colors_secondary_background' => false,
            'colors_text_picker' => false,
            'colors_region_palette' => false,
            'watermark_text' => true,
            'watermark_image' => false,
            'watermark_standard_mode' => true,
            'watermark_premium_mode' => false,
            'watermark_opacity_control' => false,
            'footer_editable' => false,
            'footer_max_chars' => 0,
            'corporate_background' => false,
            'corporate_background_opacity_control' => false,
            'corporate_background_full_page' => false,
        ];
    }

    private static function normalize_legacy_capabilities(array $capabilities): array
    {
        foreach (self::LEGACY_TO_CANONICAL as $legacy => $canonical) {
            if (array_key_exists($legacy, $capabilities) && !array_key_exists($canonical, $capabilities)) {
                $capabilities[$canonical] = $capabilities[$legacy];
            }
        }

        return $capabilities;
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
