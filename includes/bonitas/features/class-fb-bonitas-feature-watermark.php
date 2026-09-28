<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Watermark
{
    private const MAX_CHARS = 20;

    public static function build(array $watermark, array $capabilities): array
    {
        $type = isset($watermark['type']) && is_string($watermark['type'])
            ? strtolower(trim($watermark['type']))
            : 'none';
        if (!in_array($type, ['none', 'text'], true)) {
            $type = 'none';
        }

        $text = isset($watermark['text']) && is_string($watermark['text'])
            ? trim($watermark['text'])
            : '';
        $text = function_exists('mb_strtoupper')
            ? mb_strtoupper($text, 'UTF-8')
            : strtoupper($text);
        $text = function_exists('mb_substr')
            ? mb_substr($text, 0, self::MAX_CHARS, 'UTF-8')
            : substr($text, 0, self::MAX_CHARS);
        $enabled = !empty($watermark['enabled']) && $type === 'text' && $text !== '';

        return [
            'contract' => 'watermark_v1',
            'enabled' => $enabled,
            'type' => $type,
            'mode' => 'standard',
            'text' => $text,
            'size' => 48,
            'angle' => -18,
            'position' => 'standard',
            'limits' => ['text_max_chars' => self::MAX_CHARS],
            'capabilities' => [
                'text' => true,
                'standard_mode' => true,
            ],
            'warnings' => [],
        ];
    }
}
