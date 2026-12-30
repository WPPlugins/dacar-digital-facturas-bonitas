<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Bonitas_Visual_Sync_State
{
    public const OPTION_KEY = 'dacar_fb_bonitas_visual_sync_state';
    public const SCHEMA_VERSION = 1;

    private const STATUSES = [
        'synced',
        'local_dirty',
        'remote_changed',
        'remote_saved_local_pending',
        'remote_missing',
        'unknown_offline',
        'error_visible',
    ];

    public static function init(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('updated_option', [__CLASS__, 'option_updated'], 10, 3);
        add_action('added_option', [__CLASS__, 'option_added'], 10, 2);
    }

    public static function option_updated($option, $old_value, $value): void
    {
        unset($old_value);
        if ((string) $option === 'dacar_fb_settings' && is_array($value)) {
            self::confirm_local_draft($value);
        }
    }

    public static function option_added($option, $value): void
    {
        if ((string) $option === 'dacar_fb_settings' && is_array($value)) {
            self::confirm_local_draft($value);
        }
    }

    public static function empty_state(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'last_synced_config_hash' => '',
            'last_synced_visual_config_ref' => '',
            'last_synced_draft_fingerprint' => '',
            'last_synced_at' => '',
            'sync_status' => 'unknown_offline',
            'owner_fingerprint' => '',
        ];
    }

    public static function read(): array
    {
        $stored = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        return self::sanitize_state(is_array($stored) ? $stored : []);
    }

    public static function write(array $state): array
    {
        $clean = self::sanitize_state($state);
        if (function_exists('update_option')) {
            update_option(self::OPTION_KEY, $clean, false);
        }
        return $clean;
    }

    public static function sanitize_state(array $state): array
    {
        $clean = self::empty_state();
        $schema = isset($state['schema_version']) ? (int) $state['schema_version'] : self::SCHEMA_VERSION;
        if ($schema !== self::SCHEMA_VERSION) {
            return $clean;
        }

        $hash = self::safe_hash($state['last_synced_config_hash'] ?? '');
        $fingerprint = self::safe_hash($state['last_synced_draft_fingerprint'] ?? '');
        $ref = self::safe_ref($state['last_synced_visual_config_ref'] ?? '');
        $status = isset($state['sync_status']) ? sanitize_key((string) $state['sync_status']) : '';
        $timestamp = self::safe_timestamp($state['last_synced_at'] ?? '');

        $clean['last_synced_config_hash'] = $hash;
        $clean['last_synced_visual_config_ref'] = $ref;
        $clean['last_synced_draft_fingerprint'] = $fingerprint;
        $clean['last_synced_at'] = $timestamp;
        $clean['sync_status'] = in_array($status, self::STATUSES, true) ? $status : 'unknown_offline';
        $clean['owner_fingerprint'] = class_exists(FB_Owner_Context::class)
            ? FB_Owner_Context::sanitize($state['owner_fingerprint'] ?? '')
            : '';
        return $clean;
    }

    public static function fingerprint(array $settings): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Bonitas_Visual_Config_Payload')) {
            return '';
        }
        $proposal = self::comparison_proposal($settings);
        // The local fingerprint identifies editor controls, not a new derived layout.
        // Keep prior draft identities; remote config hashes are never rewritten.
        $proposal['visual']['colors'] = self::comparable_colors($proposal['visual']['colors']);
        $proposal = self::canonicalize($proposal);
        $json = json_encode($proposal, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return is_string($json) ? 'sha256:' . hash('sha256', $json) : '';
    }

    public static function record_remote(array $data, array $draft): array
    {
        if (!self::valid_remote_data($data, true)) {
            return self::record_status('error_visible');
        }
        $previous = self::read();
        $hash = self::safe_hash($data['config_hash'] ?? '');
        $ref = self::safe_ref($data['visual_config_ref'] ?? '');
        $fingerprint = self::fingerprint($draft);

        $status = self::same_visual_config($draft, $data['visual_config']) ? 'synced' : 'remote_changed';

        $previous['sync_status'] = $status;
        $previous['last_synced_at'] = self::now();
        $previous['owner_fingerprint'] = class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '';
        if ($status === 'synced') {
            $previous['last_synced_config_hash'] = $hash;
            $previous['last_synced_visual_config_ref'] = $ref;
            $previous['last_synced_draft_fingerprint'] = $fingerprint;
        }
        return self::write($previous);
    }

    public static function record_remote_missing(array $draft): array
    {
        return self::write([
            'schema_version' => self::SCHEMA_VERSION,
            'last_synced_config_hash' => '',
            'last_synced_visual_config_ref' => '',
            'last_synced_draft_fingerprint' => self::fingerprint($draft),
            'last_synced_at' => self::now(),
            'sync_status' => 'remote_missing',
            'owner_fingerprint' => class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '',
        ]);
    }

    public static function record_status(string $status): array
    {
        $state = self::read();
        $state['sync_status'] = in_array($status, self::STATUSES, true) ? $status : 'error_visible';
        $state['last_synced_at'] = self::now();
        return self::write($state);
    }

    public static function record_saved(array $data, array $target_draft): array
    {
        if (!self::valid_remote_data($data, false)) {
            return self::record_status('error_visible');
        }
        return self::write([
            'schema_version' => self::SCHEMA_VERSION,
            'last_synced_config_hash' => self::safe_hash($data['config_hash'] ?? ''),
            'last_synced_visual_config_ref' => self::safe_ref($data['visual_config_ref'] ?? ''),
            'last_synced_draft_fingerprint' => self::fingerprint($target_draft),
            'last_synced_at' => self::now(),
            'sync_status' => 'remote_saved_local_pending',
            'owner_fingerprint' => class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '',
        ]);
    }

    /** Verify legacy/current visual state against the active owner without saving remotely. */
    public static function reconcile_owner(array $settings): array
    {
        $state = self::read();
        $owner = class_exists(FB_Owner_Context::class) ? FB_Owner_Context::fingerprint() : '';
        if ($owner === '') {
            return ['ok' => false, 'error_code' => 'fb_visual_owner_unavailable'];
        }
        if (FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')) {
            $status = (string) $state['sync_status'];
            return $status === 'synced'
                ? ['ok' => true, 'status' => 'synced']
                : ['ok' => false, 'error_code' => 'fb_visual_' . $status];
        }
        if (!class_exists(FB_Cerebro_Client::class)) {
            return ['ok' => false, 'error_code' => 'fb_visual_client_unavailable'];
        }
        $response = FB_Cerebro_Client::visual_config_get(true);
        if (empty($response['ok'])) {
            self::record_status('unknown_offline');
            return ['ok' => false, 'error_code' => sanitize_key((string) ($response['error_code'] ?? 'fb_visual_unavailable'))];
        }
        $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
        if (!self::valid_remote_data($data, true)) {
            self::record_status('error_visible');
            return ['ok' => false, 'error_code' => 'fb_visual_remote_config_invalid'];
        }
        if (self::same_visual_config($settings, $data['visual_config'])) {
            self::record_remote($data, $settings);
            return ['ok' => true, 'status' => 'synced', 'legacy_owner_attached' => true];
        }

        $stored_owner = self::safe_hash($state['owner_fingerprint'] ?? '');
        if ($stored_owner !== '' && !hash_equals($stored_owner, $owner)) {
            $settings = self::without_remote_asset_identity($settings);
            if (class_exists(FB_Settings::class)) {
                FB_Settings::update($settings);
            }
            if (class_exists(FB_Bonitas_Visual_Draft::class)) {
                $draft = FB_Bonitas_Visual_Draft::read();
                if ($draft !== []) {
                    $overlay = FB_Bonitas_Visual_Draft::overlay($settings, $draft);
                    $overlay = self::without_remote_asset_identity($overlay);
                    FB_Bonitas_Visual_Draft::save(
                        $overlay,
                        (string) ($draft['base_config_hash'] ?? ''),
                        (string) ($draft['origin'] ?? 'editor')
                    );
                }
            }
        }
        $state['owner_fingerprint'] = $owner;
        $state['sync_status'] = 'remote_changed';
        $state['last_synced_at'] = self::now();
        self::write($state);
        return ['ok' => false, 'error_code' => 'fb_visual_remote_changed'];
    }

    private static function without_remote_asset_identity(array $settings): array
    {
        $paths = [
            ['branding', 'logo'],
            ['watermark', 'image'],
            ['corporate_bg_image'],
        ];
        foreach ($paths as $path) {
            if (count($path) === 1) {
                if (isset($settings[$path[0]]) && is_array($settings[$path[0]])) {
                    $settings[$path[0]]['remote_ref'] = '';
                    $settings[$path[0]]['remote_sha256'] = '';
                }
                continue;
            }
            if (isset($settings[$path[0]][$path[1]]) && is_array($settings[$path[0]][$path[1]])) {
                $settings[$path[0]][$path[1]]['remote_ref'] = '';
                $settings[$path[0]][$path[1]]['remote_sha256'] = '';
            }
        }
        return $settings;
    }

    public static function confirm_local_draft(array $settings): array
    {
        $state = self::read();
        if ($state['sync_status'] !== 'remote_saved_local_pending') {
            return $state;
        }
        $actual = self::fingerprint($settings);
        // A failed local write must keep the remote-save recovery journal.
        $state['sync_status'] = ($actual !== '' && hash_equals($state['last_synced_draft_fingerprint'], $actual))
            ? 'synced'
            : 'remote_saved_local_pending';
        $state['last_synced_at'] = self::now();
        return self::write($state);
    }

    public static function merge_asset_refs(array $settings, array $refs): array
    {
        $paths = [
            'logo' => ['branding', 'logo'],
            'watermark' => ['watermark', 'image'],
            'corporate_background' => ['corporate_bg_image'],
        ];
        foreach ($paths as $kind => $path) {
            $ref = self::safe_asset_ref($refs[$kind] ?? '');
            if ($ref === '') {
                continue;
            }
            if (count($path) === 1) {
                $settings[$path[0]] = isset($settings[$path[0]]) && is_array($settings[$path[0]]) ? $settings[$path[0]] : [];
                $settings[$path[0]]['remote_ref'] = $ref;
                continue;
            }
            $settings[$path[0]] = isset($settings[$path[0]]) && is_array($settings[$path[0]]) ? $settings[$path[0]] : [];
            $settings[$path[0]][$path[1]] = isset($settings[$path[0]][$path[1]]) && is_array($settings[$path[0]][$path[1]]) ? $settings[$path[0]][$path[1]] : [];
            $settings[$path[0]][$path[1]]['remote_ref'] = $ref;
        }
        return $settings;
    }

    public static function adopt_remote(array $current, array $remote): array
    {
        if (!self::valid_remote_data($remote, true)) {
            return ['ok' => false, 'code' => 'fb_visual_remote_config_invalid'];
        }
        $config = self::normalize_adoptable_visual_config($remote['visual_config']);
        $visual = is_array($config['visual'] ?? null) ? $config['visual'] : [];
        $next = $current;
        $next['active_template'] = sanitize_key((string) ($config['template_id'] ?? ''));

        self::apply_branding($next, is_array($visual['branding'] ?? null) ? $visual['branding'] : [], $config);
        self::apply_colors($next, is_array($visual['colors'] ?? null) ? $visual['colors'] : []);
        self::apply_typography($next, is_array($visual['typography'] ?? null) ? $visual['typography'] : []);
        self::apply_footer($next, is_array($visual['footer'] ?? null) ? $visual['footer'] : []);
        self::apply_watermark($next, is_array($visual['watermark'] ?? null) ? $visual['watermark'] : [], $config);
        self::apply_corporate_background($next, is_array($visual['corporate_background'] ?? null) ? $visual['corporate_background'] : [], $config);

        $clean = class_exists(FB_Settings::class) ? FB_Settings::sanitize($next) : $next;
        $clean = self::preserve_non_visual($current, $clean);
        if (!self::same_visual_config($clean, $config)) {
            return ['ok' => false, 'code' => 'fb_visual_remote_config_not_representable'];
        }
        return ['ok' => true, 'settings' => $clean, 'fingerprint' => self::fingerprint($clean)];
    }

    private static function normalize_adoptable_visual_config(array $config): array
    {
        // JSON may decode 0/1 as integers; compare admitted opacities numerically.
        // Keep missing, null and invalid values distinct from a valid opacity.
        foreach (['watermark', 'corporate_background'] as $layer) {
            $opacity = $config['visual'][$layer]['opacity'] ?? null;
            if ((is_int($opacity) || is_float($opacity)) && $opacity >= 0 && $opacity <= 1) {
                $config['visual'][$layer]['opacity'] = (float) $opacity;
            }
        }

        $colors = isset($config['visual']['colors']) && is_array($config['visual']['colors'])
            ? $config['visual']['colors']
            : [];
        $config['visual']['colors'] = self::comparable_colors($colors);
        if (($colors['background_intensity'] ?? null) === '') {
            $config['visual']['colors']['background_intensity'] = 'soft';
        }

        $branding = isset($config['visual']['branding']) && is_array($config['visual']['branding'])
            ? $config['visual']['branding']
            : [];
        $text_size = self::visual_size_preset($branding['logo_text_size'] ?? 'm');
        $image_size = self::visual_size_preset($branding['logo_image_size'] ?? 'm');
        $config['visual']['branding']['logo_text_size'] = $text_size;
        $config['visual']['branding']['logo_image_size'] = $image_size;
        $config['visual']['branding']['size'] = [
            'text_preset' => $text_size,
            'image_preset' => $image_size,
            'text_px' => ['s' => 20, 'm' => 24, 'l' => 28][$text_size],
            'image_max_height_px' => ['s' => 42, 'm' => 64, 'l' => 90][$image_size],
        ];
        return $config;
    }

    private static function visual_size_preset($value): string
    {
        $value = is_scalar($value) ? sanitize_key((string) $value) : '';
        if ($value === 'xl') {
            return 'l';
        }
        return in_array($value, ['s', 'm', 'l'], true) ? $value : 'm';
    }

    public static function valid_remote_data(array $data, bool $require_config): bool
    {
        if (self::safe_hash($data['config_hash'] ?? '') === '' || self::safe_ref($data['visual_config_ref'] ?? '') === '') {
            return false;
        }
        if ($require_config && (!isset($data['visual_config']) || !is_array($data['visual_config']))) {
            return false;
        }
        if (self::has_forbidden_key($data)) {
            return false;
        }
        return !$require_config || self::valid_visual_config($data['visual_config']);
    }

    private static function valid_visual_config(array $config): bool
    {
        return ($config['schema'] ?? '') === FB_Bonitas_Visual_Config_Payload::SCHEMA
            && (int) ($config['schema_version'] ?? 0) === FB_Bonitas_Visual_Config_Payload::SCHEMA_VERSION
            && sanitize_key((string) ($config['template_id'] ?? '')) !== ''
            && isset($config['visual']) && is_array($config['visual'])
            && isset($config['asset_refs']) && is_array($config['asset_refs']);
    }

    /** Preserve prior editor identities without submitting the retired secondary. */
    private static function comparison_proposal(array $settings): array
    {
        $proposal = FB_Bonitas_Visual_Config_Payload::build($settings);
        $colors = $proposal['visual']['colors'];
        if (in_array($colors['mode'] ?? '', ['picker_pro', 'picker_proplus'], true)) {
            $secondary = $settings['colors']['bg_secondary'] ?? '#F5F7FA';
            $secondary = is_string($secondary) ? strtoupper(trim($secondary)) : '';
            if (preg_match('/^#[0-9A-F]{6}$/D', $secondary)) {
                $proposal['visual']['colors']['header_background'] = $secondary;
                $proposal['visual']['colors']['footer_background'] = $secondary;
            }
        }
        return $proposal;
    }

    /** Compare the two admitted projections of the same principal/secondary controls. */
    private static function comparable_colors(array $colors): array
    {
        $mode = $colors['mode'] ?? '';
        if (in_array($mode, ['palette_free', 'palette_basic'], true)
            && in_array($colors['text_main'] ?? '', ['#222222', '#000000'], true)) {
            // Both are the fixed automatic dark default, never a text picker.
            $colors['text_main'] = '#222222';
            return $colors;
        }
        if (!in_array($mode, ['picker_pro', 'picker_proplus'], true)) {
            return $colors;
        }
        foreach (['page_background', 'header_background', 'body_background', 'footer_background', 'text_main'] as $key) {
            if (!is_string($colors[$key] ?? null) || !preg_match('/^#[0-9A-F]{6}$/D', $colors[$key])) {
                return $colors;
            }
        }
        $page = $colors['page_background'];
        $resolved = FB_Bonitas_Feature_Colors::build(['bg_main' => $page], ['colors_mode' => $mode]);
        $current = $colors['body_background'] === $page
            && $colors['header_background'] === $colors['footer_background']
            && ($colors['text_main'] === $resolved['text_main']
                || ($resolved['text_main'] === '#000000'
                    && ($resolved['contrast']['mode'] ?? '') === 'dark_text_normal'
                    && $colors['text_main'] === '#222222'));
        $legacy = $colors['header_background'] === $page
            && $colors['footer_background'] === $page
            && $colors['text_main'] === '#222222';
        if (!$current && !$legacy) {
            return $colors;
        }
        $secondary = $current ? $colors['header_background'] : $colors['body_background'];
        $colors['header_background'] = $page;
        $colors['body_background'] = $secondary;
        $colors['footer_background'] = $page;
        $colors['text_main'] = '#222222';
        return $colors;
    }

    private static function same_visual_config(array $settings, array $remote): bool
    {
        $local = self::normalize_adoptable_visual_config(self::comparison_proposal($settings));
        return self::canonicalize($local) === self::canonicalize(self::normalize_adoptable_visual_config($remote));
    }

    private static function preserve_non_visual(array $current, array $clean): array
    {
        $visual_keys = [
            'active_template', 'branding', 'colors', 'typography', 'font_family',
            'font_emisor', 'font_cliente', 'font_tabla', 'font_totales', 'footer',
            'footer_text', 'watermark', 'watermark_enabled', 'watermark_opacity',
            'corporate_bg_enabled', 'corporate_bg_image', 'corporate_bg_opacity',
            'corporate_bg_mode', 'corporate_bg_text_color',
        ];
        foreach ($current as $key => $value) {
            if (!in_array((string) $key, $visual_keys, true)) {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }

    private static function apply_branding(array &$next, array $branding, array $config): void
    {
        $next['branding'] = isset($next['branding']) && is_array($next['branding']) ? $next['branding'] : [];
        $map = [
            'logo_mode' => 'mode', 'text' => 'text', 'align' => 'align', 'logo_fit' => 'logo_fit',
            'logo_text_size' => 'logo_text_size', 'logo_image_size' => 'logo_image_size',
            'logo_text_weight' => 'logo_text_weight', 'logo_on_corporate_background' => 'logo_on_corporate_background',
        ];
        foreach ($map as $local => $remote) {
            if (array_key_exists($remote, $branding)) {
                $next['branding'][$local] = $local === 'logo_fit' ? 'contain' : $branding[$remote];
            }
        }
        $refs = is_array($config['asset_refs'] ?? null) ? $config['asset_refs'] : [];
        self::replace_asset($next['branding'], 'logo', self::safe_asset_ref($refs['logo'] ?? ($branding['logo_asset_ref'] ?? '')));
    }

    private static function apply_colors(array &$next, array $colors): void
    {
        $next['colors'] = isset($next['colors']) && is_array($next['colors']) ? $next['colors'] : [];
        $map = [
            'mode' => 'mode', 'bg_main' => 'page_background', 'bg_main_raw' => 'page_background',
            'bg_secondary' => 'body_background', 'text_main' => 'text_main', 'bg_intensity' => 'background_intensity',
        ];
        foreach ($map as $local => $remote) {
            if (array_key_exists($remote, $colors)) {
                $next['colors'][$local] = $colors[$remote];
            }
        }
    }

    private static function apply_typography(array &$next, array $typography): void
    {
        if (isset($typography['font_family'])) {
            $next['typography'] = ['font_family' => $typography['font_family']];
            $next['font_family'] = $typography['font_family'];
        }
    }

    private static function apply_footer(array &$next, array $footer): void
    {
        $text = isset($footer['text']) ? (string) $footer['text'] : '';
        $next['footer'] = isset($next['footer']) && is_array($next['footer']) ? $next['footer'] : [];
        $next['footer']['mode'] = $text === '' ? 'default' : 'custom';
        $next['footer']['text'] = $text;
    }

    private static function apply_watermark(array &$next, array $watermark, array $config): void
    {
        $next['watermark'] = isset($next['watermark']) && is_array($next['watermark']) ? $next['watermark'] : [];
        foreach (['enabled', 'type', 'mode', 'text', 'opacity', 'size', 'position'] as $key) {
            if (array_key_exists($key, $watermark)) {
                $next['watermark'][$key] = $watermark[$key];
            }
        }
        $refs = is_array($config['asset_refs'] ?? null) ? $config['asset_refs'] : [];
        self::replace_asset($next['watermark'], 'image', self::safe_asset_ref($refs['watermark'] ?? ($watermark['asset_ref'] ?? '')));
    }

    private static function apply_corporate_background(array &$next, array $background, array $config): void
    {
        $next['corporate_bg_enabled'] = !empty($background['enabled']);
        $next['corporate_bg_opacity'] = (int) round(((float) ($background['opacity'] ?? 0.1)) * 100);
        $next['corporate_bg_mode'] = $background['readability_mode'] ?? 'safe';
        $next['corporate_bg_text_color'] = $background['text_color'] ?? 'white';
        $refs = is_array($config['asset_refs'] ?? null) ? $config['asset_refs'] : [];
        $holder = ['value' => isset($next['corporate_bg_image']) && is_array($next['corporate_bg_image']) ? $next['corporate_bg_image'] : []];
        self::replace_asset($holder, 'value', self::safe_asset_ref($refs['corporate_background'] ?? ($background['asset_ref'] ?? '')));
        $next['corporate_bg_image'] = $holder['value'];
    }

    private static function replace_asset(array &$holder, string $key, string $ref): void
    {
        $current = isset($holder[$key]) && is_array($holder[$key]) ? $holder[$key] : [];
        $old_ref = self::safe_asset_ref($current['remote_ref'] ?? '');
        if ($ref !== '' && $old_ref === $ref) {
            return;
        }
        $holder[$key] = [
            'id' => 0,
            'url' => '',
            'prepared' => false,
            'prepared_path' => '',
            'prepared_url' => '',
            'remote_ref' => $ref,
            'remote_sha256' => '',
        ];
    }

    private static function canonicalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if (self::is_list($value)) {
            return array_map([__CLASS__, 'canonicalize'], $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }
        return $value;
    }

    private static function is_list(array $value): bool
    {
        return $value === [] || array_keys($value) === range(0, count($value) - 1);
    }

    private static function has_forbidden_key($value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        $forbidden = [
            'seller', 'buyer', 'items', 'totals', 'numbering', 'issuer', 'fiscal', 'document',
            'html', 'css', 'php', 'template_path', 'prepared_path', 'original_url', 'image_path',
            'pdf_path', 'secret', 'token', 'nonce', 'signed_payload', 'capabilities', 'tier', 'plan',
            'base64', 'content',
        ];
        foreach ($value as $key => $item) {
            if (in_array(strtolower((string) $key), $forbidden, true) || self::has_forbidden_key($item)) {
                return true;
            }
        }
        return false;
    }

    private static function safe_hash($value): string
    {
        $value = is_scalar($value) ? strtolower(trim((string) $value)) : '';
        return preg_match('/^sha256:[a-f0-9]{64}$/', $value) ? $value : '';
    }

    private static function safe_ref($value): string
    {
        $value = is_scalar($value) ? sanitize_text_field((string) $value) : '';
        return preg_match('/^fbvc_[A-Za-z0-9_-]+$/', $value) ? $value : '';
    }

    private static function safe_asset_ref($value): string
    {
        $value = is_scalar($value) ? sanitize_text_field((string) $value) : '';
        return preg_match('/^fbasset_[A-Za-z0-9_-]+$/', $value) ? $value : '';
    }

    private static function safe_timestamp($value): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value)) {
            return '';
        }
        try {
            new \DateTimeImmutable($value);
            return $value;
        } catch (\Throwable $error) {
            return '';
        }
    }

    private static function now(): string
    {
        return function_exists('current_time') ? (string) current_time('c', true) : gmdate('c');
    }
}
