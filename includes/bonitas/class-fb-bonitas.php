<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas
{
    public static function context(array $settings = []): array
    {
        return FB_Bonitas_Context::build($settings);
    }

    public static function preview_context(array $settings = []): array
    {
        return FB_Bonitas_Preview_Context::build($settings);
    }

    public static function render_preview(array $settings = []): string
    {
        return FB_Bonitas_Preview_Renderer::render($settings);
    }

    public static function composition(array $settings = []): array
    {
        return [
            'mode' => 'free_local',
            'context' => self::context($settings),
        ];
    }
}
