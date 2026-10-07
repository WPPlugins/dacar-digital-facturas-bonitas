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
        return FB_Bonitas_Preview_Context::build(self::preview_settings($settings), self::preview_family());
    }

    public static function render_preview(array $settings = []): string
    {
        return FB_Bonitas_Preview_Renderer::render(self::preview_settings($settings), self::preview_family());
    }

    private static function preview_family(): string
    {
        $decision = FB_Document_Policy::resolve_for_woocommerce(0);
        $resolved = FB_Document_Family_Resolver::resolve($decision);
        return !empty($resolved['ok']) ? (string) $resolved['descriptor']['family_id'] : '';
    }

    private static function preview_settings(array $settings): array
    {
        // Outside Spain, the administrative preview also represents courtesy.
        $decision = FB_Document_Policy::resolve_for_woocommerce(0);
        if (($decision['store_country'] ?? '') !== 'ES') {
            $settings['_fb_preview_document_type'] = 'courtesy_document';
        }
        return $settings;
    }

    public static function composition(array $settings = []): array
    {
        return [
            'mode' => 'free_local',
            'context' => self::context($settings),
        ];
    }
}
