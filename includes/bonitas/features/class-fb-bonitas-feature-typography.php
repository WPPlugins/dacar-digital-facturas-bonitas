<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Typography
{
    private const FONT = 'dejavu_sans';

    public static function build(array $typography, array $capabilities): array
    {
        $requested = isset($typography['font_family']) && is_string($typography['font_family'])
            ? strtolower(trim($typography['font_family']))
            : self::FONT;

        return [
            'contract' => 'typography_v1',
            'mode' => 'fixed',
            'font_family' => self::FONT,
            'available_fonts' => [self::FONT],
            'policy' => ['free_fixed' => true],
            'warnings' => $requested === self::FONT ? [] : ['typography_free_fixed_font'],
        ];
    }

    public static function available_fonts_for_mode(string $mode): array
    {
        return [self::FONT];
    }
}
