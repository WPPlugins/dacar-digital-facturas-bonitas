<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Corporate_Background
{
    private const CONTRACT = 'corporate_background_v1';

    public static function build(array $settings, array $capabilities): array
    {
        $warnings = [];
        $allowed = !empty($capabilities['corporate_background']);
        $requested = !empty($settings['corporate_bg_enabled']);

        if ($requested && !$allowed) {
            $warnings[] = 'corporate_background_not_allowed_for_plan';
        }

        $image = FB_Bonitas_Assets::safe_image(self::array_value($settings, 'corporate_bg_image'));
        $opacity = self::opacity($settings['corporate_bg_opacity'] ?? 10);
        $mode = self::mode($settings['corporate_bg_mode'] ?? 'safe');
        $text_color = self::text_color($settings['corporate_bg_text_color'] ?? 'white');
        $enabled = $allowed && $requested;
        if ($enabled && empty($image['has_url'])) {
            $warnings[] = 'corporate_background_image_empty';
            $enabled = false;
        }

        return [
            'contract' => self::CONTRACT,
            'enabled' => $enabled,
            'type' => 'image',
            'mode' => 'a4_full_page',
            'readability_mode' => $mode,
            'text_color' => $text_color,
            'image' => $image,
            'opacity' => $opacity,
            'layout' => [
                'scope' => 'page',
                'position' => 'center',
                'size' => 'cover',
                'repeat' => 'no-repeat',
            ],
            'policy' => [
                'proplus_only' => true,
                'template_reads_raw_settings' => false,
                'template_decides_corporate_background' => false,
                'composer_prepares_visual_layer' => true,
                'cloud_chromium_target' => true,
                'free_dompdf_uses_this' => false,
                'safe_mode_available' => true,
                'impact_mode_available' => true,
                'impact_text_color_user_selectable' => true,
            ],
            'capabilities' => [
                'corporate_background' => $allowed,
                'corporate_background_opacity_control' => !empty($capabilities['corporate_background_opacity_control']),
                'corporate_background_full_page' => !empty($capabilities['corporate_background_full_page']),
            ],
            'warnings' => $warnings,
        ];
    }

    private static function opacity($value): float
    {
        if (!is_numeric($value)) {
            return 0.10;
        }

        $opacity = (float) $value;
        if ($opacity > 1) {
            $opacity = $opacity / 100;
        }

        return max(0.0, min(1.0, $opacity));
    }

    private static function mode($value): string
    {
        $value = is_string($value) ? self::key($value) : 'safe';
        return in_array($value, ['safe', 'impact'], true) ? $value : 'safe';
    }

    private static function text_color($value): string
    {
        $value = is_string($value) ? self::key($value) : 'white';
        return in_array($value, ['white', 'black'], true) ? $value : 'white';
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key') ? sanitize_key($value) : preg_replace('/[^a-z0-9_\\-]/', '', strtolower($value));
    }
}
