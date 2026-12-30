<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Capabilities
{
    private const FALLBACK_TIER = 'free';

    private const PROTECTED_CAPABILITIES = [
        'bonitas.typography_zones' => true,
        'bonitas.typography_regions' => true,
        'bonitas.colors_text_picker' => true,
        'bonitas.colors_region_palette' => true,
        'typography_zones' => true,
        'typography_regions' => true,
        'colors_text_picker' => true,
        'colors_region_palette' => true,
    ];

    private const MAP = [
        'free' => [
            'cloud_render' => false,
            'template_policy' => 'free_only',
            'allowed_templates' => ['minimal-free-v3'],
            'logo_text' => true,
            'logo_image' => false,
            'logo_align' => true,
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
        ],
        'basic' => [
            'cloud_render' => false,
            'template_policy' => 'premium_catalog',
            'allowed_templates' => [],
            'logo_text' => true,
            'logo_image' => true,
            'logo_align' => true,
            'logo_size_preset' => true,
            'logo_fit_cover' => false,
            'logo_text_weight' => false,
            'logo_on_corporate_background' => false,
            'typography_mode' => 'curated_basic',
            'typography_user_selectable' => true,
            'typography_cloud_catalog' => false,
            'typography_fixed_pack' => true,
            'typography_zones' => false,
            'typography_regions' => false,
            'colors_mode' => 'palette_basic',
            'colors_palette' => 'basic',
            'colors_intensity' => true,
            'colors_background_picker' => false,
            'colors_secondary_background' => false,
            'colors_text_picker' => false,
            'colors_region_palette' => false,
            'watermark_text' => true,
            'watermark_image' => true,
            'watermark_standard_mode' => true,
            'watermark_premium_mode' => false,
            'watermark_opacity_control' => true,
            'footer_editable' => true,
            'footer_max_chars' => 160,
            'corporate_background' => false,
            'corporate_background_opacity_control' => false,
            'corporate_background_full_page' => false,
        ],
        'pro' => [
            'cloud_render' => false,
            'template_policy' => 'premium_catalog',
            'allowed_templates' => [],
            'logo_text' => true,
            'logo_image' => true,
            'logo_align' => true,
            'logo_size_preset' => true,
            'logo_fit_cover' => true,
            'logo_text_weight' => true,
            'logo_on_corporate_background' => false,
            'typography_mode' => 'curated_pro',
            'typography_user_selectable' => true,
            'typography_cloud_catalog' => false,
            'typography_fixed_pack' => false,
            'typography_zones' => false,
            'typography_regions' => false,
            'colors_mode' => 'picker_pro',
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
            'corporate_background' => false,
            'corporate_background_opacity_control' => false,
            'corporate_background_full_page' => false,
        ],
        'proplus' => [
            'cloud_render' => false,
            'template_policy' => 'premium_catalog',
            'allowed_templates' => [],
            'logo_text' => true,
            'logo_image' => true,
            'logo_align' => true,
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
        ],
    ];

    public static function for_tier(string $tier): array
    {
        if ($tier === 'open_visual_v1' && class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::capabilities_for_tier($tier);
        }
        $tier = self::normalize_tier($tier);
        $capabilities = self::with_prefixed_keys(self::MAP[$tier]);

        if (!class_exists(FB_Entitlement_Provider::class)) {
            return $capabilities;
        }

        $premium = FB_Entitlement_Provider::capabilities();
        if (!is_array($premium) || empty($premium)) {
            return $capabilities;
        }

        foreach ($premium as $key => $value) {
            if (!is_string($key) || strpos($key, 'bonitas.') !== 0) {
                continue;
            }

            if (self::is_protected_capability($key)) {
                continue;
            }

            $short_key = substr($key, strlen('bonitas.'));
            if ($short_key === '') {
                continue;
            }

            $capabilities[$short_key] = $value;
            $capabilities[$key] = $value;
        }

        return $capabilities;
    }

    private static function with_prefixed_keys(array $capabilities): array
    {
        foreach ($capabilities as $key => $value) {
            if (strpos((string) $key, 'bonitas.') === 0) {
                continue;
            }
            $capabilities['bonitas.' . $key] = $value;
        }

        $capabilities['bonitas.template_policy.' . $capabilities['template_policy']] = true;
        $capabilities['bonitas.typography_fixed'] = $capabilities['typography_mode'] === 'fixed';
        $capabilities['bonitas.colors_palette_free'] = $capabilities['colors_palette'] === 'free';

        return $capabilities;
    }

    private static function is_protected_capability(string $key): bool
    {
        if (isset(self::PROTECTED_CAPABILITIES[$key])) {
            return true;
        }

        return strpos($key, 'bonitas.template_policy.') === 0;
    }

    public static function allows_template(string $tier, string $template): bool
    {
        $template = function_exists('sanitize_key') ? sanitize_key($template) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $template));
        return $template !== '' && in_array($template, self::allowed_templates_for_tier($tier), true);
    }

    public static function default_template_for_tier(string $tier): string
    {
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::get_default_template_slug($tier);
        }

        $tier = self::normalize_tier($tier);
        return $tier === 'free' ? 'minimal-free-v3' : 'basic-normal-01';
    }

    public static function resolve_template_for_tier(string $tier, string $template): string
    {
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::normalize_template_slug($template, $tier);
        }

        $template = function_exists('sanitize_key') ? sanitize_key($template) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $template));
        return self::allows_template($tier, $template) ? $template : self::default_template_for_tier($tier);
    }

    public static function allowed_tiers(): array
    {
        return array_keys(self::MAP);
    }

    public static function normalize_tier(string $tier): string
    {
        $tier = function_exists('sanitize_key') ? sanitize_key($tier) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $tier));
        if ($tier === 'pro_plus') {
            $tier = 'proplus';
        }

        return array_key_exists($tier, self::MAP) ? $tier : self::FALLBACK_TIER;
    }

    private static function allowed_templates_for_tier(string $tier): array
    {
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::get_allowed_template_slugs($tier);
        }

        $caps = self::MAP[self::normalize_tier($tier)];
        if ($caps['template_policy'] === 'premium_catalog') {
            return ['basic-normal-01', 'basic-normal-02', 'basic-normal-03', 'basic-normal-04'];
        }

        return $caps['allowed_templates'];
    }
}
