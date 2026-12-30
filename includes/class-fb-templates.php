<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Templates {

    private const FREE_SLUG = 'minimal-free-v3';
    private const PREMIUM_SLUGS = [
        'basic-normal-01' => ['label' => 'Clásica Profesional', 'order' => 2001, 'family' => 'basica'],
        'basic-normal-02' => ['label' => 'Compacta Profesional', 'order' => 2002, 'family' => 'basica'],
        'basic-normal-03' => ['label' => 'Cabecera Profesional', 'order' => 2003, 'family' => 'basica'],
        'basic-normal-04' => ['label' => 'Totales Profesional', 'order' => 2004, 'family' => 'basica'],
    ];

    public static function get_templates($origin = 'plantillas', $category = '')
    {
        $origin = is_string($origin) ? trim($origin, '/\\') : 'plantillas';
        if ($origin === 'invoices/official') {
            return self::get_locked_official_previews();
        }

        if ($origin === 'invoices/marketplace') {
            return [];
        }

        $slug = self::FREE_SLUG;
        return [
            $slug => [
                'slug' => $slug,
                'label' => _x('Minimal Free', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'name' => _x('Minimal Free', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'origin' => 'plantillas',
                'tier' => 'free',
                'path' => '',
                'preview' => self::get_preview_url($slug),
                'render_mode' => 'local_dompdf',
                'pagination_mode' => 'none',
                'orientation' => 'portrait',
            ],
        ];
    }

    private static function get_locked_official_previews(): array
    {
        $slugs = self::PREMIUM_SLUGS;

        $templates = [];
        foreach ($slugs as $slug => $meta) {
            $label = self::premium_label($slug);
            $templates[$slug] = [
                'slug' => $slug,
                'label' => $label,
                'name' => $label,
                'origin' => 'invoices/official',
                'tier' => 'basic',
                'path' => '',
                'preview' => self::get_preview_url_for_origin($slug, 'invoices/official'),
                'render_mode' => 'cloud_locked',
                'pagination_mode' => 'none',
                'orientation' => 'portrait',
                'locked' => true,
                'order' => $meta['order'],
                'family' => $meta['family'],
                'required_tier' => 'basic',
            ];
        }

        return $templates;
    }

    private static function premium_label(string $slug): string
    {
        switch ($slug) {
            case 'basic-normal-01':
                return _x('Professional Classic', 'plugin interface', 'dacar-digital-facturas-bonitas');
            case 'basic-normal-02':
                return _x('Professional Compact', 'plugin interface', 'dacar-digital-facturas-bonitas');
            case 'basic-normal-03':
                return _x('Professional Header', 'plugin interface', 'dacar-digital-facturas-bonitas');
            case 'basic-normal-04':
                return _x('Professional Totals', 'plugin interface', 'dacar-digital-facturas-bonitas');
            default:
                return _x('Professional template', 'plugin interface', 'dacar-digital-facturas-bonitas');
        }
    }

    public static function get_preview_placeholder_url()
    {
        return defined('DACAR_FACTURAS_BONITAS_URL') ? DACAR_FACTURAS_BONITAS_URL . 'assets/img/templates/preview-no-disponible.svg' : '';
    }

    public static function get_region_registry()
    {
        return [
            'head' => _x('Header', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'body' => _x('Details', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'foot' => _x('Totals and footer', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        ];
    }

    public static function get_template_meta($template_file)
    {
        return [
            'slug' => self::FREE_SLUG,
            'label' => _x('Minimal Free', 'plugin interface', 'dacar-digital-facturas-bonitas'),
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
        $slug = is_string($slug) ? self::sanitize_key($slug) : '';
        $tier = class_exists(FB_Plan::class) ? FB_Plan::resolve_tier() : 'free';
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::normalize_template_slug($slug, $tier);
        }

        if ($slug === self::FREE_SLUG || array_key_exists($slug, self::PREMIUM_SLUGS)) {
            return $slug;
        }

        return self::FREE_SLUG;
    }

    private static function get_preview_url(string $slug): string
    {
        return self::get_preview_url_for_origin($slug, 'plantillas');
    }

    private static function get_preview_url_for_origin(string $slug, string $origin): string
    {
        if (!defined('DACAR_FACTURAS_BONITAS_URL')) {
            return '';
        }

        return DACAR_FACTURAS_BONITAS_URL . 'assets/img/templates/' . trim($origin, '/\\') . '/' . $slug . '-preview.png';
    }

    private static function sanitize_key($value): string
    {
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : preg_replace('/[^a-z0-9_\\-]/', '', strtolower((string) $value));
    }
}
