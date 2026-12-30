<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Features
{
    public static function build(array $settings, array $capabilities): array
    {
        $logo = FB_Bonitas_Feature_Logo::build($settings['branding'] ?? [], $capabilities);

        return [
            'logo' => $logo,
            'branding' => $logo,
            'colors' => FB_Bonitas_Feature_Colors::build($settings['colors'] ?? [], $capabilities),
            'watermark' => FB_Bonitas_Feature_Watermark::build($settings['watermark'] ?? [], $capabilities),
            'typography' => FB_Bonitas_Feature_Typography::build($settings['typography'] ?? [], $capabilities),
            'footer' => FB_Bonitas_Feature_Footer::build($settings['footer'] ?? [], $capabilities),
            'background' => FB_Bonitas_Feature_Background_Free::build($settings['colors'] ?? [], $capabilities),
            'corporate_bg' => FB_Bonitas_Feature_Corporate_Background::build($settings, $capabilities),
        ];
    }
}
