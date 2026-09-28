<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Footer
{
    private const TEXT = 'Factura creada con Facturas Bonitas by Dacar Digital';

    public static function build(array $footer, array $capabilities): array
    {
        return [
            'contract' => 'footer_v1',
            'text' => self::TEXT,
            'default_text' => self::TEXT,
            'limits' => [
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
            'warnings' => [],
        ];
    }
}

