<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Settings {

    public const OPTION_KEY = 'dacar_fb_settings';
    public const BONITAS_SCHEMA_VERSION = 1;
    public const PLAN_TIER_FREE = 'free';
    public const PLAN_TIER_BASIC = 'basic';
    public const PLAN_TIER_PRO = 'pro';
    public const PLAN_TIER_PROPLUS = 'proplus';
    public const FONT_INTER = 'inter';
    public const FONT_MONTSERRAT = 'montserrat';
    public const FONT_PLAYFAIR = 'playfair-display';
    public const FONT_SOURCE_SANS_3 = 'source-sans-3';
    public const FONT_MERRIWEATHER = 'merriweather';
    public const FONT_ROBOTO = 'roboto';
    public const FONT_OSWALD = 'oswald';
    public const FONT_LATO = 'lato';
    public const FONT_EB_GARAMOND = 'eb-garamond';
    public const COLOR_BG_WHITE = '#FFFFFF';
    public const COLOR_BG_SALMON = '#F6A98A';
    public const COLOR_BG_GREEN = '#7BC4A4';
    public const COLOR_BG_SKY = '#A7D8F5';
    public const COLOR_TEXT_CARBON = '#000000';
    public const WATERMARK_TEXT_MAX_CHARS = 20;
    private static $numbering_validation_errors = [];

    public static function get()
    {
        self::$numbering_validation_errors = [];
        $defaults = self::get_defaults();
        $saved = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        if (!is_array($saved)) {
            $saved = [];
        }

        // Preserve the published local preset when no current explicit color exists.
        if (!isset($saved['colors']['bg_main']) && isset($saved['colors']['background_preset'])) {
            $saved['colors']['bg_main'] = $saved['colors']['background_preset'] === 'sky_blue' ? self::COLOR_BG_SKY : self::COLOR_BG_WHITE;
        }
        $settings = self::merge_recursive($defaults, $saved);
        $saved_document = isset($saved['document']) && is_array($saved['document'])
            ? $saved['document']
            : [];
        $settings['document']['courtesy_enabled'] = self::resolve_courtesy_enabled([], $saved_document);
        $settings['document']['mode'] = 'legal_invoice';
        $tier = class_exists(FB_Plan::class) ? self::key((string) FB_Plan::resolve_tier()) : self::PLAN_TIER_FREE;
        if (FB_Store_Territory::resolve()['country'] !== 'ES') {
            $settings['document']['courtesy_enabled'] = true;
        }
        if ($tier !== '' && $tier !== self::PLAN_TIER_FREE) {
            foreach (['simplificada' => 'FS/', 'normal' => 'FN/', 'rectificativa' => 'FR/', 'courtesy' => 'DC/'] as $line => $default_prefix) {
                $stored = FB_Numbering_Series::canonicalize($settings['numbering'][$line]['prefix'] ?? '', false);
                $free_series = ['simplificada' => 'FSFR', 'courtesy' => 'DCFR'][$line] ?? '';
                if (!empty($stored['ok']) && $stored['series'] !== $free_series
                    && FB_Numbering_Series::has_reserved_root((string) $stored['series'])) {
                    $settings['numbering'][$line]['prefix'] = $default_prefix;
                }
            }
        }
        $settings['numbering'] = self::sanitize_numbering([], (array) $settings['numbering']);

        return self::clamp_by_capabilities($settings);
    }

    /** A single readiness rule for the submitted form and the effective store profile. */
    public static function missing_issuer_fields($seller): array
    {
        $missing = [];
        foreach (['name', 'vat', 'address', 'city', 'state', 'postcode', 'country'] as $field) {
            $value = is_array($seller) ? ($seller[$field] ?? null) : null;
            if (!is_string($value) || !preg_match('/[^\s\p{Z}\p{Cf}]/u', self::text($value))) {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    public static function issuer_ready(): bool
    {
        return self::missing_issuer_fields(self::get()['seller'] ?? []) === [];
    }

    /** Other tabs can submit the unchanged legacy profile alongside their own settings. */
    public static function invalid_issuer_change($input): bool
    {
        return is_array($input) && array_key_exists('seller', $input)
            && self::missing_issuer_fields($input['seller']) !== []
            && $input['seller'] !== (self::get()['seller'] ?? []);
    }

    public static function update($data)
    {
        $current = self::get();
        if (self::invalid_issuer_change($data)) {
            return $current;
        }
        if (self::seller_email_update_error($data) !== null || !self::preserve_cloud_design_before_local_save($data)) {
            return $current;
        }
        $clean = self::sanitize($data);
        if (self::has_numbering_validation_errors()) {
            return $current;
        }
        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $clean, false);
        }

        return $clean;
    }

    public static function seller_email_update_error($settings): ?\WP_Error
    {
        $seller = is_array($settings) ? ($settings['seller'] ?? []) : [];
        if (!is_array($seller) || !array_key_exists('email', $seller)) {
            return null;
        }

        $submitted = $seller['email'];
        $email = is_string($submitted) ? trim($submitted) : $submitted;
        if ($email === '') {
            return null;
        }

        $validation = rest_validate_value_from_schema(
            $email,
            ['type' => 'string', 'format' => 'email'],
            _x('Email', 'plugin interface', 'dacar-digital-facturas-bonitas')
        );
        if (!is_wp_error($validation)) {
            return null;
        }

        // WordPress can pass the stored address back when another setting changes.
        $saved = get_option(self::OPTION_KEY, []);
        $stored_seller = is_array($saved) ? ($saved['seller'] ?? []) : [];
        if (is_string($submitted) && is_array($stored_seller) && $submitted === ($stored_seller['email'] ?? null)) {
            return null;
        }

        return $validation;
    }

    public static function update_visual(array $data)
    {
        $clean = self::sanitize($data);
        $stored = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        $current = is_array($stored) ? $stored : [];
        foreach (self::visual_keys() as $key) {
            if (array_key_exists($key, $clean)) {
                $current[$key] = $clean[$key];
            }
        }
        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $current, false);
        }
        return self::get();
    }

    public static function visual_keys(): array
    {
        return [
            'active_template',
            'branding',
            'colors',
            'typography',
            'font_family',
            'font_emisor',
            'font_cliente',
            'font_tabla',
            'font_totales',
            'footer',
            'footer_text',
            'watermark',
            'watermark_enabled',
            'watermark_opacity',
            'corporate_bg_enabled',
            'corporate_bg_image',
            'corporate_bg_opacity',
            'corporate_bg_mode',
            'corporate_bg_text_color',
        ];
    }

    public static function has_visual_layer_conflict(array $settings): bool
    {
        $watermark = isset($settings['watermark']) && is_array($settings['watermark'])
            ? $settings['watermark']
            : [];

        return !empty($watermark['enabled']) && !empty($settings['corporate_bg_enabled']);
    }

    public static function sanitize($input)
    {
        self::$numbering_validation_errors = [];
        $defaults = self::get_defaults();
        $input = is_array($input) ? $input : [];

        $saved = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        if (!is_array($saved)) {
            $saved = [];
        }
        $clean = self::merge_recursive($defaults, $saved);

        $clean['bonitas_schema_version'] = self::sanitize_bonitas_schema_version(
            $input['bonitas_schema_version'] ?? ($saved['bonitas_schema_version'] ?? $defaults['bonitas_schema_version'])
        );

        $input_seller = isset($input['seller']) && is_array($input['seller']) ? $input['seller'] : [];
        if (!is_array($clean['seller'])) {
            $clean['seller'] = $defaults['seller'];
        }
        foreach ($clean['seller'] as $key => $value) {
            $source = array_key_exists($key, $input_seller) ? $input_seller[$key] : $value;
            $clean['seller'][$key] = is_string($source) ? self::text($source) : '';
            if ($key === 'email' && is_string($source) && is_email(trim($source))) {
                $clean['seller'][$key] = trim($source);
            }
        }

        $fiscal_defaults = $defaults['fiscal'];
        $fiscal_saved = isset($saved['fiscal']) && is_array($saved['fiscal'])
            ? array_replace_recursive($fiscal_defaults, $saved['fiscal'])
            : $fiscal_defaults;
        $fiscal_input = isset($input['fiscal']) && is_array($input['fiscal']) ? $input['fiscal'] : [];
        $fiscal_source = array_replace_recursive($fiscal_saved, $fiscal_input);
        $fiscal_country = strtoupper(self::text($fiscal_source['country'] ?? 'ES'));
        if (preg_match('/^[A-Z]{2}$/', $fiscal_country) !== 1) {
            $saved_country = strtoupper(self::text($fiscal_saved['country'] ?? 'ES'));
            $fiscal_country = preg_match('/^[A-Z]{2}$/', $saved_country) === 1 ? $saved_country : 'ES';
        }
        $simplified_limit_mode = self::key($fiscal_source['simplified_limit_mode'] ?? 'general');
        if (!in_array($simplified_limit_mode, ['general', 'authorized_activity'], true)) {
            $simplified_limit_mode = 'general';
        }
        $clean['fiscal'] = [
            'country' => $fiscal_country,
            'simplified_limit_mode' => $simplified_limit_mode,
        ];

        if (isset($input['active_template'])) {
            $clean['active_template'] = self::key($input['active_template']);
        }

        $branding_defaults = $defaults['branding'];
        $saved_branding = isset($saved['branding']) && is_array($saved['branding']) ? $saved['branding'] : [];
        $input_branding = isset($input['branding']) && is_array($input['branding']) ? $input['branding'] : [];
        $branding_source = array_replace_recursive($branding_defaults, $saved_branding, $input_branding);
        $clean['branding'] = self::sanitize_branding($branding_source, $branding_defaults);

        if (!isset($saved['colors']['bg_main']) && isset($saved['colors']['background_preset'])) {
            $saved['colors']['bg_main'] = $saved['colors']['background_preset'] === 'sky_blue' ? self::COLOR_BG_SKY : self::COLOR_BG_WHITE;
        }
        $colors_defaults = $defaults['colors'];
        $saved_colors = isset($saved['colors']) && is_array($saved['colors'])
            ? array_merge($colors_defaults, $saved['colors'])
            : $colors_defaults;
        $colors_source = isset($input['colors']) && is_array($input['colors'])
            ? $input['colors']
            : $saved_colors;
        $clean['colors'] = self::sanitize_colors($colors_source, $colors_defaults);

        $typography_defaults = $defaults['typography'];
        $saved_typography = isset($saved['typography']) && is_array($saved['typography']) ? $saved['typography'] : [];
        $input_typography = isset($input['typography']) && is_array($input['typography']) ? $input['typography'] : [];
        $has_saved_typography_font = !empty($saved_typography['font_family']);
        $has_input_typography_font = !empty($input_typography['font_family']);
        $typography_source = array_replace_recursive($typography_defaults, $saved_typography, $input_typography);
        if (!$has_input_typography_font && !$has_saved_typography_font && isset($input['font_family'])) {
            $typography_source['font_family'] = $input['font_family'];
        }
        if (!$has_input_typography_font && !$has_saved_typography_font && !isset($input['font_family']) && isset($saved['font_family'])) {
            $typography_source['font_family'] = $saved['font_family'];
        }
        $clean['typography'] = self::sanitize_typography($typography_source, $typography_defaults);
        $clean['font_family'] = $clean['typography']['font_family'];

        $watermark_defaults = $defaults['watermark'];
        $saved_watermark = isset($saved['watermark']) && is_array($saved['watermark']) ? $saved['watermark'] : [];
        $input_watermark = isset($input['watermark']) && is_array($input['watermark']) ? $input['watermark'] : [];
        $watermark_source = array_replace_recursive($watermark_defaults, $saved_watermark, $input_watermark);
        $clean['watermark'] = self::sanitize_watermark($watermark_source, $watermark_defaults);

        $clean = self::sanitize_corporate_background($input, $saved, $defaults, $clean);

        $saved_numbering = isset($saved['numbering']) && is_array($saved['numbering'])
            ? $saved['numbering']
            : [];
        $input_numbering = isset($input['numbering']) && is_array($input['numbering'])
            ? $input['numbering']
            : [];
        $numbering_saved = array_replace_recursive($defaults['numbering'], $saved_numbering);
        $clean['numbering'] = self::sanitize_numbering($input_numbering, $numbering_saved);

        $document_defaults = $defaults['document'];
        $saved_document = isset($saved['document']) && is_array($saved['document'])
            ? $saved['document']
            : [];
        $input_document = isset($input['document']) && is_array($input['document'])
            ? $input['document']
            : [];
        $document_source = array_replace($document_defaults, $saved_document, $input_document);
        $clean['document'] = [
            'title' => self::text($document_source['title'] ?? ''),
            'number_custom' => self::text($document_source['number_custom'] ?? ''),
            'mode' => 'legal_invoice',
            'courtesy_enabled' => self::resolve_courtesy_enabled($input_document, $saved_document),
            'country_choice_version' => !empty($document_source['country_choice_version']) ? 1 : 0,
            'pdf_output' => ($document_source['pdf_output'] ?? '') === 'minimal' ? 'minimal' : 'cloud',
        ];

        $footer_defaults = $defaults['footer'];
        $saved_footer = is_array($saved) && isset($saved['footer']) && is_array($saved['footer'])
            ? array_merge($footer_defaults, $saved['footer'])
            : $footer_defaults;
        $footer_source = isset($input['footer']) && is_array($input['footer'])
            ? $input['footer']
            : $saved_footer;

        $footer_mode = in_array($footer_source['mode'] ?? '', ['default', 'custom'], true)
            ? (string) $footer_source['mode']
            : $footer_defaults['mode'];
        $footer_editable = self::bonitas_footer_editable();
        $footer_limit = self::bonitas_footer_max_chars($footer_editable);
        $footer_text = self::sanitize_footer_text($footer_source['text'] ?? '', $footer_limit);
        $footer_url = self::sanitize_http_url($footer_source['url'] ?? '');

        if ($footer_mode !== 'custom') {
            $footer_text = '';
            $footer_url = '';
        }

        $clean['footer'] = array_merge(
            $footer_defaults,
            [
                'mode' => $footer_mode,
                'text' => $footer_text,
                'url' => $footer_url,
            ]
        );
        $clean['footer_text'] = $footer_mode === 'custom' ? $footer_text : '';

        $clean = self::clamp_by_capabilities($clean);
        // Capability projection belongs to get()/the renderer. Saving another
        // settings tab must not persist that projection over a cloud design.
        if (array_intersect_key($input, array_flip(self::visual_keys())) === []) {
            foreach (self::visual_keys() as $key) {
                if (array_key_exists($key, $saved)) {
                    $clean[$key] = $saved[$key];
                }
            }
        }
        return $clean;
    }

    /** Preserve a cloud design before the local editor replaces its cache. */
    public static function preserve_cloud_design_before_local_save($input): bool
    {
        if (!is_array($input) || !in_array(self::get_plan_tier(), ['free', 'blocked', 'degraded'], true)
            || array_intersect_key($input, array_flip(self::visual_keys())) === []) {
            return true;
        }
        $saved = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        if (!is_array($saved) || !in_array($saved['active_template'] ?? '', [
            'basic-normal-01', 'basic-normal-02', 'basic-normal-03', 'basic-normal-04',
        ], true)) {
            return true;
        }
        $draft = __NAMESPACE__ . '\\FB_Bonitas_Visual_Draft';
        $sync = __NAMESPACE__ . '\\FB_Bonitas_Visual_Sync_State';
        if (class_exists($draft) && ($draft::read() !== []
            || $draft::save($saved, class_exists($sync) ? (string) ($sync::read()['last_synced_config_hash'] ?? '') : '', 'legacy_ambiguous'))) {
            return true;
        }
        if (function_exists('add_settings_error')) {
            add_settings_error(self::OPTION_KEY, 'fb_visual_draft_preservation_failed',
                _x('Local settings were not saved because the previous cloud design could not be preserved. Please try again.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'error');
        }
        return false;
    }

    public static function get_plan_tier()
    {
        return class_exists(FB_Plan::class) ? (string) FB_Plan::resolve_tier() : self::PLAN_TIER_FREE;
    }

    public static function allowed_fonts_for_mode($mode = null)
    {
        $mode = is_string($mode) ? sanitize_key($mode) : 'fixed';
        if ($mode === 'catalog_8') {
            return [
                self::FONT_INTER,
                self::FONT_MONTSERRAT,
                self::FONT_PLAYFAIR,
                self::FONT_SOURCE_SANS_3,
                self::FONT_MERRIWEATHER,
                self::FONT_ROBOTO,
                self::FONT_OSWALD,
                self::FONT_LATO,
            ];
        }

        if ($mode === 'catalog_full') {
            return [
                self::FONT_INTER,
                self::FONT_MONTSERRAT,
                self::FONT_PLAYFAIR,
                self::FONT_SOURCE_SANS_3,
                self::FONT_MERRIWEATHER,
                self::FONT_ROBOTO,
                self::FONT_OSWALD,
                self::FONT_LATO,
                self::FONT_EB_GARAMOND,
            ];
        }

        return [self::FONT_INTER];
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
            'font_family' => self::FONT_INTER,
            'typography' => [
                'font_family' => self::FONT_INTER,
            ],
            'font_emisor' => self::FONT_INTER,
            'font_cliente' => self::FONT_INTER,
            'font_tabla' => self::FONT_INTER,
            'font_totales' => self::FONT_INTER,
            'colors' => [
                'mode' => 'palette_free',
                'bg_main' => self::COLOR_BG_WHITE,
                'bg_main_raw' => self::COLOR_BG_WHITE,
                'bg_secondary' => '#F5F7FA',
                'text_main' => self::COLOR_TEXT_CARBON,
                'bg_intensity' => 'soft',
            ],
            'branding' => [
                'logo_mode' => 'text',
                'text' => '',
                'align' => 'left',
                'logo_text_size' => 'm',
                'logo_image_size' => 'm',
                'logo_fit' => 'contain',
                'logo_text_weight' => 'semibold',
                'logo_on_corporate_background' => false,
                'logo' => self::asset_defaults(),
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
                'pdf_output' => 'cloud',
            ],
            'fiscal' => [
                'country' => 'ES',
                'simplified_limit_mode' => 'general',
            ],
            'numbering' => [
                'simplificada' => [
                    'prefix' => 'FS/',
                    'padding' => 6,
                ],
                'normal' => [
                    'prefix' => 'FN/',
                    'padding' => 6,
                    'enable_on_request' => false,
                    'allow_substitution_from_simplified' => false,
                    'recapitulativa_enabled' => false,
                    'flags_initialized' => true,
                ],
                'rectificativa' => [
                    'prefix' => 'FR/',
                    'padding' => 6,
                    'manual_enabled' => false,
                    'flags_initialized' => true,
                    'rectification_type' => 'R4',
                    'rectification_mode' => 'S',
                ],
                'courtesy' => [
                    'prefix' => 'DC/',
                    'padding' => 6,
                ],
            ],
            'watermark_enabled' => 'no',
            'watermark_opacity' => 10,
            'watermark' => [
                'enabled' => false,
                'type' => 'text',
                'mode' => 'standard',
                'text' => '',
                'opacity' => 0.08,
                'size' => 48,
                'angle' => -30,
                'image' => self::asset_defaults(),
            ],
            'corporate_bg_enabled' => false,
            'corporate_bg_image' => self::asset_defaults(),
            'corporate_bg_opacity' => 10,
            'corporate_bg_mode' => 'safe',
            'corporate_bg_text_color' => 'white',
        ];
    }

    private static function clamp_by_capabilities(array $settings): array
    {
        $tier = class_exists(FB_Plan::class) ? (string) FB_Plan::resolve_tier() : self::PLAN_TIER_FREE;
        $settings['colors']['mode'] = self::resolve_colors_mode();
        $settings['active_template'] = class_exists(FB_Capability_Contract::class)
            ? FB_Capability_Contract::normalize_template_slug($settings['active_template'] ?? '', $tier)
            : 'minimal-free-v3';
        if (!self::typography_user_selectable()) {
            $settings['font_family'] = self::FONT_INTER;
            $settings['typography']['font_family'] = self::FONT_INTER;
        }
        $font_family = isset($settings['typography']['font_family']) ? (string) $settings['typography']['font_family'] : self::FONT_INTER;
        $settings['font_emisor'] = $font_family;
        $settings['font_cliente'] = $font_family;
        $settings['font_tabla'] = $font_family;
        $settings['font_totales'] = $font_family;
        if (self::resolve_colors_mode() === 'palette_free') {
            $allowed_free_colors = [self::COLOR_BG_WHITE, self::COLOR_BG_SKY];
            $bg_main = isset($settings['colors']['bg_main'])
                ? strtoupper((string) $settings['colors']['bg_main'])
                : self::COLOR_BG_WHITE;
            if (!in_array($bg_main, $allowed_free_colors, true)) {
                $bg_main = self::COLOR_BG_WHITE;
            }
            $settings['colors']['bg_main'] = $bg_main;
            $settings['colors']['bg_main_raw'] = $bg_main;
            $settings['colors']['bg_secondary'] = $bg_main;
            $settings['colors']['text_main'] = self::COLOR_TEXT_CARBON;
            $settings['colors']['bg_intensity'] = 'soft';
        }
        if (!self::bonitas_capability_enabled('logo_image')) {
            $settings['branding']['logo_mode'] = 'text';
            $settings['branding']['logo']['id'] = 0;
            $settings['branding']['logo']['url'] = '';
            $settings['branding']['logo_fit'] = 'contain';
        }
        if (!self::bonitas_capability_enabled('logo_on_corporate_background') || empty($settings['corporate_bg_enabled'])) {
            $settings['branding']['logo_on_corporate_background'] = false;
        }
        if (!self::bonitas_footer_editable()) {
            $settings['footer']['mode'] = 'default';
            $settings['footer']['text'] = '';
            $settings['footer']['url'] = '';
            $settings['footer_text'] = '';
        }
        $settings['watermark']['text'] = self::normalize_watermark_text(
            self::text($settings['watermark']['text'] ?? '')
        );
        if (!self::bonitas_capability_enabled('watermark_image')) {
            $settings['watermark']['type'] = 'text';
            $settings['watermark']['mode'] = 'standard';
            $settings['watermark']['opacity'] = self::get_defaults()['watermark']['opacity'];
            $settings['watermark']['image']['id'] = 0;
            $settings['watermark']['image']['url'] = '';
            $settings['watermark']['enabled'] = (($settings['watermark']['text'] ?? '') !== '');
        } elseif (!self::bonitas_capability_enabled('watermark_premium_mode')) {
            $settings['watermark']['mode'] = 'standard';
        }
        if (!self::bonitas_capability_enabled('corporate_background')) {
            $settings['corporate_bg_enabled'] = false;
            $settings['corporate_bg_image'] = self::get_defaults()['corporate_bg_image'];
            $settings['corporate_bg_opacity'] = self::get_defaults()['corporate_bg_opacity'];
            $settings['corporate_bg_mode'] = self::get_defaults()['corporate_bg_mode'];
            $settings['corporate_bg_text_color'] = self::get_defaults()['corporate_bg_text_color'];
        }

        return $settings;
    }

    private static function asset_defaults(): array
    {
        return [
            'id' => 0,
            'url' => '',
            'has_url' => false,
            'extension' => '',
            'status' => 'empty',
            'prepared' => false,
            'prepared_url' => '',
            'prepared_path' => '',
            'source_kind' => '',
            'source_size_key' => '',
            'source_width' => 0,
            'source_height' => 0,
            'source_size_bytes' => 0,
            'width' => 0,
            'height' => 0,
            'mime' => '',
            'size_bytes' => 0,
            'prepared_width' => 0,
            'prepared_height' => 0,
            'prepared_size_bytes' => 0,
            'prepared_policy_version' => '',
            'source_sha256' => '',
            'prepared_identity' => '',
            'prepared_sha256' => '',
            'prepared_mime' => '',
            'prepared_passes' => 0,
            'alpha_preserved' => false,
            'orientation_applied' => 1,
            'quality_strategy' => '',
            'original_url' => '',
            'remote_ref' => '',
            'remote_sha256' => '',
            'warnings' => [],
            'errors' => [],
        ];
    }

    public static function normalize_courtesy_numbering(array $input, array $fallback = []): array
    {
        $fallback_prefix = isset($fallback['prefix']) ? (string) $fallback['prefix'] : 'DC/';
        $fallback_padding = isset($fallback['padding']) ? (int) $fallback['padding'] : 6;
        $raw_prefix = isset($input['prefix']) ? (string) $input['prefix'] : $fallback_prefix;
        $raw_padding = $input['padding'] ?? $fallback_padding;

        $continues_free = self::continues_saved_series($raw_prefix, $fallback_prefix, 'DCFR');
        $normalized = FB_Numbering_Series::canonicalize($raw_prefix, !$continues_free);
        $valid_series = !empty($normalized['ok']);
        $valid_padding = filter_var($raw_padding, FILTER_VALIDATE_INT) !== false
            && (int) $raw_padding >= 6
            && (int) $raw_padding <= 12;

        if (!$valid_series) {
            $fallback_normalized = FB_Numbering_Series::canonicalize(
                $fallback_prefix,
                !self::continues_saved_series($fallback_prefix, $fallback_prefix, 'DCFR')
            );
            $series = !empty($fallback_normalized['ok']) ? $fallback_normalized['series'] : 'DC';
        } else {
            $series = $normalized['series'];
        }
        if (!$valid_padding) {
            $fallback_padding = max(6, min(12, $fallback_padding));
        }

        return [
            'ok' => $valid_series && $valid_padding,
            'prefix' => $series . '/',
            'series' => $series,
            'padding' => $valid_padding ? (int) $raw_padding : $fallback_padding,
            'error_code' => !$valid_series
                ? (string) ($normalized['error_code'] ?? 'fb_courtesy_series_invalid')
                : (!$valid_padding ? 'fb_courtesy_padding_invalid' : ''),
        ];
    }

    private static function sanitize_numbering(array $input, array $current): array
    {
        $clean = $current;
        $tier = class_exists(FB_Plan::class) ? self::key((string) FB_Plan::resolve_tier()) : self::PLAN_TIER_FREE;
        $is_free = $tier === '' || $tier === self::PLAN_TIER_FREE;
        if (class_exists(FB_Entitlement_Provider::class)) {
            $entitlement = FB_Entitlement_Provider::effective_entitlement();
            $billing_level = (string) ($entitlement['effective']['billing_level'] ?? '');
            if (in_array($billing_level, ['free', 'none', 'basic', 'pro', 'pro_plus'], true)) {
                $is_free = in_array($billing_level, ['free', 'none'], true);
            }
        }

        $simple_input = isset($input['simplificada']) && is_array($input['simplificada'])
            ? $input['simplificada']
            : [];
        $simple_prefix = $is_free
            ? 'FSFR/'
            : self::sanitize_numbering_series(
                $simple_input['prefix'] ?? ($clean['simplificada']['prefix'] ?? 'FS/'),
                $clean['simplificada']['prefix'] ?? 'FS/',
                'numbering.simplified.series',
                'FSFR'
            );
        $clean['simplificada']['prefix'] = $simple_prefix;
        $clean['simplificada']['padding'] = self::sanitize_numbering_padding(
            $simple_input['padding'] ?? ($clean['simplificada']['padding'] ?? 6)
        );

        if (FB_Module_Access::billing_ready()) {
            $clean = FB_Billing_Settings::numbering($input, $clean);
        }

        if ($is_free) {
            $clean['courtesy'] = ['prefix' => 'DCFR/', 'padding' => 6];
        } else {
            $courtesy_input = isset($input['courtesy']) && is_array($input['courtesy'])
                ? $input['courtesy']
                : (array) ($clean['courtesy'] ?? []);
            $normalized_courtesy = self::normalize_courtesy_numbering(
                $courtesy_input,
                (array) ($clean['courtesy'] ?? ['prefix' => 'DC/', 'padding' => 6])
            );
            $clean['courtesy'] = [
                'prefix' => $normalized_courtesy['prefix'],
                'padding' => $normalized_courtesy['padding'],
            ];
            if (empty($normalized_courtesy['ok'])) {
                self::record_numbering_error(
                    'numbering.courtesy.series',
                    (string) ($normalized_courtesy['error_code'] ?? 'fb_courtesy_numbering_invalid')
                );
            }
        }

        return $clean;
    }

    private static function continues_saved_series($value, string $previous, string $free_series): bool
    {
        if ($free_series === '') {
            return false;
        }
        $current = FB_Numbering_Series::canonicalize($value, false);
        $saved = FB_Numbering_Series::canonicalize($previous, false);
        return $current['series'] === $free_series && $saved['series'] === $free_series;
    }

    protected static function sanitize_numbering_series($value, string $fallback, string $field, string $free_series = ''): string
    {
        $normalized = FB_Numbering_Series::canonicalize($value, !self::continues_saved_series($value, $fallback, $free_series));
        if (!empty($normalized['ok'])) {
            return $normalized['prefix'];
        }

        self::record_numbering_error($field, (string) $normalized['error_code']);
        $previous = FB_Numbering_Series::canonicalize($fallback, !self::continues_saved_series($fallback, $fallback, $free_series));
        return !empty($previous['ok']) ? $previous['prefix'] : '';
    }

    public static function numbering_validation_errors(): array
    {
        return self::$numbering_validation_errors;
    }

    public static function has_numbering_validation_errors(): bool
    {
        return self::$numbering_validation_errors !== [];
    }

    private static function record_numbering_error(string $field, string $code): void
    {
        self::$numbering_validation_errors[$field] = $code !== '' ? $code : 'fb_numbering_series_invalid';
    }

    protected static function sanitize_numbering_padding($value): int
    {
        $padding = filter_var($value, FILTER_VALIDATE_INT);
        if ($padding === false) {
            return 6;
        }

        return max(6, min(12, (int) $padding));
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

    private static function sanitize_branding(array $branding_source, array $defaults): array
    {
        $logo_source = isset($branding_source['logo']) && is_array($branding_source['logo'])
            ? $branding_source['logo']
            : [];

        $logo_url = isset($logo_source['url']) && is_scalar($logo_source['url']) ? (string) $logo_source['url'] : '';

        $logo_asset = array_replace(
            $defaults['logo'],
            $logo_source,
            [
                'id' => self::absint_value($logo_source['id'] ?? 0),
                'url' => function_exists('esc_url_raw') ? esc_url_raw($logo_url) : trim($logo_url),
            ]
        );

        $branding = [
            'logo_mode' => self::allowed_value($branding_source['logo_mode'] ?? '', ['text', 'image'], $defaults['logo_mode']),
            'text' => self::sanitize_logo_text($branding_source['text'] ?? ''),
            'align' => self::allowed_value(self::key($branding_source['align'] ?? ''), ['left', 'center', 'right'], $defaults['align']),
            'logo_text_size' => self::sanitize_logo_size($branding_source['logo_text_size'] ?? '', $defaults['logo_text_size']),
            'logo_image_size' => self::sanitize_logo_size($branding_source['logo_image_size'] ?? '', $defaults['logo_image_size']),
            'logo_fit' => 'contain',
            'logo_text_weight' => self::allowed_value(self::key($branding_source['logo_text_weight'] ?? ''), ['regular', 'semibold', 'bold'], $defaults['logo_text_weight']),
            'logo_on_corporate_background' => !empty($branding_source['logo_on_corporate_background']),
            'logo' => $logo_asset,
        ];

        if (!self::bonitas_capability_enabled('logo_image')) {
            $branding['logo_mode'] = 'text';
            $branding['logo'] = $defaults['logo'];
        }

        if (!self::bonitas_capability_enabled('logo_size_preset')) {
            $branding['logo_text_size'] = $defaults['logo_text_size'];
            $branding['logo_image_size'] = $defaults['logo_image_size'];
        }

        if (!self::bonitas_capability_enabled('logo_fit_cover')) {
            $branding['logo_fit'] = $defaults['logo_fit'];
        }

        if (!self::bonitas_capability_enabled('logo_text_weight')) {
            $branding['logo_text_weight'] = $defaults['logo_text_weight'];
        }

        if (!self::bonitas_capability_enabled('logo_on_corporate_background')) {
            $branding['logo_on_corporate_background'] = false;
        }

        if ($branding['logo_mode'] === 'image') {
            $branding['logo'] = self::prepare_bonitas_asset('logo_image', (array) $branding['logo']);
        }

        return $branding;
    }

    private static function sanitize_watermark(array $watermark_source, array $defaults): array
    {
        $image_source = isset($watermark_source['image']) && is_array($watermark_source['image'])
            ? $watermark_source['image']
            : [];

        $image_url = isset($image_source['url']) && is_scalar($image_source['url']) ? (string) $image_source['url'] : '';

        $watermark_image = array_replace(
            $defaults['image'],
            $image_source,
            [
                'id' => self::absint_value($image_source['id'] ?? 0),
                'url' => function_exists('esc_url_raw') ? esc_url_raw($image_url) : trim($image_url),
            ]
        );

        $watermark = [
            'enabled' => !empty($watermark_source['enabled']),
            'type' => self::allowed_value(self::key($watermark_source['type'] ?? ''), ['none', 'text', 'image'], $defaults['type']),
            'mode' => self::normalize_watermark_mode($watermark_source['mode'] ?? $defaults['mode']),
            'text' => self::normalize_watermark_text(self::text($watermark_source['text'] ?? '')),
            'opacity' => self::sanitize_watermark_opacity($watermark_source['opacity'] ?? $defaults['opacity'], (float) $defaults['opacity']),
            'size' => self::sanitize_watermark_size($watermark_source['size'] ?? $defaults['size'], (int) $defaults['size']),
            'angle' => self::sanitize_watermark_angle($watermark_source['angle'] ?? $defaults['angle'], (int) $defaults['angle']),
            'image' => $watermark_image,
        ];

        if (!self::bonitas_capability_enabled('watermark_image')) {
            $watermark['type'] = 'text';
            $watermark['image'] = $defaults['image'];
            $watermark['mode'] = 'standard';
            $watermark['opacity'] = (float) $defaults['opacity'];
            $watermark['enabled'] = $watermark['text'] !== '';
        } else {
            if ($watermark['type'] === 'image') {
                $watermark['image'] = self::prepare_bonitas_asset('watermark_image', (array) $watermark['image']);
            }

            if ($watermark['type'] === 'text' && $watermark['text'] === '') {
                $watermark['enabled'] = false;
            }
        }

        if (!self::bonitas_capability_enabled('watermark_premium_mode')) {
            $watermark['mode'] = 'standard';
        }

        return $watermark;
    }

    private static function normalize_watermark_mode($value): string
    {
        $value = is_string($value) ? self::key($value) : '';
        if ($value === 'page') {
            return 'standard';
        }
        if ($value === 'products') {
            return 'premium';
        }

        return self::allowed_value($value, ['standard', 'premium'], 'standard');
    }

    private static function sanitize_corporate_background(array $input, array $saved, array $defaults, array $clean): array
    {
        $source = [
            'corporate_bg_enabled' => $saved['corporate_bg_enabled'] ?? $defaults['corporate_bg_enabled'],
            'corporate_bg_image' => isset($saved['corporate_bg_image']) && is_array($saved['corporate_bg_image'])
                ? $saved['corporate_bg_image']
                : $defaults['corporate_bg_image'],
            'corporate_bg_opacity' => $saved['corporate_bg_opacity'] ?? $defaults['corporate_bg_opacity'],
            'corporate_bg_mode' => $saved['corporate_bg_mode'] ?? $defaults['corporate_bg_mode'],
            'corporate_bg_text_color' => $saved['corporate_bg_text_color'] ?? $defaults['corporate_bg_text_color'],
        ];

        foreach ($source as $key => $value) {
            if (array_key_exists($key, $input)) {
                if ($key === 'corporate_bg_image') {
                    if (!is_array($input[$key])) {
                        continue;
                    }
                    $incoming = $input[$key];
                    if (array_key_exists('id', $incoming) && (!is_scalar($incoming['id'])
                        || !preg_match('/^\d+$/', (string) $incoming['id']))) {
                        continue;
                    }
                    if (isset($incoming['url']) && (!is_scalar($incoming['url'])
                        || ((string) $incoming['url'] !== '' && self::sanitize_http_url((string) $incoming['url']) === ''))) {
                        continue;
                    }
                    // Explicit removal must also drop prepared paths/remote refs.
                    $remove = array_key_exists('id', $incoming) && (string) $incoming['id'] === '0'
                        && array_key_exists('url', $incoming) && $incoming['url'] === '';
                    $source[$key] = $remove ? $defaults[$key] : array_replace((array) $value, $incoming);
                } elseif ($key === 'corporate_bg_opacity' && !is_numeric($input[$key])) {
                    continue;
                } elseif ($key === 'corporate_bg_mode' && !in_array($input[$key], ['safe', 'impact'], true)) {
                    continue;
                } elseif ($key === 'corporate_bg_text_color' && !in_array($input[$key], ['white', 'black'], true)) {
                    continue;
                } elseif ($key === 'corporate_bg_enabled' && !in_array($input[$key], [true, false, 0, 1, '0', '1'], true)) {
                    continue;
                } else {
                    $source[$key] = $input[$key];
                }
            }
        }

        $image = isset($source['corporate_bg_image']) && is_array($source['corporate_bg_image'])
            ? $source['corporate_bg_image']
            : $defaults['corporate_bg_image'];
        $image_url = isset($image['url']) && is_scalar($image['url']) ? (string) $image['url'] : '';

        $clean['corporate_bg_enabled'] = !empty($source['corporate_bg_enabled']) && self::bonitas_capability_enabled('corporate_background');
        $clean['corporate_bg_image'] = array_replace(
            $defaults['corporate_bg_image'],
            $image,
            [
                'id' => self::absint_value($image['id'] ?? 0),
                'url' => function_exists('esc_url_raw') ? esc_url_raw($image_url) : trim($image_url),
            ]
        );
        $clean['corporate_bg_opacity'] = max(0, min(100, (int) ($source['corporate_bg_opacity'] ?? $defaults['corporate_bg_opacity'])));

        $mode = self::key($source['corporate_bg_mode'] ?? '');
        $clean['corporate_bg_mode'] = in_array($mode, ['safe', 'impact'], true) ? $mode : 'safe';

        $text_color = self::key($source['corporate_bg_text_color'] ?? '');
        $clean['corporate_bg_text_color'] = in_array($text_color, ['white', 'black'], true) ? $text_color : 'white';

        if ($clean['corporate_bg_enabled']) {
            $clean['corporate_bg_image'] = self::prepare_bonitas_asset('corporate_background', $clean['corporate_bg_image']);
        }

        return $clean;
    }

    private static function sanitize_watermark_opacity($value, float $fallback): float
    {
        $opacity = is_numeric($value) ? (float) $value : $fallback;
        if ($opacity > 1) {
            $opacity = $opacity / 100;
        }

        return max(0, min(1, $opacity));
    }

    private static function sanitize_watermark_size($value, int $fallback): int
    {
        $size = self::absint_value($value);
        if ($size <= 0) {
            $size = $fallback;
        }

        return max(12, min(120, $size));
    }

    private static function sanitize_watermark_angle($value, int $fallback): int
    {
        $angle = is_numeric($value) ? (int) $value : $fallback;

        return max(-60, min(60, $angle));
    }

    private static function sanitize_logo_text($value): string
    {
        $value = self::text($value);
        $value = preg_replace('/\s+/u', ' ', trim($value));
        $value = preg_replace('/[^\p{L}\p{N}\s\&\%\$\€\+\@\#\.\,\:\;\/\\\\\-\_\(\)]/u', '', $value);
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));

        return self::truncate_text((string) $value, 18);
    }

    private static function sanitize_logo_size($value, string $fallback): string
    {
        $value = is_string($value) ? self::key($value) : '';
        if ($value === 'xl') {
            $value = 'l';
        }

        return self::allowed_value($value, ['s', 'm', 'l'], $fallback);
    }

    private static function allowed_value($value, array $allowed, string $fallback): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $fallback;
    }

    private static function sanitize_bonitas_schema_version($value): int
    {
        $version = is_numeric($value) ? (int) $value : self::BONITAS_SCHEMA_VERSION;
        return $version === self::BONITAS_SCHEMA_VERSION ? $version : self::BONITAS_SCHEMA_VERSION;
    }

    private static function absint_value($value): int
    {
        if (function_exists('absint')) {
            return absint($value);
        }

        return max(0, (int) $value);
    }

    protected static function text($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return sanitize_text_field($value);
    }

    public static function sanitize_footer_text($value, int $limit): string
    {
        if ($limit <= 0 || !is_scalar($value)) {
            return '';
        }

        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        if (function_exists('wp_check_invalid_utf8')) {
            $value = wp_check_invalid_utf8($value, true);
        }

        // Active elements lose both markup and contents. Remaining markup is
        // reduced to plain text while common block endings retain line intent.
        $value = preg_replace(
            '@<(script|style|iframe|object|embed|template|noscript)\b[^>]*>.*?</\1\s*>@isu',
            '',
            $value
        );
        $value = preg_replace(
            '@<(script|style|iframe|object|embed|template|noscript)\b[^>]*/\s*>@isu',
            '',
            (string) $value
        );
        $value = preg_replace('@<br\s*/?>|</(?:p|div|li|h[1-6])\s*>@iu', "\n", (string) $value);
        $value = wp_strip_all_tags((string) $value, false);

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", (string) $value));
        $lines = array_slice($lines, 0, 2);
        $lines = array_map('trim', $lines);
        $value = trim(implode("\n", $lines));

        return self::truncate_unicode($value, $limit);
    }

    private static function key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key') ? sanitize_key($value) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $value));
    }

    private static function hex($value, string $fallback): string
    {
        $value = is_string($value) ? trim($value) : '';
        if (function_exists('sanitize_hex_color')) {
            $clean = sanitize_hex_color($value);
            return is_string($clean) && $clean !== '' ? $clean : $fallback;
        }

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : $fallback;
    }

    private static function sanitize_typography(array $typography_source, array $defaults): array
    {
        $font = self::key($typography_source['font_family'] ?? '');
        if ($font === '') {
            $font = $defaults['font_family'];
        }

        if (!self::typography_user_selectable()) {
            $font = self::FONT_INTER;
        } else {
            $allowed = self::typography_allowed_fonts();
            if (!in_array($font, $allowed, true)) {
                $font = self::FONT_INTER;
            }
        }

        return ['font_family' => $font];
    }

    private static function typography_mode(): string
    {
        $capabilities = self::bonitas_capabilities();
        $mode = isset($capabilities['typography_mode'])
            ? (string) $capabilities['typography_mode']
            : (string) ($capabilities['bonitas.typography_mode'] ?? 'fixed');

        return in_array($mode, ['fixed', 'curated_basic', 'curated_pro', 'curated_proplus'], true)
            ? $mode
            : 'fixed';
    }

    private static function typography_user_selectable(): bool
    {
        if (self::typography_mode() === 'fixed') {
            return false;
        }

        return self::bonitas_capability_enabled('typography_user_selectable');
    }

    private static function typography_allowed_fonts(): array
    {
        $mode = self::typography_mode();

        $feature = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Feature_Typography';
        if (!class_exists($feature) || !method_exists($feature, 'available_fonts_for_mode')) {
            return [self::FONT_INTER];
        }

        $fonts = $feature::available_fonts_for_mode($mode);
        if (!is_array($fonts)) {
            return [self::FONT_INTER];
        }

        $fonts = array_values(array_unique(array_filter(array_map([self::class, 'key'], $fonts))));
        return $fonts !== [] ? $fonts : [self::FONT_INTER];
    }

    private static function sanitize_colors(array $colors_input, array $defaults): array
    {
        $mode = self::resolve_colors_mode();
        $bg_raw = self::sanitize_hex_color_6(
            $colors_input['bg_main_raw'] ?? ($colors_input['bg_main'] ?? $defaults['bg_main']),
            $defaults['bg_main']
        );
        $bg_secondary = self::sanitize_hex_color_6(
            $colors_input['bg_secondary'] ?? $defaults['bg_secondary'],
            $defaults['bg_secondary']
        );
        $intensity = self::sanitize_bg_intensity($colors_input['bg_intensity'] ?? $defaults['bg_intensity'], 'soft');

        if ($mode === 'palette_free') {
            if (!in_array($bg_raw, [self::COLOR_BG_WHITE, self::COLOR_BG_SKY], true)) {
                $bg_raw = self::COLOR_BG_WHITE;
            }

            return [
                'mode' => $mode,
                'bg_main' => $bg_raw,
                'bg_main_raw' => $bg_raw,
                'bg_secondary' => $bg_raw,
                'text_main' => self::COLOR_TEXT_CARBON,
                'bg_intensity' => 'soft',
            ];
        }

        if ($mode === 'palette_basic') {
            if (!in_array($bg_raw, [self::COLOR_BG_WHITE, self::COLOR_BG_SALMON, self::COLOR_BG_GREEN, self::COLOR_BG_SKY], true)) {
                $bg_raw = self::COLOR_BG_WHITE;
            }

            return [
                'mode' => $mode,
                'bg_main' => self::apply_intensity($bg_raw, $intensity),
                'bg_main_raw' => $bg_raw,
                'bg_secondary' => $bg_raw,
                'text_main' => self::COLOR_TEXT_CARBON,
                'bg_intensity' => $intensity,
            ];
        }

        return [
            'mode' => $mode,
            'bg_main' => self::sanitize_hex_color_6($colors_input['bg_main'] ?? $bg_raw, $bg_raw),
            'bg_main_raw' => self::sanitize_hex_color_6($colors_input['bg_main'] ?? $bg_raw, $bg_raw),
            'bg_secondary' => $bg_secondary,
            'text_main' => self::COLOR_TEXT_CARBON,
            'bg_intensity' => 'soft',
        ];
    }

    private static function sanitize_hex_color_6($value, string $fallback = ''): string
    {
        $value = is_string($value) ? trim($value) : '';
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return strtoupper($value);
        }

        return $fallback;
    }

    private static function sanitize_bg_intensity($value, string $fallback = 'soft'): string
    {
        $value = is_string($value) ? self::key($value) : '';
        if (in_array($value, ['soft', 'medium', 'strong'], true)) {
            return $value;
        }

        return in_array($fallback, ['soft', 'medium', 'strong'], true) ? $fallback : 'soft';
    }

    private static function apply_intensity(string $hex, string $level): string
    {
        $hex = self::sanitize_hex_color_6($hex, self::COLOR_BG_WHITE);
        $alpha_map = [
            'soft' => 0.08,
            'medium' => 0.14,
            'strong' => 0.22,
        ];
        $alpha = $alpha_map[$level] ?? $alpha_map['soft'];

        $red = hexdec(substr($hex, 1, 2));
        $green = hexdec(substr($hex, 3, 2));
        $blue = hexdec(substr($hex, 5, 2));

        $red = (int) round(255 * (1 - $alpha) + ($red * $alpha));
        $green = (int) round(255 * (1 - $alpha) + ($green * $alpha));
        $blue = (int) round(255 * (1 - $alpha) + ($blue * $alpha));

        return sprintf('#%02X%02X%02X', $red, $green, $blue);
    }

    private static function resolve_colors_mode(): string
    {
        $capabilities = self::bonitas_capabilities();
        $mode = isset($capabilities['colors_mode'])
            ? (string) $capabilities['colors_mode']
            : (string) ($capabilities['bonitas.colors_mode'] ?? 'palette_free');

        return in_array($mode, ['palette_free', 'palette_basic', 'picker_pro', 'picker_proplus'], true)
            ? $mode
            : 'palette_free';
    }

    private static function bonitas_capabilities(): array
    {
        $class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Capabilities';
        if (!class_exists($class)) {
            return [];
        }

        $tier = class_exists(FB_Plan::class) ? (string) FB_Plan::resolve_tier() : self::PLAN_TIER_FREE;
        $capabilities = $class::for_tier($tier);
        return is_array($capabilities) ? $capabilities : [];
    }

    private static function bonitas_capability_enabled(string $short_key): bool
    {
        $capabilities = self::bonitas_capabilities();
        $prefixed_key = 'bonitas.' . $short_key;

        return !empty($capabilities[$short_key]) || !empty($capabilities[$prefixed_key]);
    }

    private static function prepare_bonitas_asset(string $asset_type, array $asset): array
    {
        $preparer = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Asset_Preparer';
        if (!class_exists($preparer) || !method_exists($preparer, 'prepare')) {
            return $asset;
        }

        return $preparer::prepare($asset_type, $asset);
    }

    private static function bonitas_footer_editable(): bool
    {
        $capabilities = self::bonitas_capabilities();
        return !empty($capabilities['footer_editable']) || !empty($capabilities['bonitas.footer_editable']);
    }

    private static function bonitas_footer_max_chars(bool $footer_editable): int
    {
        if (!$footer_editable) {
            return 0;
        }

        $capabilities = self::bonitas_capabilities();
        $limit = isset($capabilities['footer_max_chars'])
            ? (int) $capabilities['footer_max_chars']
            : (int) ($capabilities['bonitas.footer_max_chars'] ?? 0);

        return $limit > 0 ? $limit : 160;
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

    private static function truncate_unicode(string $value, int $limit): string
    {
        if ($limit <= 0 || $value === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }
        if (preg_match_all('/./us', $value, $matches) === false) {
            return substr($value, 0, $limit);
        }

        return implode('', array_slice($matches[0], 0, $limit));
    }

    private static function normalize_watermark_text(string $value): string
    {
        $value = trim($value);
        $value = function_exists('mb_strtoupper')
            ? mb_strtoupper($value, 'UTF-8')
            : strtoupper($value);

        return rtrim(self::truncate_text($value, self::WATERMARK_TEXT_MAX_CHARS));
    }

    private static function sanitize_http_url($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $url = function_exists('esc_url_raw') ? esc_url_raw($value) : trim($value);
        if ($url === '') {
            return '';
        }

        $parsed = wp_parse_url($url);
        $scheme = is_array($parsed) && isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : '';

        return in_array($scheme, ['http', 'https'], true) ? $url : '';
    }
}

