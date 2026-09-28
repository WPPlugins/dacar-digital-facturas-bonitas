<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Preview_Renderer
{
    private const TEMPLATE = 'minimal-free-v3';
    private const FOOTER_TEXT = 'Factura creada con Facturas Bonitas by Dacar Digital';
    private const PREVIEW_STYLESHEET = 'assets/css/bonitas-preview.css';

    public static function render(array $settings = []): string
    {
        $context = FB_Bonitas_Preview_Context::build($settings);
        $template_path = self::resolve_template_path();

        if ($template_path === '' || !self::register_preview_stylesheet()) {
            return self::render_missing_template();
        }

        $payload = self::build_preview_payload($context);
        $preview_document_type = self::preview_document_type($context);
        if (class_exists(FB_Payload::class)) {
            $payload = FB_Payload::normalize_document_payload($payload, [
                'source' => 'admin_preview',
                'document_type' => $preview_document_type,
                'operation_description' => __('Venta de bienes o servicios', 'dacar-digital-facturas-bonitas'),
            ]);
        }

        if (class_exists(FB_Payload_View::class)) {
            $payload = FB_Payload_View::from_payload($payload);
        }

        $payload['_fb_template_meta'] = [
            'template_slug' => self::TEMPLATE,
            'origin' => 'plantillas',
            'render_mode' => 'local_dompdf',
            'pagination_mode' => 'none',
            'orientation' => 'portrait',
            'source' => 'free_preview_template',
        ];
        $payload['_fb_template_slug'] = self::TEMPLATE;
        $payload['_fb_template_origin'] = 'plantillas';
        $payload['_fb_render_mode'] = 'local_dompdf';
        $payload['_fb_preview_disable_template_watermark'] = true;

        $render_context = 'preview';
        $dacar_fb_is_bonitas_preview = true;

        ob_start();
        include $template_path;
        $html = (string) ob_get_clean();

        return self::inject_preview_watermark_layer($html, $payload);
    }

    private static function resolve_template_path(): string
    {
        $path = defined('DACAR_FACTURAS_BONITAS_PATH') ? DACAR_FACTURAS_BONITAS_PATH . 'templates/plantillas/' . self::TEMPLATE . '.php' : '';
        return is_string($path) && is_readable($path) ? $path : '';
    }

    private static function build_preview_payload(array $context): array
    {
        $branding = self::build_branding($context);
        $colors = self::build_colors($context);
        $watermark = self::build_watermark($context);
        $footer = [
            'mode' => 'default',
            'text' => self::FOOTER_TEXT,
        ];

        $issue_date = '2026-05-11 12:00:00';
        $document_type = self::preview_document_type($context);
        $is_courtesy = $document_type === 'courtesy_document';
        $document_number = $is_courtesy ? 'DCFR/000001/2026' : 'FSFR/000001/2026';
        $document_label = $is_courtesy
            ? __('Documento de cortesía', 'dacar-digital-facturas-bonitas')
            : __('Factura simplificada', 'dacar-digital-facturas-bonitas');

        return [
            'currency' => 'EUR',
            'seller' => [
                'name' => 'Comercio de demostración',
                'vat' => 'B00000000',
                'address' => 'Calle de Muestra 1',
                'postcode' => '28000',
                'city' => 'Madrid',
                'country' => 'ES',
                'email' => 'emisor@example.test',
            ],
            'buyer' => [
                'name' => 'Cliente de demostración',
                'tax_id' => 'B12345678',
                'address' => 'Avenida de Muestra 40',
                'postcode' => '28006',
                'city' => 'Madrid',
                'country' => 'ES',
                'email' => 'cliente@example.test',
            ],
            'date' => $issue_date,
            'number' => $document_number,
            'document' => [
                'type' => $document_type,
                'document_type' => $document_type,
                'document_family' => $is_courtesy ? 'commercial_document' : 'invoice',
                'document_scope' => $is_courtesy ? 'non_fiscal' : 'fiscal_candidate',
                'document_label' => $document_label,
                'numbering_line' => $is_courtesy ? 'free_cortesia' : 'free_simplificada',
                'full_number' => $document_number,
                'issue_date' => $issue_date,
                'operation_date' => $issue_date,
                'operation_description' => __('Venta de bienes o servicios', 'dacar-digital-facturas-bonitas'),
                'source' => 'admin_preview',
            ],
            'doc' => [
                'label' => $document_label,
                'number' => $document_number,
                'date' => $issue_date,
            ],
            'brand' => $branding,
            'branding' => $branding,
            'colors' => $colors,
            'watermark' => $watermark,
            'visual' => [
                'colors' => $colors,
                'typography' => self::build_typography($context),
                'branding' => $branding,
                'footer' => $footer,
                'watermark' => $watermark,
            ],
            'items' => [
                [
                    'description' => 'Producto 1, 4%',
                    'qty' => '1',
                    'unit_price' => 9.615385,
                    'total' => 9.615385,
                ],
                [
                    'description' => 'Producto 1, 10%',
                    'qty' => '1',
                    'unit_price' => 9.090909,
                    'total' => 9.090909,
                ],
                [
                    'description' => 'Producto 1, 21%',
                    'qty' => '1',
                    'unit_price' => 8.264463,
                    'total' => 8.264463,
                ],
            ],
            'tax_breakdown' => [
                [
                    'label' => 'IVA Super Reducido 4 %',
                    'base' => 9.615385,
                    'rate' => 4,
                    'amount' => 0.384615,
                ],
                [
                    'label' => 'IVA Reducido 10 %',
                    'base' => 9.090909,
                    'rate' => 10,
                    'amount' => 0.909091,
                ],
                [
                    'label' => 'IVA General 21 %',
                    'base' => 8.264463,
                    'rate' => 21,
                    'amount' => 1.735537,
                ],
            ],
            'totals' => [
                'subtotal' => 26.97,
                'tax' => 3.03,
                'shipping' => 0,
                'discount' => 0,
                'total' => 30.00,
            ],
            'footer' => $footer,
            'legal' => [
                'text' => self::FOOTER_TEXT,
            ],
            'meta' => [
                'origin' => 'admin_preview',
            ],
        ];
    }

    private static function preview_document_type(array $context): string
    {
        $preview = isset($context['preview']) && is_array($context['preview'])
            ? $context['preview']
            : [];
        $type = self::string_value($preview, 'document_type', 'simplified_invoice');

        return $type === 'courtesy_document' ? 'courtesy_document' : 'simplified_invoice';
    }

    private static function build_branding(array $context): array
    {
        $features = self::features($context);
        $logo = isset($features['logo']) && is_array($features['logo'])
            ? $features['logo']
            : (isset($context['branding']) && is_array($context['branding']) ? $context['branding'] : []);

        $text = self::string_value($logo, 'text', '');
        if ($text === '') {
            $text = function_exists('get_bloginfo') ? (string) get_bloginfo('name') : 'Facturas Bonitas';
        }

        $align = self::allowed(self::string_value($logo, 'align', 'left'), ['left', 'center', 'right'], 'left');

        return [
            'visible' => true,
            'mode' => 'text',
            'logo_mode' => 'text',
            'text' => $text,
            'align' => $align,
            'logo_text_size' => 'm',
        ];
    }

    private static function build_colors(array $context): array
    {
        $features = self::features($context);
        $colors = isset($features['colors']) && is_array($features['colors'])
            ? $features['colors']
            : (isset($context['colors']) && is_array($context['colors']) ? $context['colors'] : []);

        $background_preset = class_exists(FB_Settings::class)
            ? FB_Settings::normalize_background_preset($colors['background_preset'] ?? '')
            : 'paper_white';
        $text = class_exists(FB_Settings::class)
            ? FB_Settings::COLOR_TEXT_CARBON
            : '#222222';

        return [
            'background_preset' => $background_preset,
            'text_main' => $text,
        ];
    }

    private static function build_typography(array $context): array
    {
        $features = self::features($context);
        $typography = isset($features['typography']) && is_array($features['typography'])
            ? $features['typography']
            : [];

        return [
            'mode' => 'fixed',
            'font_family' => self::string_value($typography, 'font_family', 'dejavu_sans'),
        ];
    }

    private static function build_watermark(array $context): array
    {
        $features = self::features($context);
        $watermark = isset($features['watermark']) && is_array($features['watermark'])
            ? $features['watermark']
            : (isset($context['watermark']) && is_array($context['watermark']) ? $context['watermark'] : []);

        $text = self::string_value($watermark, 'text', '');
        $enabled = !empty($watermark['enabled']) && $text !== '';

        return [
            'enabled' => $enabled,
            'type' => 'text',
            'mode' => 'standard',
            'text' => $text,
            'size' => 48,
            'angle' => -18,
        ];
    }

    private static function features(array $context): array
    {
        return isset($context['features']) && is_array($context['features']) ? $context['features'] : [];
    }

    private static function register_preview_stylesheet(): bool
    {
        if (!defined('DACAR_FACTURAS_BONITAS_PATH') || !defined('DACAR_FACTURAS_BONITAS_URL')) {
            return false;
        }

        $path = DACAR_FACTURAS_BONITAS_PATH . self::PREVIEW_STYLESHEET;
        if (!is_readable($path)) {
            return false;
        }

        if (!wp_style_is('dacar-fb-bonitas-preview', 'registered')) {
            $version = filemtime($path);
            wp_register_style(
                'dacar-fb-bonitas-preview',
                DACAR_FACTURAS_BONITAS_URL . self::PREVIEW_STYLESHEET,
                [],
                $version !== false ? (string) $version : (defined('DACAR_FACTURAS_BONITAS_VERSION') ? DACAR_FACTURAS_BONITAS_VERSION : '')
            );
        }

        return wp_style_is('dacar-fb-bonitas-preview', 'registered');
    }

    private static function inject_preview_watermark_layer(string $html, array $payload): string
    {
        $watermark = isset($payload['watermark']) && is_array($payload['watermark']) ? $payload['watermark'] : [];
        if (empty($watermark['enabled'])) {
            return $html;
        }

        $type = self::string_value($watermark, 'type', 'none');
        if ($type !== 'text') {
            return $html;
        }

        $text = self::string_value($watermark, 'text', '');
        if ($text === '') {
            return $html;
        }

        $layer = '<div class="fb-bonitas-preview-free-watermark">'
            . esc_html($text)
            . '</div>';

        if (stripos($html, '<body') !== false && preg_match('/<body[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            $offset = $match[0][1] + strlen($match[0][0]);
            return substr($html, 0, $offset) . $layer . substr($html, $offset);
        }

        return $layer . $html;
    }

    private static function render_missing_template(): string
    {
        return '<section class="notice notice-error"><p>'
            . esc_html__('No se pudo cargar la plantilla Free de preview.', 'dacar-digital-facturas-bonitas')
            . '</p></section>';
    }

    private static function string_value(array $source, string $key, string $default): string
    {
        $value = isset($source[$key]) && is_scalar($source[$key]) ? trim((string) $source[$key]) : $default;
        return $value !== '' ? $value : $default;
    }

    private static function allowed(string $value, array $allowed, string $default): string
    {
        return in_array($value, $allowed, true) ? $value : $default;
    }

}
