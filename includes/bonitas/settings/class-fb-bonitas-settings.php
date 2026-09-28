<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Settings
{
    private const FREE_TEMPLATE = 'minimal-free-v3';
    private const FREE_FONT = 'dejavu_sans';
    private const WATERMARK_TEXT_MAX_CHARS = 20;

    public static function read(array $settings = []): array
    {
        if (empty($settings) && class_exists(FB_Settings::class)) {
            $settings = FB_Settings::get();
        }

        $branding = self::array_value($settings, 'branding');
        $colors = self::array_value($settings, 'colors');
        $watermark = self::array_value($settings, 'watermark');

        $background_preset = class_exists(FB_Settings::class)
            ? FB_Settings::normalize_background_preset($colors['background_preset'] ?? '')
            : 'paper_white';

        $align = self::key($branding['align'] ?? 'left');
        if (!in_array($align, ['left', 'center'], true)) {
            $align = 'left';
        }

        $type = self::key($watermark['type'] ?? 'none');
        if (!in_array($type, ['none', 'text'], true)) {
            $type = 'none';
        }
        $text = isset($watermark['text']) && is_string($watermark['text'])
            ? trim($watermark['text'])
            : '';
        $text = self::truncate_text(self::uppercase_text($text), self::WATERMARK_TEXT_MAX_CHARS);

        return [
            'bonitas_schema_version' => self::schema_version(),
            'active_template' => self::FREE_TEMPLATE,
            'branding' => [
                'logo_mode' => 'text',
                'text' => self::text($branding['text'] ?? '', self::site_name()),
                'align' => $align,
            ],
            'typography' => ['font_family' => self::FREE_FONT],
            'colors' => [
                'background_preset' => $background_preset,
                'text_main' => '#222222',
            ],
            'footer' => [],
            'watermark' => [
                'enabled' => !empty($watermark['enabled']) && $type === 'text' && $text !== '',
                'type' => $type,
                'mode' => 'standard',
                'text' => $text,
            ],
        ];
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function schema_version(): int
    {
        return class_exists(FB_Settings::class) ? (int) FB_Settings::BONITAS_SCHEMA_VERSION : 1;
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : preg_replace('/[^a-z0-9_\\-]/', '', strtolower($value));
    }

    private static function text($value, string $default): string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    private static function truncate_text(string $value, int $limit): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }

        return substr($value, 0, $limit);
    }

    private static function uppercase_text(string $value): string
    {
        return function_exists('mb_strtoupper')
            ? mb_strtoupper($value, 'UTF-8')
            : strtoupper($value);
    }

    private static function site_name(): string
    {
        return function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Facturas Bonitas';
    }
}
