<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Preview_Context
{
    public static function build(array $settings = []): array
    {
        if ($settings === []) { $settings = FB_Settings::get(); }
        $context = FB_Bonitas_Context::build($settings);
        $requested_type = isset($settings['_fb_preview_document_type']) && is_string($settings['_fb_preview_document_type'])
            ? self::key($settings['_fb_preview_document_type'])
            : '';
        if ($requested_type === 'standard_invoice') {
            // The paid normal preview keeps its existing local Free fallback.
            $requested_type = 'simplified_invoice';
        }
        if (!in_array($requested_type, ['simplified_invoice', 'generic_invoice', 'courtesy_document'], true)) {
            $requested_type = FB_Document_Policy::selected_document_type($settings);
        }

        $context['preview'] = [
            'enabled' => true,
            'document_type' => $requested_type,
            'source' => 'free_local',
        ];

        return $context;
    }

    private static function key(string $value): string
    {
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : preg_replace('/[^a-z0-9_\-]/', '', strtolower($value));
    }
}
