<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Context
{
    public static function build(array $settings = []): array
    {
        $settings = FB_Bonitas_Settings::read($settings);
        $tier = 'free';
        $capabilities = FB_Bonitas_Capabilities::for_tier($tier);
        $features = FB_Bonitas_Features::build($settings, $capabilities);

        return [
            'tier' => $tier,
            'template' => FB_Bonitas_Capabilities::default_template_for_tier($tier),
            'capabilities' => $capabilities,
            'settings' => $settings,
            'features' => $features,
            'render' => [
                'mode' => 'local_dompdf',
                'pagination_mode' => 'none',
                'source' => 'free_local',
            ],
            'warnings' => [],
        ];
    }
}
