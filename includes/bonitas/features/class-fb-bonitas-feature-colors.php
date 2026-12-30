<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Colors
{
    private const DEFAULT_MODE = 'palette_free';
    private const DEFAULT_INTENSITY = 'soft';

    private const COLOR_WHITE = '#FFFFFF';
    private const COLOR_SALMON = '#F6A98A';
    private const COLOR_GREEN = '#7BC4A4';
    private const COLOR_SKY = '#A7D8F5';
    private const COLOR_TEXT = '#000000';
    private const COLOR_TEXT_STRONG = '#000000';
    private const COLOR_TEXT_LIGHT = '#FFFFFF';

    private const PALETTE_FREE = [
        self::COLOR_WHITE,
        self::COLOR_SKY,
    ];

    private const PALETTE_BASIC = [
        self::COLOR_WHITE,
        self::COLOR_SALMON,
        self::COLOR_GREEN,
        self::COLOR_SKY,
    ];

    private const INTENSITY_ALPHA = [
        'soft' => 0.08,
        'medium' => 0.14,
        'strong' => 0.22,
    ];

    public static function build(array $colors, array $capabilities): array
    {
        $warnings = [];
        $mode = self::normalize_mode(isset($capabilities['colors_mode']) ? (string) $capabilities['colors_mode'] : self::DEFAULT_MODE);

        $requested_bg = self::hex_color($colors['bg_main_raw'] ?? ($colors['bg_main'] ?? self::COLOR_WHITE), self::COLOR_WHITE);
        $requested_text = self::hex_color($colors['text_main'] ?? self::COLOR_TEXT, self::COLOR_TEXT);
        $intensity = self::normalize_intensity($colors['bg_intensity'] ?? self::DEFAULT_INTENSITY);

        $bg_raw = $requested_bg;
        $bg_main = $requested_bg;
        $text_main = self::COLOR_TEXT;
        $contrast = [
            'mode' => 'normal',
            'text_weight' => 400,
            'use_light_text' => false,
            'luminance' => self::luminance($requested_bg),
        ];

        if ($mode === 'palette_free') {
            if (!in_array($requested_bg, self::PALETTE_FREE, true)) {
                $bg_raw = self::COLOR_WHITE;
                $warnings[] = 'color_free_palette_degraded';
            }
            $bg_main = $bg_raw;
            $intensity = self::DEFAULT_INTENSITY;
        } elseif ($mode === 'palette_basic') {
            if (!in_array($requested_bg, self::PALETTE_BASIC, true)) {
                $bg_raw = self::COLOR_WHITE;
                $warnings[] = 'color_basic_palette_degraded';
            }
            $bg_main = self::apply_intensity($bg_raw, $intensity);
        } else {
            $bg_raw = $requested_bg;
            $bg_main = $requested_bg;
            $intensity = self::DEFAULT_INTENSITY;
            $contrast = self::contrast_for_background($bg_main);
            $text_main = $contrast['use_light_text'] ? self::COLOR_TEXT_LIGHT : $contrast['color'];
        }

        return [
            'contract' => 'colors_v1',
            'mode' => $mode,
            'bg_main' => $bg_main,
            'bg_main_raw' => $bg_raw,
            'bg_secondary' => $bg_main,
            'text_main' => $text_main,
            'contrast' => $contrast,
            'palette' => [
                'free' => self::PALETTE_FREE,
                'basic' => self::PALETTE_BASIC,
            ],
            'intensity' => [
                'preset' => $intensity,
                'alpha' => self::INTENSITY_ALPHA[$intensity],
                'allowed' => $mode === 'palette_basic',
            ],
            'picker' => [
                'background_allowed' => in_array($mode, ['picker_pro', 'picker_proplus'], true),
                'text_allowed' => false,
            ],
            'policy' => [
                'free_palette' => $mode === 'palette_free',
                'basic_palette' => $mode === 'palette_basic',
                'background_picker' => in_array($mode, ['picker_pro', 'picker_proplus'], true),
                'secondary_background' => false,
                'text_picker' => false,
                'future_region_palette' => false,
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function normalize_mode(string $mode): string
    {
        if ($mode === 'picker_proplus') {
            return 'picker_proplus';
        }

        return in_array($mode, ['palette_free', 'palette_basic', 'picker_pro'], true) ? $mode : self::DEFAULT_MODE;
    }

    private static function hex_color($value, string $default): string
    {
        $value = is_string($value) ? trim($value) : '';
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? strtoupper($value) : strtoupper($default);
    }

    private static function normalize_intensity($value): string
    {
        $value = is_string($value) ? sanitize_key($value) : '';
        return array_key_exists($value, self::INTENSITY_ALPHA) ? $value : self::DEFAULT_INTENSITY;
    }

    private static function apply_intensity(string $hex, string $level): string
    {
        $hex = self::hex_color($hex, self::COLOR_WHITE);
        $alpha = self::INTENSITY_ALPHA[$level] ?? self::INTENSITY_ALPHA[self::DEFAULT_INTENSITY];

        $red = hexdec(substr($hex, 1, 2));
        $green = hexdec(substr($hex, 3, 2));
        $blue = hexdec(substr($hex, 5, 2));

        $red = (int) round(255 * (1 - $alpha) + ($red * $alpha));
        $green = (int) round(255 * (1 - $alpha) + ($green * $alpha));
        $blue = (int) round(255 * (1 - $alpha) + ($blue * $alpha));

        return sprintf('#%02X%02X%02X', $red, $green, $blue);
    }

    private static function contrast_for_background(string $hex): array
    {
        $luminance = self::luminance($hex);

        if ($luminance < 0.24) {
            return [
                'mode' => 'light_text',
                'color' => self::COLOR_TEXT_LIGHT,
                'text_weight' => 600,
                'use_light_text' => true,
                'luminance' => $luminance,
            ];
        }

        if ($luminance < 0.72) {
            return [
                'mode' => 'dark_text_strong',
                'color' => self::COLOR_TEXT_STRONG,
                'text_weight' => 700,
                'use_light_text' => false,
                'luminance' => $luminance,
            ];
        }

        return [
            'mode' => 'dark_text_normal',
            'color' => self::COLOR_TEXT,
            'text_weight' => 400,
            'use_light_text' => false,
            'luminance' => $luminance,
        ];
    }

    private static function luminance(string $hex): float
    {
        $hex = self::hex_color($hex, self::COLOR_WHITE);
        $channels = [
            hexdec(substr($hex, 1, 2)) / 255,
            hexdec(substr($hex, 3, 2)) / 255,
            hexdec(substr($hex, 5, 2)) / 255,
        ];

        $linear = array_map(static function (float $channel): float {
            return $channel <= 0.03928
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4;
        }, $channels);

        return round((0.2126 * $linear[0]) + (0.7152 * $linear[1]) + (0.0722 * $linear[2]), 4);
    }
}
