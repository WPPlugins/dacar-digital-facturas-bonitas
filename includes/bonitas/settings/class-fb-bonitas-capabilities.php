<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Capabilities
{
    private const FREE_TIER = 'free';
    private const FREE_TEMPLATE = 'minimal-free-v3';

    private const MAP = [
        'template_policy' => 'free_only',
        'allowed_templates' => [self::FREE_TEMPLATE],
        'logo_text' => true,
        'logo_align' => true,
        'typography_mode' => 'fixed',
        'colors_mode' => 'preset',
        'background_presets' => true,
        'watermark_text' => true,
        'watermark_standard_mode' => true,
    ];

    public static function for_tier(string $tier): array
    {
        $capabilities = self::MAP;
        foreach (self::MAP as $key => $value) {
            $capabilities['bonitas.' . $key] = $value;
        }

        $capabilities['bonitas.template_policy.free_only'] = true;
        $capabilities['bonitas.typography_fixed'] = true;
        $capabilities['bonitas.background_presets'] = true;

        return $capabilities;
    }

    public static function allows_template(string $tier, string $template): bool
    {
        return self::key($template) === self::FREE_TEMPLATE;
    }

    public static function default_template_for_tier(string $tier): string
    {
        return self::FREE_TEMPLATE;
    }

    public static function resolve_template_for_tier(string $tier, string $template): string
    {
        return self::FREE_TEMPLATE;
    }

    public static function allowed_tiers(): array
    {
        return [self::FREE_TIER];
    }

    public static function normalize_tier(string $tier): string
    {
        return self::FREE_TIER;
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : preg_replace('/[^a-z0-9_\\-]/', '', strtolower($value));
    }
}
