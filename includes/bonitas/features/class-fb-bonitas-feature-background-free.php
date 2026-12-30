<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Background_Free
{
    private const COLOR_WHITE = '#FFFFFF';
    private const COLOR_SKY = '#A7D8F5';

    private const PALETTE = [
        self::COLOR_WHITE,
        self::COLOR_SKY,
    ];

    public static function build(array $colors, array $capabilities): array
    {
        $requested = self::hex_color($colors['bg_main_raw'] ?? ($colors['bg_main'] ?? self::COLOR_WHITE), self::COLOR_WHITE);
        $warnings = [];

        if (!in_array($requested, self::PALETTE, true)) {
            $requested = self::COLOR_WHITE;
            $warnings[] = 'background_free_palette_degraded';
        }

        return [
            'contract' => 'background_free_v1',
            'mode' => 'document_background_free',
            'bg_main' => $requested,
            'bg_main_raw' => $requested,
            'bg_secondary' => $requested,
            'palette' => self::PALETTE,
            'image' => [
                'enabled' => false,
                'url' => '',
            ],
            'upload_allowed' => false,
            'opacity_allowed' => false,
            'corporate_background' => false,
            'admin_ui_theme' => false,
            'warnings' => $warnings,
        ];
    }

    private static function hex_color($value, string $default): string
    {
        $value = is_string($value) ? trim($value) : '';
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? strtoupper($value) : strtoupper($default);
    }
}
