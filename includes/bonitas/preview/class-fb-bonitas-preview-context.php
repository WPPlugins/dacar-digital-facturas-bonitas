<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Preview_Context
{
    public static function build(array $settings = []): array
    {
        $requested_type = isset($settings['_fb_preview_document_type']) && is_string($settings['_fb_preview_document_type'])
            ? self::key($settings['_fb_preview_document_type'])
            : '';
        if (!in_array($requested_type, ['simplified_invoice', 'courtesy_document'], true)) {
            $requested_type = !empty($settings['document']['courtesy_enabled'])
                ? 'courtesy_document'
                : 'simplified_invoice';
        }

        $context = FB_Bonitas_Context::build($settings);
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
