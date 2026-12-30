<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Settings
{
    private const WATERMARK_TEXT_MAX_CHARS = 20;

    public static function read(array $settings = []): array
    {
        if (empty($settings) && class_exists(FB_Settings::class)) {
            $settings = FB_Settings::get();
        }

        return [
            'bonitas_schema_version' => self::schema_version($settings['bonitas_schema_version'] ?? null),
            'active_template' => $settings['active_template'] ?? '',
            'branding' => self::array_value($settings, 'branding'),
            'typography' => self::typography_value($settings),
            'colors' => self::array_value($settings, 'colors'),
            'footer' => self::footer_value($settings),
            'watermark' => self::watermark_value($settings),
            'corporate_bg_enabled' => !empty($settings['corporate_bg_enabled']),
            'corporate_bg_image' => self::array_value($settings, 'corporate_bg_image'),
            'corporate_bg_opacity' => self::percent_value($settings['corporate_bg_opacity'] ?? 10, 10),
            'corporate_bg_mode' => self::allowed_scalar($settings, 'corporate_bg_mode', ['safe', 'impact'], 'safe'),
            'corporate_bg_text_color' => self::allowed_scalar($settings, 'corporate_bg_text_color', ['white', 'black'], 'white'),
        ];
    }

    private static function watermark_value(array $settings): array
    {
        $watermark = self::array_value($settings, 'watermark');
        $opacity = isset($watermark['opacity']) && is_numeric($watermark['opacity'])
            ? (float) $watermark['opacity']
            : 0.08;

        if ($opacity > 1) {
            $opacity = $opacity / 100;
        }

        return [
            'enabled' => !empty($watermark['enabled']),
            'type' => self::allowed_string($watermark, 'type', ['none', 'text', 'image'], 'none'),
            'mode' => self::watermark_mode(self::string_value($watermark, 'mode', 'standard')),
            'text' => self::normalize_watermark_text(self::string_value($watermark, 'text', '')),
            'opacity' => max(0.0, min(1.0, $opacity)),
            'image' => self::array_value($watermark, 'image'),
        ];
    }

    private static function footer_value(array $settings): array
    {
        $footer = self::array_value($settings, 'footer');
        $text = isset($footer['text']) && is_string($footer['text']) ? $footer['text'] : '';

        return [
            'text' => $text,
        ];
    }

    private static function typography_value(array $settings): array
    {
        $typography = self::array_value($settings, 'typography');
        $font = isset($typography['font_family']) && is_string($typography['font_family'])
            ? self::key($typography['font_family'])
            : 'inter';

        return [
            'font_family' => $font !== '' ? $font : 'inter',
        ];
    }

    private static function percent_value($value, int $default): int
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max(0, min(100, (int) $value));
    }

    private static function watermark_mode(string $mode): string
    {
        if ($mode === 'page') {
            return 'standard';
        }
        if ($mode === 'products') {
            return 'premium';
        }

        return in_array($mode, ['standard', 'premium'], true) ? $mode : 'standard';
    }

    private static function allowed_string(array $source, string $key, array $allowed, string $default): string
    {
        $value = self::string_value($source, $key, $default);
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function allowed_scalar(array $source, string $key, array $allowed, string $default): string
    {
        $value = isset($source[$key]) && is_string($source[$key]) ? self::key($source[$key]) : $default;
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function string_value(array $source, string $key, string $default): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : $default;
    }

    private static function normalize_watermark_text(string $value): string
    {
        $value = trim($value);
        $value = function_exists('mb_strtoupper')
            ? mb_strtoupper($value, 'UTF-8')
            : strtoupper($value);

        if (function_exists('mb_substr')) {
            return rtrim(mb_substr($value, 0, self::WATERMARK_TEXT_MAX_CHARS, 'UTF-8'));
        }

        return rtrim(substr($value, 0, self::WATERMARK_TEXT_MAX_CHARS));
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function schema_version($value): int
    {
        if (class_exists(FB_Settings::class) && defined('\FB_Settings::BONITAS_SCHEMA_VERSION')) {
            return (int) FB_Settings::BONITAS_SCHEMA_VERSION;
        }

        return 1;
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key') ? sanitize_key($value) : preg_replace('/[^a-z0-9_\\-]/', '', strtolower($value));
    }
}
