<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Watermark
{
    private const CONTRACT = 'watermark_v1';
    private const DEFAULT_OPACITY = 0.08;
    private const DEFAULT_TEXT_MAX_CHARS = 20;

    public static function build(array $watermark, array $capabilities): array
    {
        $warnings = [];
        $type = self::allowed(self::string_value($watermark, 'type', 'none'), ['none', 'text', 'image'], 'none');
        $mode = self::normalize_mode(self::string_value($watermark, 'mode', 'standard'));

        if ($type === 'text' && !self::capability($capabilities, 'watermark_text')) {
            $type = 'none';
            $warnings[] = 'watermark_text_not_allowed_for_plan';
        }
        if ($type === 'image' && !self::capability($capabilities, 'watermark_image')) {
            $type = 'none';
            $warnings[] = 'watermark_image_not_allowed_for_plan';
        }
        if ($mode === 'premium' && !self::capability($capabilities, 'watermark_premium_mode')) {
            $mode = 'standard';
            $warnings[] = 'watermark_premium_mode_not_allowed_for_plan';
        }

        $image = FB_Bonitas_Assets::safe_image(self::array_value($watermark, 'image'));
        $text = self::text_value($watermark);
        $enabled = $type !== 'none' && !empty($watermark['enabled']);

        if ($type === 'text' && $text === '') {
            $enabled = false;
            $warnings[] = 'watermark_text_empty';
        }
        if ($type === 'image' && empty($image['has_url'])) {
            $enabled = false;
            $warnings[] = 'watermark_image_empty';
        }
        if ($type === 'none') {
            $enabled = false;
        }

        if (!self::capability($capabilities, 'watermark_opacity_control')) {
            $opacity = self::DEFAULT_OPACITY;
        } else {
            $opacity = self::opacity($watermark['opacity'] ?? self::DEFAULT_OPACITY, self::DEFAULT_OPACITY);
        }

        return [
            'contract' => self::CONTRACT,
            'enabled' => $enabled,
            'type' => $type,
            'mode' => $mode,
            'text' => $text,
            'opacity' => $opacity,
            'image' => $image,
            'size' => self::size_for_mode($mode),
            'position' => self::position_for_mode($mode),
            'limits' => [
                'text_max_chars' => self::DEFAULT_TEXT_MAX_CHARS,
                'opacity_min' => 0,
                'opacity_max' => 100,
            ],
            'policy' => [
                'template_reads_raw_settings' => false,
                'template_decides_watermark' => false,
                'composer_prepares_visual_layer' => true,
                'can_combine_text_and_image' => false,
                'corporate_background_is_separate_layer' => true,
            ],
            'capabilities' => [
                'text' => self::capability($capabilities, 'watermark_text'),
                'image' => self::capability($capabilities, 'watermark_image'),
                'standard_mode' => self::capability($capabilities, 'watermark_standard_mode'),
                'premium_mode' => self::capability($capabilities, 'watermark_premium_mode'),
                'opacity_control' => self::capability($capabilities, 'watermark_opacity_control'),
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function capability(array $capabilities, string $key): bool
    {
        return !empty($capabilities[$key]);
    }

    private static function normalize_mode(string $mode): string
    {
        $mode = self::allowed($mode, ['standard', 'premium', 'page', 'products'], 'standard');
        if ($mode === 'page') {
            return 'standard';
        }
        if ($mode === 'products') {
            return 'premium';
        }

        return $mode;
    }

    private static function text_value(array $watermark): string
    {
        $text = self::string_value($watermark, 'text', '');
        $text = function_exists('mb_strtoupper')
            ? mb_strtoupper($text, 'UTF-8')
            : strtoupper($text);
        if (function_exists('mb_substr')) {
            return rtrim(mb_substr($text, 0, self::DEFAULT_TEXT_MAX_CHARS, 'UTF-8'));
        }

        return rtrim(substr($text, 0, self::DEFAULT_TEXT_MAX_CHARS));
    }

    private static function size_for_mode(string $mode): string
    {
        return $mode === 'premium' ? 'large' : 'small';
    }

    private static function position_for_mode(string $mode): string
    {
        return $mode === 'premium' ? 'products_area' : 'standard';
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function string_value(array $source, string $key, string $default): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : $default;
    }

    private static function allowed(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function opacity($value, float $default): float
    {
        if (!is_numeric($value)) {
            return $default;
        }

        $float = (float) $value;
        if ($float > 1) {
            $float = $float / 100;
        }

        return max(0.0, min(1.0, $float));
    }
}
