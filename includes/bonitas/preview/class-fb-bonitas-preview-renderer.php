<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Preview_Renderer
{
    private const FOOTER_TEXT = 'Factura creada con Facturas Bonitas by Dacar Digital';
    private const PREVIEW_STYLESHEET = 'assets/css/bonitas-preview.css';

    public static function render(array $settings = [], string $family_id = 'vat_gst'): string
    {
        $context = FB_Bonitas_Preview_Context::build($settings, $family_id);
        if ($context === []) return self::render_i18n_failure('unknown_document_family');
        $registered = FB_Document_Family_Registry::get($family_id);
        if (empty($registered['ok'])) return self::render_i18n_failure((string) $registered['error_code']);
        $descriptor = $registered['descriptor'];
        $template = $descriptor['template_slug'];
        $template_path = FB_Templates::resolve_exact_template_path($template);

        if ($template_path === '' || !self::register_preview_stylesheet()) {
            return self::render_missing_template();
        }

        $payload = self::build_preview_payload($context);
        $payload['_fb_store_country'] = (string) (FB_Store_Territory::resolve()['country'] ?? '');
        $preview_document_type = self::preview_document_type($context);
        if (class_exists(FB_Payload::class)) {
            $payload = FB_Payload::normalize_document_payload($payload, [
                'source' => 'admin_preview',
                'document_type' => $preview_document_type,
                'operation_description' => __('Venta de bienes o servicios', 'dacar-digital-facturas-bonitas'),
            ]);
        }

        $decision = [
            'numbering_line' => $preview_document_type === 'courtesy_document'
                ? 'free_cortesia'
                : 'free_simplificada',
            'document_type' => $preview_document_type,
        ];
        if (!class_exists(FB_Document_Runtime::class)) {
            return self::render_i18n_failure('document_i18n_runtime_unavailable');
        }
        $i18n = FB_Document_Runtime::prepare_preview($decision, $payload, $family_id);
        if (empty($i18n['ok']) || empty($i18n['snapshot']) || !is_array($i18n['snapshot'])) {
            return self::render_i18n_failure((string) ($i18n['error_code'] ?? 'preview_i18n_failed'));
        }
        $payload['_fb_document_i18n_snapshot'] = $i18n['snapshot'];
        $payload['_fb_preview_disable_template_watermark'] = $family_id === 'vat_gst';

        if (!class_exists(FB_Payload_View::class)) {
            return self::render_i18n_failure('document_i18n_view_unavailable');
        }
        $payload = FB_Payload_View::from_payload($payload);
        if (empty($payload)) {
            return self::render_i18n_failure('document_i18n_view_rejected');
        }

        $payload['_fb_template_meta'] = [
            'template_slug' => $template,
            'origin' => 'plantillas',
            'render_mode' => 'local_dompdf',
            'pagination_mode' => 'none',
            'orientation' => 'portrait',
            'source' => 'free_preview_template',
        ];
        $payload['_fb_template_slug'] = $template;
        $payload['_fb_template_origin'] = 'plantillas';
        $payload['_fb_render_mode'] = 'local_dompdf';

        $render_context = 'preview';
        $dacar_fb_is_bonitas_preview = true;

        $physical_hash = hash_file('sha256', $template_path);
        if (!is_string($physical_hash) || !hash_equals($descriptor['template_sha256'], $physical_hash)) {
            return self::render_i18n_failure('document_visual_identity_unavailable');
        }
        ob_start();
        include $template_path;
        $html = (string) ob_get_clean();

        return $family_id === 'sales_tax' ? $html : self::inject_preview_watermark_layer($html, $payload);
    }

    private static function build_preview_payload(array $context): array
    {
        if (($context['preview']['family_id'] ?? '') === 'sales_tax') {
            return self::build_sales_tax_preview_payload($context);
        }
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
            : ($document_type === 'generic_invoice' ? __('Invoice', 'dacar-digital-facturas-bonitas') : __('Factura simplificada', 'dacar-digital-facturas-bonitas'));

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

    private static function build_sales_tax_preview_payload(array $context): array
    {
        $names = [
            str_repeat('i', 80), str_repeat('W', 80),
            'Handcrafted laboratory product with an exceptionally long primary description',
            str_repeat('á', 80), 'Professional service with a personalised configuration and accessories',
            'International premium article with reinforced packaging and instructions',
            'Reference 1234567890 1234567890 1234567890 1234567890 1234567890',
            str_repeat('m', 80), str_repeat('i', 60), 'Short control product',
        ];
        $items = [];
        foreach ($names as $name) {
            $items[] = ['name' => $name, 'description' => $name, 'qty' => 1, 'unit_price' => 19, 'total' => 19, 'subtotal' => 20];
        }
        return [
            'currency' => 'USD',
            'date' => '2026-10-05T12:00:00Z',
            'number' => 'DCFR/000001/2026',
            'document' => [
                'document_type' => 'courtesy_document', 'type' => 'courtesy_document',
                'numbering_line' => 'free_cortesia', 'document_scope' => 'non_fiscal',
                'full_number' => 'DCFR/000001/2026', 'issue_date' => '2026-10-05T12:00:00Z',
            ],
            'seller' => ['name' => 'Demonstration Store', 'address' => '100 Market Street', 'city' => 'San Francisco', 'state' => 'CA', 'postcode' => '94103', 'country' => 'US', 'email' => 'seller@example.test'],
            'buyer' => ['name' => 'Demonstration Customer', 'address' => '200 Main Street', 'city' => 'Austin', 'state' => 'TX', 'postcode' => '78701', 'country' => 'US', 'email' => 'buyer@example.test'],
            'items' => $items,
            'tax_breakdown' => [
                ['label' => 'State rate fixture', 'rate' => 6.25, 'base' => 200, 'amount' => 12.50],
                ['label' => 'Local rate fixture', 'rate' => 2, 'base' => 200, 'amount' => 4],
            ],
            'totals' => ['subtotal' => 200, 'discount' => 10, 'shipping' => 10, 'tax' => 16.50, 'total' => 216.50],
            'branding' => self::build_branding($context),
            'colors' => self::build_colors($context),
            'watermark' => self::build_watermark($context),
        ];
    }

    private static function preview_document_type(array $context): string
    {
        $preview = isset($context['preview']) && is_array($context['preview'])
            ? $context['preview']
            : [];
        $type = self::string_value($preview, 'document_type', 'simplified_invoice');

        return in_array($type, ['generic_invoice', 'courtesy_document'], true) ? $type : 'simplified_invoice';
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
            . esc_html__('The Free preview template could not be loaded.', 'dacar-digital-facturas-bonitas')
            . '</p></section>';
    }

    private static function render_i18n_failure(string $error_code): string
    {
        return '<section class="notice notice-error"><p>'
            . esc_html__('The document language for the preview could not be prepared.', 'dacar-digital-facturas-bonitas')
            . ' (' . esc_html(sanitize_key($error_code)) . ')</p></section>';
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