if (!function_exists(__NAMESPACE__ . '\\fb_sanitize_settings')) {
    function fb_sanitize_settings($input) {
        if (!class_exists(FB_Settings::class)) {
            return [];
        }

        $input = is_array($input) ? $input : [];
        $email_error = FB_Settings::seller_email_update_error($input);
        if ($email_error !== null) {
            if (function_exists('add_settings_error')) {
                add_settings_error(
                    FB_Settings::OPTION_KEY,
                    'fb_seller_email_invalid',
                    $email_error->get_error_message(),
                    'error'
                );
            }
            return (array) get_option(FB_Settings::OPTION_KEY, FB_Settings::get_defaults());
        }

        if (FB_Settings::invalid_issuer_change($input)) {
            return (array) get_option(FB_Settings::OPTION_KEY, FB_Settings::get_defaults());
        }
        $candidate = array_replace_recursive(FB_Settings::get(), $input);
        if (FB_Settings::has_visual_layer_conflict($candidate)) {
            if (function_exists('add_settings_error')) {
                add_settings_error(
                    FB_Settings::OPTION_KEY,
                    'fb_visual_layers_conflict',
                    _x('The watermark and corporate background cannot be enabled together.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                    'error'
                );
            }
            return (array) get_option(FB_Settings::OPTION_KEY, FB_Settings::get_defaults());
        }

        if (!FB_Settings::preserve_cloud_design_before_local_save($input)) {
            return (array) get_option(FB_Settings::OPTION_KEY, FB_Settings::get_defaults());
        }
        $clean = FB_Settings::sanitize($input);
        if (!FB_Settings::has_numbering_validation_errors()) {
            return $clean;
        }
        if (function_exists('add_settings_error')) {
            add_settings_error(
                FB_Settings::OPTION_KEY,
                'fb_numbering_series_invalid',
                _x('The series is invalid. Use one or two alphanumeric segments of up to 7 characters.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'error'
            );
        }

        return (array) get_option(FB_Settings::OPTION_KEY, FB_Settings::get_defaults());
    }
}
