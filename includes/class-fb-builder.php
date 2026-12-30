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
        if (empty($payload)) { throw new \RuntimeException('local_builder_payload_empty'); }

        $context = is_string($context) && $context !== '' ? $context : 'pdf';
        if (isset($options['local_contract'])) {
            $record = $options['local_contract'];
            if (!is_array($record)) { throw new \RuntimeException('local_contract_invalid'); }
            FB_Local_Document_Contract::validate($record);
            $path = FB_Local_Document_Contract::template_path($record);
            $view = FB_Local_Document_View::project($payload, $record);
            $view['_fb_render_mode'] = 'local_dompdf';
            self::$last_render_contract = ['template_path' => $path, 'template_slug' => $record['template']['slug'],
                'template_sha256' => $record['template']['sha256'], 'template_sha256_verified' => true,
                'template_file_sha256' => hash_file('sha256', $path),
                'family_id' => $record['family'], 'render_mode' => 'local_dompdf', 'context' => $context];
            return self::build_free_html($view, [], $path, $context);
        }

        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        $template = isset($settings['active_template']) ? (string) $settings['active_template'] : 'minimal-free-v3';
        $template = class_exists(FB_Templates::class) ? FB_Templates::normalize_template_slug($template) : 'minimal-free-v3';
        if (array_key_exists('local_template', $options)) {
            if ($options['local_template'] !== 'minimal-free-v3') { throw new \RuntimeException('local_template_invalid'); }
            $template = 'minimal-free-v3';
        }
        $template_path = self::resolve_free_template_path($template, array_key_exists('local_template', $options));
        if (array_key_exists('local_template', $options) && $template_path === '') { throw new \RuntimeException('local_template_unavailable'); }

        $render_contract = class_exists(__NAMESPACE__ . '\\FB_Render_Switch')
            ? FB_Render_Switch::decide('free', ['slug' => $template], $context)
            : 'local_dompdf';
        $render_mode = is_array($render_contract)
            ? (string) ($render_contract['render_mode'] ?? ($render_contract['mode'] ?? 'local_dompdf'))
            : (string) $render_contract;

        $view = class_exists(__NAMESPACE__ . '\\FB_Payload_View')
            ? FB_Payload_View::from_payload($payload, isset($options['local_i18n']) ? ['local_i18n' => $options['local_i18n']] : [])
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
            throw new \RuntimeException('local_template_unavailable');
        }

        $render_context = $context;
        $dacar_fb_payload = $payload;

        ob_start();
        try { include $template_path; $html = ob_get_contents(); }
        finally { ob_end_clean(); }
        if (!is_string($html) || trim($html) === '' || stripos($html, '<html') === false || stripos($html, '<body') === false) {
            throw new \RuntimeException('local_builder_html_invalid');
        }
        return $html;
    }

    private static function resolve_free_template_path(string $template, bool $historical_local = false): string
    {
        $template = $historical_local ? 'minimal-free-v3'
            : (class_exists(FB_Templates::class) ? FB_Templates::normalize_template_slug($template) : 'minimal-free-v3');
        $path = defined('DACAR_FACTURAS_BONITAS_PATH')
            ? DACAR_FACTURAS_BONITAS_PATH . 'templates/plantillas/' . $template . '.php'
            : '';

        return is_string($path) && is_readable($path) ? $path : '';
    }
}
