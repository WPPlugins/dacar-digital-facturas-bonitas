<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Settings {

    public const OPTION_KEY = 'dacar_fb_settings';
    public const BONITAS_SCHEMA_VERSION = 1;
    public const PLAN_TIER_FREE = 'free';
    public const FONT_DEJAVU_SANS = 'dejavu_sans';
    public const COLOR_BG_WHITE = '#FFFFFF';
    public const COLOR_BG_SKY = '#A7D8F5';
    public const COLOR_TEXT_CARBON = '#222222';
    public const BACKGROUND_PRESET_PAPER_WHITE = 'paper_white';
    public const BACKGROUND_PRESET_SKY_BLUE = 'sky_blue';
    public const WATERMARK_TEXT_MAX_CHARS = 20;
    private static $numbering_validation_errors = [];

    public static function get()
    {
        $saved = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        $settings = self::sanitize($saved, self::get_defaults());
        // Old foreign installations were effectively courtesy, even when false was saved.
        // Reading settings never writes options, reserves numbers or changes documents.
        $country = class_exists(FB_Store_Territory::class) ? FB_Store_Territory::resolve() : [];
        if (empty($settings['document']['country_choice_version']) && ($country['country'] ?? '') !== 'ES') {
            $settings['document']['courtesy_enabled'] = true;
        }
        return $settings;
    }

    public static function update($data)
    {
        $current = self::get();
        $clean = self::sanitize($data);
        if (self::has_numbering_validation_errors()) {
            return $current;
        }
        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $clean, false);
        }

        return $clean;
    }

    public static function sanitize($input, $base = null)
    {
        self::$numbering_validation_errors = [];
        $defaults = self::get_defaults();
        if (!is_array($input)) {
            return self::canonicalize([], $defaults);
        }

        if ($base === null) {
            $saved = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
            $base = is_array($saved) ? $saved : [];
        } elseif (!is_array($base)) {
            $base = [];
        }

        $canonical_base = self::canonicalize($base, $defaults);
        return self::canonicalize($input, $canonical_base);
    }

    private static function canonicalize(array $input, array $base): array
    {
        $defaults = self::get_defaults();
        $clean = self::merge_recursive($defaults, $base);

        $clean['bonitas_schema_version'] = self::sanitize_bonitas_schema_version(
            $input['bonitas_schema_version'] ?? ($base['bonitas_schema_version'] ?? $defaults['bonitas_schema_version'])
        );

        $base_seller = isset($base['seller']) && is_array($base['seller']) ? $base['seller'] : [];
        $input_seller = isset($input['seller']) && is_array($input['seller']) ? $input['seller'] : [];
        $seller_source = array_replace($defaults['seller'], $base_seller, $input_seller);
        $clean['seller'] = $defaults['seller'];
        foreach ($defaults['seller'] as $key => $value) {
            $source = $seller_source[$key] ?? $value;
            $clean['seller'][$key] = $key === 'email' ? self::email($source) : self::text($source);
        }

        $fiscal_defaults = $defaults['fiscal'];
        $fiscal_base = isset($base['fiscal']) && is_array($base['fiscal'])
            ? array_replace_recursive($fiscal_defaults, $base['fiscal'])
            : $fiscal_defaults;
        $fiscal_input = isset($input['fiscal']) && is_array($input['fiscal']) ? $input['fiscal'] : [];
        $fiscal_source = array_replace_recursive($fiscal_base, $fiscal_input);
        $fiscal_country = strtoupper(self::text($fiscal_source['country'] ?? ''));
        $fiscal_country = preg_replace('/[^A-Z]/', '', $fiscal_country);
        $fiscal_country = strlen($fiscal_country) === 2 ? $fiscal_country : '';
        $simplified_limit_mode = self::key($fiscal_source['simplified_limit_mode'] ?? 'general');
        if (!in_array($simplified_limit_mode, ['general', 'authorized_activity'], true)) {
            $simplified_limit_mode = 'general';
        }
        $clean['fiscal'] = [
            'country' => $fiscal_country,
            'simplified_limit_mode' => $simplified_limit_mode,
        ];

        $clean['active_template'] = 'minimal-free-v3';

        $base_branding = isset($base['branding']) && is_array($base['branding']) ? $base['branding'] : [];
        $input_branding = isset($input['branding']) && is_array($input['branding']) ? $input['branding'] : [];
        $branding = array_replace($defaults['branding'], $base_branding, $input_branding);
        $align = self::key($branding['align'] ?? 'left');
        $clean['branding'] = [
            'logo_mode' => 'text',
            'text' => self::text($branding['text'] ?? ''),
            'align' => in_array($align, ['left', 'center'], true) ? $align : 'left',
        ];

        $base_colors = isset($base['colors']) && is_array($base['colors']) ? $base['colors'] : [];
        $input_colors = isset($input['colors']) && is_array($input['colors']) ? $input['colors'] : [];
        $clean['colors'] = [
            'background_preset' => self::resolve_background_preset($input_colors, $base_colors),
            'text_main' => self::COLOR_TEXT_CARBON,
        ];

        $clean['typography'] = ['font_family' => self::FONT_DEJAVU_SANS];
        $clean['font_family'] = self::FONT_DEJAVU_SANS;
        $clean['font_emisor'] = self::FONT_DEJAVU_SANS;
        $clean['font_cliente'] = self::FONT_DEJAVU_SANS;
        $clean['font_tabla'] = self::FONT_DEJAVU_SANS;
        $clean['font_totales'] = self::FONT_DEJAVU_SANS;

        $base_watermark = isset($base['watermark']) && is_array($base['watermark']) ? $base['watermark'] : [];
        $input_watermark = isset($input['watermark']) && is_array($input['watermark']) ? $input['watermark'] : [];
        $watermark = array_replace($defaults['watermark'], $base_watermark, $input_watermark);
        $type = self::key($watermark['type'] ?? 'none');
        if (!in_array($type, ['none', 'text'], true)) {
            $type = 'none';
        }
        $watermark_text = self::normalize_watermark_text(self::text($watermark['text'] ?? ''));
        $clean['watermark'] = [
            'enabled' => !empty($watermark['enabled']) && $type === 'text' && $watermark_text !== '',
            'type' => $type,
            'mode' => 'standard',
            'text' => $watermark_text,
        ];

        $clean['numbering'] = self::sanitize_numbering();

        $document_defaults = $defaults['document'];
        $base_document = isset($base['document']) && is_array($base['document'])
            ? $base['document']
            : [];
        $input_document = isset($input['document']) && is_array($input['document'])
            ? $input['document']
            : [];
        $document_source = array_replace($document_defaults, $base_document, $input_document);
        $clean['document'] = [
            'title' => self::text($document_source['title'] ?? ''),
            'number_custom' => self::text($document_source['number_custom'] ?? ''),
            'mode' => 'legal_invoice',
            'courtesy_enabled' => self::resolve_courtesy_enabled($input_document, $base_document),
            'country_choice_version' => !empty($document_source['country_choice_version']) ? 1 : 0,
        ];

        $clean['mode'] = 'standalone';
        $clean['table_lines'] = 'yes';
        $clean['table_line_color'] = '#dddddd';
        $clean['table_line_width'] = 1;
        $clean['totals_style'] = 'normal';
        $clean['totals_color'] = '#000000';
        $clean['watermark_enabled'] = 'no';
        $clean['footer'] = [];
        $clean['footer_text'] = '';

        return self::clamp_by_capabilities($clean);
    }

    public static function get_plan_tier()
    {
        return self::PLAN_TIER_FREE;
    }

    public static function allowed_fonts_for_mode($mode = null)
    {
        return [self::FONT_DEJAVU_SANS];
    }

    public static function get_defaults()
    {
        return [
            'mode' => 'standalone',
            'bonitas_schema_version' => self::BONITAS_SCHEMA_VERSION,
            'active_template' => 'minimal-free-v3',
            'seller' => [
                'name' => '',
                'vat' => '',
                'address' => '',
                'city' => '',
                'state' => '',
                'postcode' => '',
                'country' => '',
                'phone' => '',
                'email' => '',
            ],
            'font_family' => self::FONT_DEJAVU_SANS,
            'typography' => [
                'font_family' => self::FONT_DEJAVU_SANS,
            ],
            'font_emisor' => self::FONT_DEJAVU_SANS,
            'font_cliente' => self::FONT_DEJAVU_SANS,
            'font_tabla' => self::FONT_DEJAVU_SANS,
            'font_totales' => self::FONT_DEJAVU_SANS,
            'colors' => [
                'background_preset' => self::BACKGROUND_PRESET_PAPER_WHITE,
                'text_main' => self::COLOR_TEXT_CARBON,
            ],
            'branding' => [
                'logo_mode' => 'text',
                'text' => '',
                'align' => 'left',
            ],
            'table_lines' => 'yes',
            'table_line_color' => '#dddddd',
            'table_line_width' => 1,
            'totals_style' => 'normal',
            'totals_color' => '#000000',
            'footer_text' => '',
            'footer' => [
                'mode' => 'default',
                'text' => '',
                'url' => '',
            ],
            'document' => [
                'title' => '',
                'number_custom' => '',
                'mode' => 'legal_invoice',
                'courtesy_enabled' => false,
                'country_choice_version' => 0,
            ],
            'fiscal' => [
                'country' => '',
                'simplified_limit_mode' => 'general',
            ],
            'numbering' => [
                'simplificada' => [
                    'prefix' => 'FSFR/',
                    'padding' => 4,
                ],
                'courtesy' => [
                    'prefix' => 'DCFR/',
                    'padding' => 4,
                ],
            ],
            'watermark_enabled' => 'no',
            'watermark' => [
                'enabled' => false,
                'type' => 'none',
                'mode' => 'standard',
                'text' => '',
            ],
        ];
    }

    private static function clamp_by_capabilities(array $settings): array
    {
        $settings['active_template'] = 'minimal-free-v3';
        $settings['branding'] = [
            'logo_mode' => 'text',
            'text' => self::text($settings['branding']['text'] ?? ''),
            'align' => in_array(($settings['branding']['align'] ?? ''), ['left', 'center'], true)
                ? $settings['branding']['align']
                : 'left',
        ];

        $settings['colors'] = [
            'background_preset' => self::normalize_background_preset(
                $settings['colors']['background_preset'] ?? self::BACKGROUND_PRESET_PAPER_WHITE
            ),
            'text_main' => self::COLOR_TEXT_CARBON,
        ];

        $settings['font_family'] = self::FONT_DEJAVU_SANS;
        $settings['typography'] = ['font_family' => self::FONT_DEJAVU_SANS];
        $settings['font_emisor'] = self::FONT_DEJAVU_SANS;
        $settings['font_cliente'] = self::FONT_DEJAVU_SANS;
        $settings['font_tabla'] = self::FONT_DEJAVU_SANS;
        $settings['font_totales'] = self::FONT_DEJAVU_SANS;

        $watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : [];
        $type = self::key($watermark['type'] ?? 'none');
        if (!in_array($type, ['none', 'text'], true)) {
            $type = 'none';
        }
        $text = self::normalize_watermark_text(self::text($watermark['text'] ?? ''));
        $settings['watermark'] = [
            'enabled' => !empty($watermark['enabled']) && $type === 'text' && $text !== '',
            'type' => $type,
            'mode' => 'standard',
            'text' => $text,
        ];
        unset($settings['watermark_opacity']);
        $settings['footer'] = [];
        $settings['footer_text'] = '';

        return $settings;
    }

    private static function sanitize_numbering(): array
    {
        return [
            'simplificada' => ['prefix' => 'FSFR/', 'padding' => 4],
            'courtesy' => ['prefix' => 'DCFR/', 'padding' => 4],
        ];
    }

    public static function numbering_validation_errors(): array
    {
        return self::$numbering_validation_errors;
    }

    public static function has_numbering_validation_errors(): bool
    {
        return self::$numbering_validation_errors !== [];
    }

    private static function merge_recursive(array $defaults, array $saved): array
    {
        foreach ($saved as $key => $value) {
            if (is_array($value) && isset($defaults[$key]) && is_array($defaults[$key])) {
                $defaults[$key] = self::merge_recursive($defaults[$key], $value);
            } elseif (array_key_exists($key, $defaults)) {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }

    private static function resolve_courtesy_enabled(array $input_document, array $saved_document): bool
    {
        if (array_key_exists('courtesy_enabled', $input_document)) {
            return self::boolean_value($input_document['courtesy_enabled']);
        }
        if (array_key_exists('courtesy_enabled', $saved_document)) {
            return self::boolean_value($saved_document['courtesy_enabled']);
        }

        $legacy_mode = $input_document['mode'] ?? ($saved_document['mode'] ?? '');
        return self::key($legacy_mode) === 'courtesy_document';
    }

    private static function boolean_value($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }
        if (!is_string($value)) {
            return false;
        }

        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    private static function sanitize_bonitas_schema_version($value): int
    {
        $version = is_numeric($value) ? (int) $value : self::BONITAS_SCHEMA_VERSION;
        return $version === self::BONITAS_SCHEMA_VERSION ? $version : self::BONITAS_SCHEMA_VERSION;
    }

    private static function text($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return function_exists('sanitize_text_field') ? sanitize_text_field($value) : trim($value);
    }

    private static function email($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $value = (string) $value;
        $email = function_exists('sanitize_email')
            ? sanitize_email($value)
            : (string) filter_var($value, FILTER_SANITIZE_EMAIL);

        if ($email === '') {
            return '';
        }

        $valid = function_exists('is_email')
            ? is_email($email) !== false
            : filter_var($email, FILTER_VALIDATE_EMAIL) !== false;

        return $valid ? $email : '';
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $value));
    }

    public static function normalize_background_preset($value): string
    {
        $preset = self::background_preset_from_value($value);
        return $preset ?? self::BACKGROUND_PRESET_PAPER_WHITE;
    }

    public static function background_preset_composition($preset): array
    {
        $preset = self::normalize_background_preset($preset);
        if ($preset === self::BACKGROUND_PRESET_SKY_BLUE) {
            return [
                'page_background' => self::COLOR_BG_SKY,
                'muted_text' => '#5A6470',
                'soft_text' => '#46515C',
                'party_border' => '#D3ECFA',
                'header_rule' => '#C4E4F6',
                'row_rule' => '#BFE0F2',
                'footer_rule' => '#C8E6F7',
                'watermark' => '#F2FAFE',
            ];
        }

        return [
            'page_background' => self::COLOR_BG_WHITE,
            'muted_text' => '#666666',
            'soft_text' => '#555555',
            'party_border' => '#E0E0E0',
            'header_rule' => '#D8D8D8',
            'row_rule' => '#EEEEEE',
            'footer_rule' => '#DEDEDE',
            'watermark' => '#F1F2F4',
        ];
    }

    private static function resolve_background_preset(array $input_colors, array $saved_colors): string
    {
        $candidates = [
            $input_colors['background_preset'] ?? null,
            $saved_colors['background_preset'] ?? null,
            $input_colors['bg_main_raw'] ?? ($input_colors['bg_main'] ?? null),
            $saved_colors['bg_main_raw'] ?? ($saved_colors['bg_main'] ?? null),
        ];

        foreach ($candidates as $candidate) {
            $preset = self::background_preset_from_value($candidate);
            if ($preset !== null) {
                return $preset;
            }
        }

        return self::BACKGROUND_PRESET_PAPER_WHITE;
    }

    private static function background_preset_from_value($value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);
        $key = strtolower($value);
        if (in_array($key, [self::BACKGROUND_PRESET_PAPER_WHITE, self::BACKGROUND_PRESET_SKY_BLUE], true)) {
            return $key;
        }

        $legacy = strtoupper($value);
        if ($legacy === self::COLOR_BG_WHITE) {
            return self::BACKGROUND_PRESET_PAPER_WHITE;
        }
        if ($legacy === self::COLOR_BG_SKY) {
            return self::BACKGROUND_PRESET_SKY_BLUE;
        }

        return null;
    }

    private static function truncate_text(string $value, int $limit): string
    {
        if ($limit <= 0) {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }

        return substr($value, 0, $limit);
    }

    private static function normalize_watermark_text(string $value): string
    {
        $value = function_exists('mb_strtoupper')
            ? mb_strtoupper($value, 'UTF-8')
            : strtoupper($value);

        return self::truncate_text($value, self::WATERMARK_TEXT_MAX_CHARS);
    }
}
