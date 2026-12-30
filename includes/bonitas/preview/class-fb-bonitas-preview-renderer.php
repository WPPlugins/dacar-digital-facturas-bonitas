<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Preview_Renderer
{
    private const TEMPLATE = 'minimal-free-v3';
    private const FOOTER_TEXT = 'Factura creada con Facturas Bonitas by Dacar Digital';

    public static function render(array $settings = []): string
    {
        $birth_locale = FB_Local_Document_I18n::site_locale();
        $context = FB_Bonitas_Preview_Context::build($settings);
        $payload = self::build_preview_payload($context);
        $type = self::preview_document_type($context);
        $payload['currency'] = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'EUR';
        $payload['totals']['shipping_tax'] = 0;
        $payload['totals']['discount_tax'] = 0;
        $payload['seller']['country'] = FB_Store_Territory::resolve()['country'];
        if ($type === 'simplified_invoice') {
            foreach ($payload['items'] as &$item) { $item['unit_price'] = 10; $item['total'] = 10; $item['pricing_basis'] = 'tax_included'; }
            unset($item);
        }
        $decision = ['document_type' => $type];
        $payload = FB_Payload::normalize_document_payload($payload, ['source' => 'admin_preview', 'document_type' => $type]);
        // Use the same projection and checked template, without persisting or numbering.
        $record = FB_Local_Document_Contract::capture($payload, $decision, $context['settings'], $birth_locale);
        return FB_Builder::build($payload, 'preview', ['local_contract' => $record]);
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
            'editable' => false,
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
                'name' => 'Placebo',
                'vat' => 'B00000000',
                'address' => 'Calle Placebo 1',
                'postcode' => '28000',
                'city' => 'Madrid',
                'country' => 'ES',
                'email' => 'placebo@example.test',
            ],
            'buyer' => [
                'name' => 'Cliente Factura Normal Real',
                'tax_id' => 'B12345678',
                'address' => 'Calle Factura Normal 40',
                'postcode' => '28006',
                'city' => 'Madrid',
                'country' => 'ES',
                'email' => 'normal.final@example.test',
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
                'corporate_bg' => self::disabled_corporate_background(),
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

        return in_array($type, ['courtesy_document', 'generic_invoice'], true) ? $type : 'simplified_invoice';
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
            'logo' => [
                'id' => 0,
                'url' => '',
                'url_pdf' => '',
                'has_url' => false,
                'prepared' => false,
            ],
            'logo_text_size' => 'm',
        ];
    }

    private static function build_colors(array $context): array
    {
        $features = self::features($context);
        $colors = isset($features['colors']) && is_array($features['colors'])
            ? $features['colors']
            : (isset($context['colors']) && is_array($context['colors']) ? $context['colors'] : []);

        $bg = self::hex($colors['background'] ?? ($colors['bg_main'] ?? '#FFFFFF'), '#FFFFFF');
        $text = self::hex($colors['text'] ?? ($colors['text_main'] ?? '#000000'), '#000000');

        return [
            'mode' => 'palette_free',
            'bg_main' => $bg,
            'bg_main_raw' => $bg,
            'bg_secondary' => self::hex($colors['secondary_background'] ?? ($colors['bg_secondary'] ?? $bg), $bg),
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
            'font_family' => self::string_value($typography, 'font_family', 'inter'),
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
            'opacity' => 0.08,
            'size' => 48,
            'angle' => -18,
            'image' => [
                'id' => 0,
                'url' => '',
                'has_url' => false,
                'prepared' => false,
            ],
        ];
    }

    private static function disabled_corporate_background(): array
    {
        return [
            'enabled' => false,
            'type' => 'image',
            'image' => [],
            'opacity' => 0.10,
            'readability_mode' => 'safe',
            'text_color' => 'white',
        ];
    }

    private static function features(array $context): array
    {
        return isset($context['features']) && is_array($context['features']) ? $context['features'] : [];
    }

    private static function inject_free_dompdf_preview_geometry(string $html): string
    {
        if (
            stripos($html, 'data-fb-template="minimal-free-v3"') === false
            && stripos($html, "data-fb-template='minimal-free-v3'") === false
            && stripos($html, 'fbv3-invoice') === false
        ) {
            return $html;
        }

        $css = '<style id="fb-bonitas-free-dompdf-preview-geometry">
@media screen{
html,body{width:210mm;min-height:297mm;margin:0;overflow:hidden;}
body{padding:10mm 12mm 12mm 12mm;box-sizing:border-box;}
.fbv3-invoice{width:100%;max-width:none;margin:0;}
.fb-bonitas-preview-free-watermark{position:fixed;left:50%;top:54%;z-index:1;pointer-events:none;text-align:center;transform:translate(-50%,-50%) rotate(-18deg);max-width:none;width:max-content;color:#F2FAFE;font-size:44px;line-height:1;font-weight:800;letter-spacing:2px;text-transform:uppercase;white-space:nowrap;}
}
</style>';

        if (stripos($html, '</head>') !== false) {
            return str_ireplace('</head>', $css . "\n</head>", $html);
        }

        return $css . $html;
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
            . esc_html_x('The Free preview template could not be loaded.', 'plugin interface', 'dacar-digital-facturas-bonitas')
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

    private static function hex($value, string $fallback): string
    {
        $value = is_string($value) ? strtoupper(trim($value)) : '';
        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : $fallback;
    }
}
