<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Logo
{
    public static function build(array $branding, array $capabilities): array
    {
        $align = isset($branding['align']) && is_string($branding['align'])
            ? strtolower(trim($branding['align']))
            : 'left';
        if (!in_array($align, ['left', 'center'], true)) {
            $align = 'left';
        }

        $text = isset($branding['text']) && is_string($branding['text'])
            ? trim($branding['text'])
            : '';
        if ($text === '') {
            $text = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Facturas Bonitas';
        }

        return [
            'contract' => 'logo_v1',
            'mode' => 'text',
            'text' => $text,
            'align' => $align,
            'size' => [
                'text_preset' => 'm',
                'text_px' => 24,
            ],
            'text_style' => ['weight' => 'semibold'],
            'policy' => [
                'text_allowed' => true,
                'align_allowed' => true,
            ],
            'warnings' => [],
        ];
    }
}

