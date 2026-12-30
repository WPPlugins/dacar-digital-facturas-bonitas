<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Logo
{
    private const DEFAULT_TEXT_SIZE = 'm';
    private const DEFAULT_IMAGE_SIZE = 'm';
    private const DEFAULT_ALIGN = 'left';
    private const DEFAULT_FIT = 'contain';
    private const DEFAULT_TEXT_WEIGHT = 'semibold';

    private const TEXT_SIZE_MAP = [
        's' => 20,
        'm' => 24,
        'l' => 28,
    ];

    private const IMAGE_HEIGHT_MAP = [
        's' => 42,
        'm' => 64,
        'l' => 90,
    ];

    public static function build(array $branding, array $capabilities): array
    {
        $warnings = [];
        $requested_mode = self::allowed(self::string_value($branding, 'logo_mode', 'text'), ['text', 'image'], 'text');
        $logo = FB_Bonitas_Assets::safe_image(self::array_value($branding, 'logo'));
        $mode = $requested_mode;

        if ($mode === 'image' && !self::capability($capabilities, 'logo_image')) {
            $mode = 'text';
            $warnings[] = 'logo_image_not_allowed_for_plan';
        }

        if ($mode === 'image' && empty($logo['has_url'])) {
            $mode = 'text';
            $warnings[] = 'logo_image_missing';
        }

        if ($mode === 'text' && !self::capability($capabilities, 'logo_text', true)) {
            $warnings[] = 'logo_text_not_allowed_for_plan';
        }

        $text_size = self::normalize_size(self::string_value($branding, 'logo_text_size', self::DEFAULT_TEXT_SIZE), self::DEFAULT_TEXT_SIZE);
        $image_size = self::normalize_size(self::string_value($branding, 'logo_image_size', self::DEFAULT_IMAGE_SIZE), self::DEFAULT_IMAGE_SIZE);
        if (!self::capability($capabilities, 'logo_size_preset', true)) {
            $text_size = self::DEFAULT_TEXT_SIZE;
            $image_size = self::DEFAULT_IMAGE_SIZE;
            $warnings[] = 'logo_size_preset_not_allowed_for_plan';
        }

        $align = self::allowed(self::string_value($branding, 'align', self::DEFAULT_ALIGN), ['left', 'center', 'right'], self::DEFAULT_ALIGN);
        if (!self::capability($capabilities, 'logo_align', true)) {
            $align = self::DEFAULT_ALIGN;
            $warnings[] = 'logo_align_not_allowed_for_plan';
        }

        $fit = self::build_fit($branding, $capabilities, $warnings);
        $text_weight = self::build_text_weight($branding, $capabilities, $warnings);
        $corporate_background = self::build_corporate_background($branding, $capabilities, $warnings);

        return [
            'contract' => 'logo_v1',
            'mode' => $mode,
            'requested_mode' => $requested_mode,
            'text' => self::string_value($branding, 'text', self::site_name()),
            'align' => $align,
            'logo' => $logo,
            'size' => [
                'text_preset' => $text_size,
                'image_preset' => $image_size,
                'text_px' => self::TEXT_SIZE_MAP[$text_size],
                'image_max_height_px' => self::IMAGE_HEIGHT_MAP[$image_size],
            ],
            'fit' => $fit,
            'text_style' => [
                'weight' => $text_weight,
            ],
            'corporate_background' => $corporate_background,
            'policy' => [
                'text_allowed' => self::capability($capabilities, 'logo_text', true),
                'image_allowed' => self::capability($capabilities, 'logo_image'),
                'align_allowed' => self::capability($capabilities, 'logo_align', true),
                'cover_allowed' => false,
                'text_weight_allowed' => self::capability($capabilities, 'logo_text_weight'),
                'corporate_background_allowed' => self::capability($capabilities, 'logo_on_corporate_background')
                    || self::capability($capabilities, 'corporate_background'),
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function build_fit(array $branding, array $capabilities, array &$warnings): array
    {
        $requested = self::string_value($branding, 'logo_fit', self::DEFAULT_FIT);
        $requested = self::allowed($requested, ['contain', 'cover'], self::DEFAULT_FIT);

        if ($requested === 'cover') {
            $warnings[] = 'logo_cover_normalized_to_contain';
            $requested = self::DEFAULT_FIT;
        }

        return [
            'mode' => $requested,
            'cover_enabled' => $requested === 'cover',
        ];
    }

    private static function build_text_weight(array $branding, array $capabilities, array &$warnings): string
    {
        $requested = self::string_value($branding, 'logo_text_weight', self::DEFAULT_TEXT_WEIGHT);
        $requested = self::allowed($requested, ['regular', 'semibold', 'bold'], self::DEFAULT_TEXT_WEIGHT);

        if (!self::capability($capabilities, 'logo_text_weight') && $requested !== self::DEFAULT_TEXT_WEIGHT) {
            $warnings[] = 'logo_text_weight_not_allowed_for_plan';
            return self::DEFAULT_TEXT_WEIGHT;
        }

        return $requested;
    }

    private static function build_corporate_background(array $branding, array $capabilities, array &$warnings): array
    {
        $requested = self::bool_value($branding, 'logo_on_corporate_background', false);
        $allowed = self::capability($capabilities, 'logo_on_corporate_background')
            || self::capability($capabilities, 'corporate_background');

        if ($requested && !$allowed) {
            $warnings[] = 'logo_on_corporate_background_not_allowed_for_plan';
            $requested = false;
        }

        return [
            'enabled' => $requested,
            'requires_corporate_background' => $requested,
        ];
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function string_value(array $source, string $key, string $default): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : $default;
    }

    private static function bool_value(array $source, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $source)) {
            return $default;
        }

        return filter_var($source[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    private static function allowed(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function normalize_size(string $value, string $default): string
    {
        if ($value === 'xl') {
            $value = 'l';
        }

        return self::allowed($value, ['s', 'm', 'l'], $default);
    }

    private static function capability(array $capabilities, string $key, bool $default = false): bool
    {
        return array_key_exists($key, $capabilities) ? (bool) $capabilities[$key] : $default;
    }

    private static function site_name(): string
    {
        return function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Facturas Bonitas';
    }
}
