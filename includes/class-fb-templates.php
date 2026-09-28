<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Templates
{
    private const FREE_SLUG = 'minimal-free-v3';

    public static function get_templates($origin = 'plantillas', $category = '')
    {
        $origin = is_string($origin) ? trim($origin, '/\\') : 'plantillas';
        if ($origin !== 'plantillas') {
            return [];
        }

        return [
            self::FREE_SLUG => [
                'slug' => self::FREE_SLUG,
                'label' => __('Minimal Free', 'dacar-digital-facturas-bonitas'),
                'name' => __('Minimal Free', 'dacar-digital-facturas-bonitas'),
                'origin' => 'plantillas',
                'tier' => 'free',
                'path' => '',
                'preview' => self::get_preview_url(self::FREE_SLUG),
                'render_mode' => 'local_dompdf',
                'pagination_mode' => 'none',
                'orientation' => 'portrait',
            ],
        ];
    }

    public static function get_region_registry()
    {
        return [
            'head' => __('Cabecera', 'dacar-digital-facturas-bonitas'),
            'body' => __('Detalle', 'dacar-digital-facturas-bonitas'),
            'foot' => __('Totales y pie', 'dacar-digital-facturas-bonitas'),
        ];
    }

    public static function get_template_meta($template_file)
    {
        return [
            'slug' => self::FREE_SLUG,
            'label' => __('Minimal Free', 'dacar-digital-facturas-bonitas'),
            'tier' => 'free',
            'render_mode' => 'local_dompdf',
            'pagination_mode' => 'none',
            'orientation' => 'portrait',
        ];
    }

    public static function lint_template($template_file)
    {
        return [
            'ok' => true,
            'errors' => [],
            'warnings' => [],
        ];
    }

    public static function normalize_template_slug($slug)
    {
        return self::FREE_SLUG;
    }

    private static function get_preview_url(string $slug): string
    {
        if (!defined('DACAR_FACTURAS_BONITAS_URL')) {
            return '';
        }

        return DACAR_FACTURAS_BONITAS_URL . 'assets/img/templates/plantillas/' . $slug . '-preview.png';
    }
}

