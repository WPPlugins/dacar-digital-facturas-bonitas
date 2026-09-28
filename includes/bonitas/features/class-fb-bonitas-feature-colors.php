<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Colors
{
    public static function build(array $colors, array $capabilities): array
    {
        $background_preset = class_exists(FB_Settings::class)
            ? FB_Settings::normalize_background_preset($colors['background_preset'] ?? '')
            : 'paper_white';

        return [
            'contract' => 'background_presets_v1',
            'mode' => 'preset',
            'background_preset' => $background_preset,
            'text_main' => '#222222',
        ];
    }
}
