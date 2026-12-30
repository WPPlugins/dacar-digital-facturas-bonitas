<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Asset_Regenerator
{
    public static function regenerate_existing_settings(): array
    {
        $settings = get_option('dacar_fb_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }

        $effective_settings = self::effective_settings($settings);
        self::merge_effective_controlled_settings($settings, $effective_settings);

        $tier = class_exists(FB_Plan::class) ? FB_Plan::resolve_tier() : 'free';
        $results = [];

        $results['logo_image'] = self::maybe_regenerate_logo($settings, $tier);
        $results['watermark_image'] = self::maybe_regenerate_watermark($settings, $tier);
        $results['corporate_background'] = self::maybe_regenerate_corporate_background($settings, $tier);

        update_option('dacar_fb_settings', $settings);

        return [
            'ok' => true,
            'results' => self::public_results($results),
        ];
    }

    private static function effective_settings(array $raw_settings): array
    {
        if (class_exists(FB_Settings::class) && method_exists(FB_Settings::class, 'get')) {
            $effective = FB_Settings::get();
            return is_array($effective) ? $effective : $raw_settings;
        }

        return $raw_settings;
    }

    private static function merge_effective_controlled_settings(array &$settings, array $effective_settings): void
    {
        foreach ([
            'active_template',
            'numbering',
            'document',
            'fiscal',
            'branding',
            'watermark',
            'corporate_bg_enabled',
            'corporate_bg_image',
            'corporate_bg_opacity',
            'corporate_bg_mode',
            'corporate_bg_text_color',
            'footer',
            'footer_text',
        ] as $key) {
            if (array_key_exists($key, $effective_settings)) {
                $settings[$key] = $effective_settings[$key];
            }
        }
    }

    private static function maybe_regenerate_logo(array &$settings, string $tier): array
    {
        if (!self::plan_can('bonitas.assets.regenerate.logo_image', $tier)) {
            return self::skipped('not_allowed_for_plan');
        }

        $branding = isset($settings['branding']) && is_array($settings['branding']) ? $settings['branding'] : [];
        if (($branding['logo_mode'] ?? 'text') !== 'image') {
            return self::skipped('not_in_use');
        }

        $asset = isset($branding['logo']) && is_array($branding['logo']) ? $branding['logo'] : [];
        $prepared = FB_Bonitas_Asset_Preparer::prepare(FB_Bonitas_Asset_Policy::TYPE_LOGO_IMAGE, $asset);
        $settings['branding']['logo'] = $prepared;

        return self::result_from_asset($prepared);
    }

    private static function maybe_regenerate_watermark(array &$settings, string $tier): array
    {
        if (!self::plan_can('bonitas.assets.regenerate.watermark_image', $tier)) {
            return self::skipped('not_allowed_for_plan');
        }

        $watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : [];
        if (($watermark['type'] ?? 'none') !== 'image') {
            return self::skipped('not_in_use');
        }

        $asset = isset($watermark['image']) && is_array($watermark['image']) ? $watermark['image'] : [];
        $prepared = FB_Bonitas_Asset_Preparer::prepare(FB_Bonitas_Asset_Policy::TYPE_WATERMARK_IMAGE, $asset);
        $settings['watermark']['image'] = $prepared;

        return self::result_from_asset($prepared);
    }

    private static function maybe_regenerate_corporate_background(array &$settings, string $tier): array
    {
        if (!self::plan_can('bonitas.assets.regenerate.corporate_background', $tier)) {
            return self::skipped('not_allowed_for_plan');
        }

        if (empty($settings['corporate_bg_enabled'])) {
            return self::skipped('not_in_use');
        }

        $asset = isset($settings['corporate_bg_image']) && is_array($settings['corporate_bg_image']) ? $settings['corporate_bg_image'] : [];
        $prepared = FB_Bonitas_Asset_Preparer::prepare(FB_Bonitas_Asset_Policy::TYPE_CORPORATE_BACKGROUND, $asset);
        $settings['corporate_bg_image'] = $prepared;

        return self::result_from_asset($prepared);
    }

    private static function plan_can(string $canonical, string $tier): bool
    {
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::can($canonical, $tier);
        }

        if (class_exists(FB_Plan::class)) {
            if (FB_Plan::can($canonical, true)) {
                return true;
            }
        }

        return false;
    }

    private static function normalize_tier(string $tier): string
    {
        if (function_exists('sanitize_key')) {
            return sanitize_key($tier);
        }

        return preg_replace('/[^a-z0-9_\-]/', '', strtolower($tier));
    }

    private static function result_from_asset(array $asset): array
    {
        $status = FB_Bonitas_Assets::admin_status($asset);

        return [
            'status' => $status['status'],
            'detail_code' => $status['detail_code'],
            'message' => $status['label'],
            'prepared' => !empty($status['prepared']),
            'prepared_url' => !empty($status['prepared']) ? $status['prepared_url'] : '',
        ];
    }

    private static function skipped(string $reason): array
    {
        return [
            'status' => 'skipped',
            'detail_code' => sanitize_key($reason),
            'message' => $reason === 'not_allowed_for_plan'
                ? 'No disponible para el plan actual.'
                : 'No hay imagen activa para regenerar.',
            'prepared' => false,
            'prepared_url' => '',
        ];
    }

    private static function public_results(array $results): array
    {
        $public = [];

        foreach ($results as $asset_type => $result) {
            $public[$asset_type] = [
                'status' => isset($result['status']) ? sanitize_key((string) $result['status']) : '',
                'detail_code' => isset($result['detail_code']) ? sanitize_key((string) $result['detail_code']) : '',
                'message' => isset($result['message']) ? sanitize_text_field((string) $result['message']) : '',
                'prepared' => !empty($result['prepared']),
                'prepared_url' => !empty($result['prepared_url']) ? esc_url_raw((string) $result['prepared_url']) : '',
            ];
        }

        return $public;
    }
}
