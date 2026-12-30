<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Footer
{
    private const DEFAULT_TEXT = 'Factura creada con Facturas Bonitas by Dacar Digital';
    private const DEFAULT_MAX_CHARS = 160;
    private const MAX_LINES = 2;
    private const MAX_LINE_BREAKS = 1;
    private const MAX_HEIGHT_MM = 12;

    public static function build(array $footer, array $capabilities): array
    {
        $warnings = [];
        $editable = !empty($capabilities['footer_editable']);
        $max_chars = self::max_chars($capabilities);
        $requested = isset($footer['text']) && is_string($footer['text']) ? $footer['text'] : '';
        $text = $editable
            ? self::sanitize_footer_text($requested, $max_chars, $warnings)
            : self::DEFAULT_TEXT;

        if (!$editable && trim($requested) !== '' && trim($requested) !== self::DEFAULT_TEXT) {
            $warnings[] = 'footer_not_editable_for_plan';
        }

        if ($text === '') {
            $text = self::DEFAULT_TEXT;
        }

        return [
            'contract' => 'footer_v1',
            'text' => $text,
            'default_text' => self::DEFAULT_TEXT,
            'editable' => $editable,
            'limits' => [
                'max_chars' => $editable ? $max_chars : strlen(self::DEFAULT_TEXT),
                'max_lines' => self::MAX_LINES,
                'max_line_breaks' => self::MAX_LINE_BREAKS,
                'max_height_mm' => self::MAX_HEIGHT_MM,
                'html_allowed' => false,
                'links_allowed' => false,
                'style_controls' => false,
                'alignment_controls' => false,
            ],
            'policy' => [
                'template_reads_raw_settings' => false,
                'template_decides_footer' => false,
                'composer_prepares_visual_layer' => true,
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private static function max_chars(array $capabilities): int
    {
        $max = isset($capabilities['footer_max_chars']) ? (int) $capabilities['footer_max_chars'] : self::DEFAULT_MAX_CHARS;
        return $max > 0 ? $max : self::DEFAULT_MAX_CHARS;
    }

    private static function sanitize_footer_text(string $text, int $max_chars, array &$warnings): string
    {
        $text = wp_strip_all_tags($text);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map('trim', explode("\n", $text));
        $lines = array_values(array_filter($lines, static function ($line) {
            return $line !== '';
        }));

        if (count($lines) > self::MAX_LINES) {
            $warnings[] = 'footer_too_many_lines';
            $lines = array_slice($lines, 0, self::MAX_LINES);
        }

        $text = trim(implode("\n", $lines));
        if (self::length($text) > $max_chars) {
            $warnings[] = 'footer_too_long';
            $text = self::substr($text, 0, $max_chars);
        }

        return trim($text);
    }

    private static function length(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
    }

    private static function substr(string $text, int $start, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($text, $start, $length) : substr($text, $start, $length);
    }
}
