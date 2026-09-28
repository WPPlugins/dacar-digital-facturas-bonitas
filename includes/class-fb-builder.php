<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Builder {

    private static $last_render_contract = [];

    public static function build($payload, $context = 'pdf', array $options = [])
    {
        $payload = is_array($payload) ? $payload : [];
        if (empty($payload)) {
            return '';
        }

        $context = is_string($context) && $context !== '' ? $context : 'pdf';
        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        $template = isset($settings['active_template']) ? (string) $settings['active_template'] : 'minimal-free-v3';
        $template = class_exists(FB_Templates::class) ? FB_Templates::normalize_template_slug($template) : 'minimal-free-v3';
        $template_path = self::resolve_free_template_path($template);

        $render_contract = class_exists(__NAMESPACE__ . '\\FB_Render_Switch')
            ? FB_Render_Switch::decide('free', ['slug' => $template], $context)
            : 'local_dompdf';
        $render_mode = is_array($render_contract)
            ? (string) ($render_contract['render_mode'] ?? ($render_contract['mode'] ?? 'local_dompdf'))
            : (string) $render_contract;

        $view = class_exists(__NAMESPACE__ . '\\FB_Payload_View')
            ? FB_Payload_View::from_payload($payload)
            : $payload;
        $view['_fb_template_meta'] = [
            'template_slug' => $template,
            'origin' => 'plantillas',
            'render_mode' => $render_mode,
            'pagination_mode' => 'none',
            'orientation' => 'portrait',
            'source' => 'free_local_template',
        ];
        $view['_fb_template_slug'] = $template;
        $view['_fb_template_origin'] = 'plantillas';
        $view['_fb_render_mode'] = $render_mode;

        self::$last_render_contract = [
            'template_path' => $template_path,
            'template_slug' => $template,
            'origin' => 'plantillas',
            'render_mode' => $render_mode,
            'template_meta' => $view['_fb_template_meta'],
            'context' => $context,
        ];

        return self::build_free_html($view, $settings, $template_path, $context);
    }

    public static function get_last_render_contract()
    {
        return self::$last_render_contract;
    }

    private static function build_free_html(array $payload, array $settings, string $template_path, string $context): string
    {
        if ($template_path === '' || !is_readable($template_path)) {
            return '<h2>' . esc_html__('No se encontro la plantilla Free.', 'dacar-digital-facturas-bonitas') . '</h2>';
        }

        $render_context = $context;

        ob_start();
        include $template_path;
        $html = ob_get_clean();

        return is_string($html) ? $html : '';
    }

    private static function resolve_free_template_path(string $template): string
    {
        $template = class_exists(FB_Templates::class) ? FB_Templates::normalize_template_slug($template) : 'minimal-free-v3';
        $path = defined('DACAR_FACTURAS_BONITAS_PATH')
            ? DACAR_FACTURAS_BONITAS_PATH . 'templates/plantillas/' . $template . '.php'
            : '';

        return is_string($path) && is_readable($path) ? $path : '';
    }
}
