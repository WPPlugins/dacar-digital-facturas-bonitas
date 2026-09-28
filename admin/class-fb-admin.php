<?php

namespace DacarDigital\FacturasBonitas;

if ( ! defined('ABSPATH') ) {
    exit;
}

class FB_Admin {

    private static $pending_visual_sync = false;

    /** Admin bootstrap. */
    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('updated_option', [__CLASS__, 'sync_visual_after_save'], 10, 3);
        add_action('admin_post_dacar_fb_download_invoice', [__CLASS__, 'download_invoice_handler']);
        add_action('admin_post_dacar_fb_download_courtesy_document', [__CLASS__, 'download_courtesy_document_handler']);
    }

    /** Register admin menus. */
    public static function register_menu() {

        add_menu_page(
            __('Facturas Bonitas', 'dacar-digital-facturas-bonitas'),
            __('Facturas Bonitas', 'dacar-digital-facturas-bonitas'),
            'manage_options',
            'facturas-bonitas',
            [__CLASS__, 'render_page'],
            'dashicons-media-document',
            56
        );

        add_submenu_page(
            'facturas-bonitas',
            __('Ajustes generales', 'dacar-digital-facturas-bonitas'),
            __('Ajustes generales', 'dacar-digital-facturas-bonitas'),
            'manage_options',
            'facturas-bonitas',
            [__CLASS__, 'render_page']
        );

        add_submenu_page(
            'facturas-bonitas',
            __('Documentos', 'dacar-digital-facturas-bonitas'),
            __('Documentos', 'dacar-digital-facturas-bonitas'),
            'manage_options',
            'facturas-bonitas-pdfs',
            [__CLASS__, 'render_pdfs_page']
        );
    }

    /** Admin assets (plugin screen only). */
    public static function enqueue_assets($hook) {
        if ( ! in_array($hook, ['toplevel_page_facturas-bonitas', 'facturas-bonitas_page_facturas-bonitas-pdfs'], true) ) {
            return;
        }
        $css_rel  = 'assets/css/admin.css';
        $css_path = DACAR_FACTURAS_BONITAS_PATH . $css_rel;
        $css_url  = DACAR_FACTURAS_BONITAS_URL . $css_rel;
        $css_ver  = file_exists($css_path) ? filemtime($css_path) : (defined('DACAR_FACTURAS_BONITAS_VERSION') ? DACAR_FACTURAS_BONITAS_VERSION : time());
        $js_rel   = 'assets/js/admin.js';
        $js_path  = DACAR_FACTURAS_BONITAS_PATH . $js_rel;
        $js_url   = DACAR_FACTURAS_BONITAS_URL . $js_rel;
        $js_ver   = file_exists($js_path) ? filemtime($js_path) : (defined('DACAR_FACTURAS_BONITAS_VERSION') ? DACAR_FACTURAS_BONITAS_VERSION : time());
        wp_enqueue_style(
            'dacar-fb-admin',
            $css_url,
            [],
            $css_ver
        );
        if ($hook === 'toplevel_page_facturas-bonitas') {
            $preview_css_rel = 'assets/css/bonitas-preview.css';
            $preview_css_path = DACAR_FACTURAS_BONITAS_PATH . $preview_css_rel;
            $preview_css_url = DACAR_FACTURAS_BONITAS_URL . $preview_css_rel;
            $preview_css_ver = file_exists($preview_css_path)
                ? filemtime($preview_css_path)
                : (defined('DACAR_FACTURAS_BONITAS_VERSION') ? DACAR_FACTURAS_BONITAS_VERSION : time());
            wp_register_style(
                'dacar-fb-bonitas-preview',
                $preview_css_url,
                [],
                $preview_css_ver
            );
        }
        wp_enqueue_script(
            'dacar-fb-admin',
            $js_url,
            ['jquery'],
            $js_ver,
            true
        );

        if ($hook === 'toplevel_page_facturas-bonitas' && class_exists(FB_Provider_Coordinator::class)) {
            $admin = FB_Provider_Coordinator::execute_visual(
                FB_Provider_Contract::VISUAL_OPERATION_RENDER_ADMIN,
                ['action' => 'assets']
            );
            self::enqueue_visual_manifest(is_array($admin) ? ($admin['assets'] ?? []) : []);
        }
    }

    /** Settings registration. */
    public static function register_settings() {
        register_setting(
            'dacar_fb_settings_group',
            'dacar_fb_settings',
            [
                'type' => 'array',
                'sanitize_callback' => [__CLASS__, 'sanitize_settings'],
            ]
        );

    }

    public static function sanitize_settings($input) {
        $input = is_array($input) ? $input : [];
        $stored = self::settings_with_provider_state();
        if (!class_exists(FB_Provider_Coordinator::class)) {
            return FB_Settings::sanitize($input);
        }
        $sanitized = FB_Provider_Coordinator::execute_visual(
            FB_Provider_Contract::VISUAL_OPERATION_SANITIZE_SETTINGS,
            ['input' => $input, 'stored' => $stored]
        );
        if (!is_array($sanitized)) {
            return $stored;
        }
        $selection = FB_Provider_Coordinator::visual_selection();
        self::$pending_visual_sync = empty($selection['hard_block'])
            && 'premium_visual' === ($selection['provider_id'] ?? '')
            && isset($input['_fb_visual_providers']['premium_visual'])
            && is_array($input['_fb_visual_providers']['premium_visual']);
        return $sanitized;
    }

    public static function sync_visual_after_save($option, $old_value, $value) {
        if ('dacar_fb_settings' !== $option || !self::$pending_visual_sync || !is_array($value)) {
            return;
        }
        self::$pending_visual_sync = false;
        FB_Provider_Coordinator::execute_visual(
            FB_Provider_Contract::VISUAL_OPERATION_RENDER_ADMIN,
            ['action' => 'sync', 'settings' => $value]
        );
    }

    private static function enqueue_visual_manifest($manifest) {
        if (!is_array($manifest)) {
            return;
        }
        if (!empty($manifest['media']) && function_exists('wp_enqueue_media')) {
            wp_enqueue_media();
        }
        foreach (['styles' => 'style', 'scripts' => 'script'] as $group => $type) {
            $items = isset($manifest[$group]) && is_array($manifest[$group]) ? $manifest[$group] : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $handle = isset($item['handle']) ? sanitize_key((string) $item['handle']) : '';
                $src = isset($item['src']) ? esc_url_raw((string) $item['src']) : '';
                $path = isset($item['path']) ? (string) $item['path'] : '';
                $deps = isset($item['deps']) && is_array($item['deps'])
                    ? array_values(array_filter(array_map('sanitize_key', $item['deps'])))
                    : [];
                if (0 !== strpos($handle, 'dacar-fb-') || '' === $src || !is_file($path) || is_link($path)) {
                    continue;
                }
                $version = (string) filemtime($path);
                if ('style' === $type) {
                    wp_enqueue_style($handle, $src, $deps, $version);
                } else {
                    wp_enqueue_script($handle, $src, $deps, $version, true);
                }
            }
        }
    }

    private static function settings_with_provider_state() {
        $settings = FB_Settings::get();
        $raw = function_exists('get_option') ? get_option('dacar_fb_settings', []) : [];
        if (!is_array($raw) || !isset($raw['_fb_visual_providers']) || !is_array($raw['_fb_visual_providers'])) {
            return $settings;
        }
        $known = [];
        foreach ($raw['_fb_visual_providers'] as $provider_id => $provider_settings) {
            $provider_id = is_string($provider_id) ? sanitize_key($provider_id) : '';
            if (
                is_array($provider_settings)
                && null !== FB_Provider_Registry::resolve(FB_Provider_Contract::DOMAIN_VISUAL, $provider_id)
            ) {
                $known[$provider_id] = $provider_settings;
            }
        }
        if ([] !== $known) {
            $settings['_fb_visual_providers'] = $known;
        }
        return $settings;
    }

    private static function update_common_settings(array $incoming, array $current) {
        $clean = FB_Settings::sanitize($incoming, $current);
        if (FB_Settings::has_numbering_validation_errors()) {
            return $current;
        }
        if (isset($current['_fb_visual_providers']) && is_array($current['_fb_visual_providers'])) {
            $clean['_fb_visual_providers'] = $current['_fb_visual_providers'];
        }
        if (function_exists('update_option')) {
            update_option('dacar_fb_settings', $clean, false);
        }
        return $clean;
    }

    /** Admin PDF download. */
    public static function download_invoice_handler() {
        $started_at = microtime(true);

        $order_id = isset($_GET['order_id']) ? absint(wp_unslash($_GET['order_id'])) : 0;
        $nonce    = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        if (!$order_id || !wp_verify_nonce($nonce, 'dacar_fb_download_invoice_' . $order_id)) {
            self::download_invoice_fail(403, 'forbidden', $order_id, $started_at, 'invalid_nonce');
        }

        $order = \DacarDigital\FacturasBonitas\FB_Order_Meta::get_order($order_id);
        if (!$order) {
            self::download_invoice_fail(404, 'not_found', $order_id, $started_at, 'order_not_found');
        }

        if (!self::can_current_user_download_order_invoice($order_id, $order)) {
            self::download_invoice_fail(404, 'forbidden', $order_id, $started_at, 'ownership_denied');
        }

        $path = class_exists('\DacarDigital\FacturasBonitas\FB_Document_Output_Facade')
            ? \DacarDigital\FacturasBonitas\FB_Document_Output_Facade::locate($order_id)
            : '';
        self::gate_log('[FB_GATE_0_5] step=download_start order=' . $order_id . ' file=' . __FILE__ . ' line=' . __LINE__ . ' requested_path=' . $path);
        if (empty($path)) {
            self::download_invoice_fail(404, 'not_found', $order_id, $started_at, 'invoice_meta_missing');
        }

        $real_path = \DacarDigital\FacturasBonitas\FB_Storage::resolve_bunker_invoice_path($path);
        if (!$real_path || !is_readable($real_path)) {
            self::gate_log('[FB_GATE_0_5] step=download_resolve order=' . $order_id . ' file=' . __FILE__ . ' line=' . __LINE__ . ' requested_path=' . $path . ' resolved_path=' . ($real_path ? $real_path : '') . ' exists=' . ($real_path && file_exists($real_path) ? 1 : 0) . ' readable=' . ($real_path && is_readable($real_path) ? 1 : 0));
            self::download_invoice_fail(404, 'not_found', $order_id, $started_at, 'invoice_path_invalid');
        }
        if (!is_file($real_path) || !preg_match('/\.pdf$/i', basename($real_path))) {
            self::download_invoice_fail(404, 'not_found', $order_id, $started_at, 'invoice_not_pdf');
        }
        self::gate_log('[FB_GATE_0_5] step=download_resolve order=' . $order_id . ' file=' . __FILE__ . ' line=' . __LINE__ . ' requested_path=' . $path . ' resolved_path=' . $real_path . ' exists=' . (file_exists($real_path) ? 1 : 0) . ' readable=' . (is_readable($real_path) ? 1 : 0));

        $filename = 'factura-' . $order_id . '.pdf';

        $disposition = self::get_pdf_disposition();

        self::log_download_invoice_event('ok', $order_id, $started_at, [
            'http_code' => 200,
            'disposition' => $disposition,
        ]);
        self::stream_pdf_download($real_path, $filename, $disposition);
    }

    /** Admin courtesy document PDF download. */
    public static function download_courtesy_document_handler() {
        $started_at = microtime(true);

        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        $document_key = isset($_GET['document_key']) ? sanitize_text_field(wp_unslash($_GET['document_key'])) : '';

        if (!$order_id || !wp_verify_nonce($nonce, 'dacar_fb_download_courtesy_document_' . $order_id)) {
            self::download_courtesy_document_fail(403, 'forbidden', $order_id, $started_at, 'invalid_nonce');
        }

        $order = \DacarDigital\FacturasBonitas\FB_Order_Meta::get_order($order_id);
        if (!$order) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'order_not_found');
        }

        if (!self::can_current_user_download_order_invoice($order_id, $order)) {
            self::download_courtesy_document_fail(404, 'forbidden', $order_id, $started_at, 'ownership_denied');
        }

        if (!class_exists('\\DacarDigital\\FacturasBonitas\\FB_Document_Output_Facade')) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_locator_missing');
        }

        if (!self::courtesy_document_key_matches($order_id, $document_key)) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_reference_mismatch');
        }

        $real_path = \DacarDigital\FacturasBonitas\FB_Document_Output_Facade::locate($order);
        if ($real_path === '' || !is_readable($real_path)) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_path_invalid');
        }

        if (!is_file($real_path) || !preg_match('/\.pdf$/i', basename($real_path))) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_not_pdf');
        }

        $filename = self::get_courtesy_download_filename($order_id);
        $disposition = self::get_pdf_disposition();

        self::log_download_courtesy_document_event('ok', $order_id, $started_at, [
            'http_code' => 200,
            'disposition' => $disposition,
        ]);
        self::stream_pdf_download($real_path, $filename, $disposition);
    }

    private static function can_current_user_download_order_invoice($order_id, $order) {
        $order_id = absint($order_id);
        if (!$order_id || !$order) {
            return false;
        }

        if (current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('edit_shop_orders')) {
            return true;
        }

        if (!is_user_logged_in()) {
            return false;
        }

        $current_user_id = get_current_user_id();
        if (!$current_user_id) {
            return false;
        }

        if (method_exists($order, 'get_user_id')) {
            $owner_user_id = absint($order->get_user_id());
            if ($owner_user_id > 0 && $owner_user_id === $current_user_id) {
                return true;
            }
        }

        return false;
    }

    private static function download_invoice_fail($status_code, $result, $order_id, $started_at, $error_code = '') {
        self::log_download_invoice_event($result, $order_id, $started_at, [
            'http_code' => absint($status_code),
            'error_code' => (string) $error_code,
        ]);

        if (!headers_sent()) {
            status_header(absint($status_code));
            nocache_headers();
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        exit;
    }

    private static function download_courtesy_document_fail($status_code, $result, $order_id, $started_at, $error_code = '') {
        self::log_download_courtesy_document_event($result, $order_id, $started_at, [
            'http_code' => absint($status_code),
            'error_code' => (string) $error_code,
        ]);

        if (!headers_sent()) {
            status_header(absint($status_code));
            nocache_headers();
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }

        exit;
    }

    private static function stream_pdf_download($real_path, $filename, $disposition = 'inline') {
        $disposition = $disposition === 'attachment' ? 'attachment' : 'inline';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        nocache_headers();
        header('Content-Length: ' . filesize($real_path));
        readfile($real_path);
        exit;
    }

    private static function get_pdf_disposition() {
        $disposition = isset($_GET['disposition']) ? sanitize_key(wp_unslash($_GET['disposition'])) : 'inline';
        return $disposition === 'attachment' ? 'attachment' : 'inline';
    }

    private static function courtesy_document_key_matches($order_id, string $document_key): bool {
        $document_key = trim(sanitize_text_field($document_key));
        if ($document_key === '') {
            return false;
        }

        $reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (!is_array($reference) || empty($reference)) {
            return false;
        }

        $normalized = self::normalize_invoice_reference_for_lookup($document_key);
        $candidate_keys = [
            (string) ($reference['logical_key'] ?? ''),
            (string) ($reference['document_id'] ?? ''),
        ];

        foreach ($candidate_keys as $candidate) {
            if ($candidate === '') {
                continue;
            }
            if ($candidate === $document_key) {
                return true;
            }
            if (!empty($normalized['is_valid']) && self::invoice_references_share_logical_key($document_key, $candidate)) {
                return true;
            }
        }

        return false;
    }

    private static function get_courtesy_download_filename($order_id): string {
        $number = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_number', true, '');
        $number = strtoupper((string) $number);
        $number = preg_replace('/[^A-Z0-9]+/', '-', $number);
        $number = trim((string) $number, '-');

        if ($number !== '') {
            return sanitize_file_name('documento-cortesia-' . $number . '-pedido-' . absint($order_id) . '.pdf');
        }

        return sanitize_file_name('documento-cortesia-pedido-' . absint($order_id) . '.pdf');
    }

    private static function log_download_invoice_event($result, $order_id, $started_at, array $extra = []) {
        if (!class_exists('\\DacarDigital\\FacturasBonitas\\FB_Logger')) {
            return;
        }

        $duration_ms = 0;
        if (is_numeric($started_at) && (float) $started_at > 0) {
            $duration_ms = (int) round((microtime(true) - (float) $started_at) * 1000);
            if ($duration_ms < 0) {
                $duration_ms = 0;
            }
        }

        $context = [
            'action' => 'download_invoice',
            'result' => (string) $result,
            'duration_ms' => $duration_ms,
        ];

        if (defined('WP_DEBUG') && WP_DEBUG) {
            $context['order_id'] = absint($order_id);
        }

        foreach ($extra as $key => $value) {
            $context[$key] = $value;
        }

        \DacarDigital\FacturasBonitas\FB_Logger::log('INFO', 'download_invoice', $context);
    }

    private static function log_download_courtesy_document_event($result, $order_id, $started_at, array $extra = []) {
        if (!class_exists('\\DacarDigital\\FacturasBonitas\\FB_Logger')) {
            return;
        }

        $duration_ms = 0;
        if (is_numeric($started_at) && (float) $started_at > 0) {
            $duration_ms = (int) round((microtime(true) - (float) $started_at) * 1000);
            if ($duration_ms < 0) {
                $duration_ms = 0;
            }
        }

        $context = [
            'action' => 'download_courtesy_document',
            'result' => (string) $result,
            'duration_ms' => $duration_ms,
        ];

        if (defined('WP_DEBUG') && WP_DEBUG) {
            $context['order_id'] = absint($order_id);
        }

        foreach ($extra as $key => $value) {
            $context[$key] = $value;
        }

        \DacarDigital\FacturasBonitas\FB_Logger::log('INFO', 'download_courtesy_document', $context);
    }
    /**
     * Resolve the public invoice reference used in the A4 cabin to a Woo order id.
     *
     * The visible contract is the invoice number. Numeric order ids remain as a
     * compatibility fallback for existing internal workflows.
     *
     * @param mixed $raw_reference
     * @return array{input:string,order_id:int,document_reference:string,matched_by:string}
     */
    private static function resolve_invoice_lookup_reference($raw_reference): array {
        $input = trim(sanitize_text_field((string) $raw_reference));
        $result = [
            'input' => $input,
            'order_id' => 0,
            'document_reference' => '',
            'matched_by' => '',
            'output_kind' => '',
        ];

        if ($input === '' || !function_exists('wc_get_order')) {
            return $result;
        }

        $normalized = self::normalize_invoice_reference_for_lookup($input);
        if (!empty($normalized['is_valid']) && self::is_courtesy_lookup_series((string) ($normalized['series'] ?? ''))) {
            $order_id = self::find_order_id_by_courtesy_reference($input);
            if ($order_id > 0) {
                $result['order_id'] = $order_id;
                $result['document_reference'] = self::get_order_courtesy_reference_label($order_id);
                $result['matched_by'] = 'courtesy_reference';
                $result['output_kind'] = 'courtesy';
            }
            return $result;
        }

        $order_id = self::find_order_id_by_invoice_reference($input);
        if ($order_id > 0) {
            $result['order_id'] = $order_id;
            $result['document_reference'] = self::get_order_invoice_reference_label($order_id);
            $result['matched_by'] = 'invoice_reference';
            $result['output_kind'] = 'fiscal';
            return $result;
        }

        if (ctype_digit($input)) {
            $fallback_order_id = absint($input);
            if ($fallback_order_id > 0 && wc_get_order($fallback_order_id)) {
                $result['order_id'] = $fallback_order_id;
                $has_fiscal_output = self::order_has_fiscal_output($fallback_order_id);
                $has_courtesy_output = self::order_has_courtesy_output($fallback_order_id);

                if ($has_fiscal_output || !$has_courtesy_output) {
                    $result['document_reference'] = self::get_order_invoice_reference_label($fallback_order_id);
                    $result['matched_by'] = 'order_id';
                    $result['output_kind'] = 'fiscal';
                } else {
                    $result['document_reference'] = self::get_order_courtesy_reference_label($fallback_order_id);
                    $result['matched_by'] = 'order_id_courtesy';
                    $result['output_kind'] = 'courtesy';
                }
            }
        }

        return $result;
    }

    private static function order_has_fiscal_output(int $order_id): bool {
        $invoice_path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '');
        if (is_string($invoice_path) && trim($invoice_path) !== '') {
            return true;
        }

        $reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_document_output_reference_v1', true, []);
        if (is_array($reference) && !empty($reference)) {
            return true;
        }
        if (is_string($reference) && trim($reference) !== '') {
            return true;
        }

        $legacy = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_number', true, '');
        return is_string($legacy) && trim($legacy) !== '';
    }

    private static function order_has_courtesy_output(int $order_id): bool {
        $courtesy_path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_path', true, '');
        if (is_string($courtesy_path) && trim($courtesy_path) !== '') {
            return true;
        }

        $reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (is_array($reference) && !empty($reference)) {
            return true;
        }

        $number = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_number', true, '');
        return is_string($number) && trim($number) !== '';
    }

    private static function find_order_id_by_courtesy_reference(string $reference): int {
        if ($reference === '' || !function_exists('wc_get_orders')) {
            return 0;
        }

        $lookup = self::normalize_invoice_reference_for_lookup($reference);
        if (empty($lookup['is_valid']) || !self::is_courtesy_lookup_series((string) ($lookup['series'] ?? ''))) {
            return 0;
        }

        $candidate_ids = [];
        if ($lookup['logical_key'] !== '') {
            $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
                [
                    'key' => '_dacar_fb_courtesy_document_output_reference_v1',
                    'value' => (string) $lookup['logical_key'],
                    'compare' => 'LIKE',
                ],
            ]));
        }

        $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
            [
                'key' => '_dacar_fb_courtesy_document_output_reference_v1',
                'value' => $reference,
                'compare' => 'LIKE',
            ],
        ]));

        $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
            [
                'key' => '_dacar_fb_courtesy_document_number',
                'value' => $reference,
                'compare' => '=',
            ],
        ]));

        if ($lookup['series'] !== '' && $lookup['sequence_year'] > 0) {
            $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
                'relation' => 'AND',
                [
                    'key' => '_dacar_fb_courtesy_document_output_reference_v1',
                    'value' => (string) $lookup['series'],
                    'compare' => 'LIKE',
                ],
                [
                    'key' => '_dacar_fb_courtesy_document_output_reference_v1',
                    'value' => (string) $lookup['sequence_year'],
                    'compare' => 'LIKE',
                ],
            ], 50));
        }

        foreach (array_unique(array_map('absint', $candidate_ids)) as $candidate_id) {
            $candidate_id = absint($candidate_id);
            if ($candidate_id > 0 && self::order_matches_courtesy_reference($candidate_id, $reference)) {
                return $candidate_id;
            }
        }

        return 0;
    }

    private static function find_order_id_by_invoice_reference(string $reference): int {
        if ($reference === '' || !function_exists('wc_get_orders')) {
            return 0;
        }

        $lookup = self::normalize_invoice_reference_for_lookup($reference);
        $candidate_ids = [];

        if (!empty($lookup['is_valid']) && $lookup['logical_key'] !== '') {
            $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
                [
                    'key' => '_dacar_fb_document_output_reference_v1',
                    'value' => (string) $lookup['logical_key'],
                    'compare' => 'LIKE',
                ],
            ]));
        }

        $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
            [
                'key' => '_dacar_fb_document_output_reference_v1',
                'value' => $reference,
                'compare' => 'LIKE',
            ],
        ]));

        if (!empty($lookup['is_valid']) && $lookup['series'] !== '' && $lookup['sequence_year'] > 0) {
            $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
                'relation' => 'AND',
                [
                    'key' => '_dacar_fb_document_output_reference_v1',
                    'value' => (string) $lookup['series'],
                    'compare' => 'LIKE',
                ],
                [
                    'key' => '_dacar_fb_document_output_reference_v1',
                    'value' => (string) $lookup['sequence_year'],
                    'compare' => 'LIKE',
                ],
            ], 50));
        }

        $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
            [
                'key' => '_dacar_fb_invoice_number',
                'value' => $reference,
                'compare' => '=',
            ],
        ]));

        if (!empty($lookup['is_valid']) && $lookup['series'] !== '' && $lookup['sequence_year'] > 0) {
            $candidate_ids = array_merge($candidate_ids, self::get_invoice_lookup_candidate_ids([
                'relation' => 'AND',
                [
                    'key' => '_dacar_fb_invoice_number',
                    'value' => (string) $lookup['series'],
                    'compare' => 'LIKE',
                ],
                [
                    'key' => '_dacar_fb_invoice_number',
                    'value' => (string) $lookup['sequence_year'],
                    'compare' => 'LIKE',
                ],
            ], 50));
        }

        foreach (array_unique(array_map('absint', $candidate_ids)) as $candidate_id) {
            $candidate_id = absint($candidate_id);
            if ($candidate_id > 0 && self::order_matches_invoice_reference($candidate_id, $reference)) {
                return $candidate_id;
            }
        }

        return 0;
    }

    private static function order_matches_invoice_reference(int $order_id, string $reference): bool {
        $lookup = self::normalize_invoice_reference_for_lookup($reference);
        $modern = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_document_output_reference_v1', true, []);
        if (is_array($modern)) {
            if (!empty($lookup['is_valid']) && !empty($modern['logical_key']) && (string) $modern['logical_key'] === (string) $lookup['logical_key']) {
                return true;
            }

            if (isset($modern['document_id']) && (string) $modern['document_id'] === $reference) {
                return true;
            }

            if (!empty($lookup['is_valid']) && !empty($modern['document_id']) && self::invoice_references_share_logical_key($reference, (string) $modern['document_id'])) {
                return true;
            }
        }

        if (is_string($modern) && $modern === $reference) {
            return true;
        }
        if (is_string($modern) && !empty($lookup['is_valid']) && self::invoice_references_share_logical_key($reference, $modern)) {
            return true;
        }

        $legacy = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_number', true, '');
        if (is_string($legacy) && $legacy === $reference) {
            return true;
        }

        return is_string($legacy) && !empty($lookup['is_valid']) && self::invoice_references_share_logical_key($reference, $legacy);
    }

    private static function order_matches_courtesy_reference(int $order_id, string $reference): bool {
        $lookup = self::normalize_invoice_reference_for_lookup($reference);
        if (empty($lookup['is_valid']) || !self::is_courtesy_lookup_series((string) ($lookup['series'] ?? ''))) {
            return false;
        }

        $modern = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (is_array($modern)) {
            if (!empty($modern['logical_key']) && (string) $modern['logical_key'] === (string) $lookup['logical_key']) {
                return true;
            }

            if (!empty($modern['document_id']) && self::invoice_references_share_logical_key($reference, (string) $modern['document_id'])) {
                return true;
            }
        }

        $number = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_number', true, '');
        return is_string($number) && self::invoice_references_share_logical_key($reference, $number);
    }

    private static function get_order_invoice_reference_label(int $order_id): string {
        $modern = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_document_output_reference_v1', true, []);
        if (is_array($modern) && !empty($modern['document_id'])) {
            return (string) $modern['document_id'];
        }

        if (is_string($modern) && $modern !== '') {
            return $modern;
        }

        $legacy = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_number', true, '');
        if (is_string($legacy) && $legacy !== '') {
            return $legacy;
        }

        return '#' . $order_id;
    }

    private static function get_order_courtesy_reference_label(int $order_id): string {
        $modern = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (is_array($modern) && !empty($modern['document_id'])) {
            return (string) $modern['document_id'];
        }

        $number = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_number', true, '');
        if (is_string($number) && $number !== '') {
            return $number;
        }

        return '#' . $order_id;
    }

    private static function get_order_courtesy_logical_key(int $order_id): string {
        $modern = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (is_array($modern) && !empty($modern['logical_key'])) {
            return (string) $modern['logical_key'];
        }

        $logical_key = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_logical_key', true, '');
        if (is_string($logical_key) && $logical_key !== '') {
            return $logical_key;
        }

        $number = self::get_order_courtesy_reference_label($order_id);
        $lookup = self::normalize_invoice_reference_for_lookup($number);
        return !empty($lookup['is_valid']) ? (string) $lookup['logical_key'] : '';
    }

    /**
     * @param array<int|string,mixed> $meta_query
     * @return int[]
     */
    private static function get_invoice_lookup_candidate_ids(array $meta_query, int $limit = 20): array {
        if (empty($meta_query) || !function_exists('wc_get_orders')) {
            return [];
        }

        $ids = wc_get_orders([
            'limit' => max(1, $limit),
            'return' => 'ids',
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => $meta_query,
        ]);

        return array_values(array_filter(array_map('absint', (array) $ids)));
    }

    /**
     * @return array{input:string,logical_key:string,series:string,sequence_year:int,sequence_value:int,is_valid:bool}
     */
    private static function normalize_invoice_reference_for_lookup(string $reference): array {
        $input = trim(sanitize_text_field($reference));
        $empty = [
            'input' => $input,
            'logical_key' => '',
            'series' => '',
            'sequence_year' => 0,
            'sequence_value' => 0,
            'is_valid' => false,
        ];

        if ($input === '' || !class_exists('DacarDigital\\FacturasBonitas\\FB_Document_Number_Normalizer')) {
            return $empty;
        }

        $normalized = \DacarDigital\FacturasBonitas\FB_Document_Number_Normalizer::normalize($input);
        if (empty($normalized['is_valid'])) {
            return $empty;
        }

        return [
            'input' => $input,
            'logical_key' => (string) ($normalized['logical_key'] ?? ''),
            'series' => (string) ($normalized['series'] ?? ''),
            'sequence_year' => absint($normalized['sequence_year'] ?? 0),
            'sequence_value' => absint($normalized['sequence_value'] ?? 0),
            'is_valid' => true,
        ];
    }

    private static function is_courtesy_lookup_series(string $series): bool {
        $normalized = FB_Numbering_Series::canonicalize($series, false);
        if (empty($normalized['ok'])) {
            return false;
        }
        $root = explode('/', (string) $normalized['series'], 2)[0] ?? '';
        return in_array($root, ['DCFR', 'DC'], true);
    }

    private static function invoice_references_share_logical_key(string $left, string $right): bool {
        $left = self::normalize_invoice_reference_for_lookup($left);
        $right = self::normalize_invoice_reference_for_lookup($right);

        return !empty($left['is_valid'])
            && !empty($right['is_valid'])
            && $left['logical_key'] !== ''
            && $left['logical_key'] === $right['logical_key'];
    }

    /** Invoices screen. */
    public static function render_pdfs_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('No tienes permisos para acceder a esta sección.', 'dacar-digital-facturas-bonitas'), 403);
        }

        $can_simple_listing = self::plan_can('pdf.simple_listing', 'pdf_simple_listing');

        $request_method = isset($_SERVER['REQUEST_METHOD'])
            ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])))
            : '';
        $filters = self::get_pdf_list_state();
        $rows_data = self::build_pdf_rows($filters);
        $rows = $rows_data['rows'];
        $total_rows = $rows_data['total'];
        $current_page = $filters['page'];
        $limit = $filters['limit'];
        $total_pages = $limit > 0 ? (int) ceil($total_rows / $limit) : 1;
        $facturas_view = isset($_REQUEST['facturas_view']) ? sanitize_key(wp_unslash($_REQUEST['facturas_view'])) : 'cabina';
        if (!in_array($facturas_view, ['emitidas', 'cabina'], true)) {
            $facturas_view = 'cabina';
        }
        if ($facturas_view === 'emitidas' && !$can_simple_listing) {
            $facturas_view = 'cabina';
        }
        $pdf_notice = '';
        $pdf_notice_type = '';
        $pdf_url = '';
        $lookup_order_id = 0;
        $lookup_reference = '';
        $lookup_display_reference = '';
        $lookup_output_kind = '';
        if ($request_method === 'POST' && (isset($_POST['dacar_fb_lookup_invoice_reference']) || isset($_POST['dacar_fb_lookup_order_id']))) {
            $facturas_view = 'cabina';
            if (!current_user_can('manage_options')) {
                $pdf_notice = __('No tienes permisos para buscar facturas.', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } elseif (!check_admin_referer('dacar_fb_lookup_action', 'dacar_fb_lookup_nonce')) {
                $pdf_notice = __('Nonce inválido para buscar facturas.', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } else {
                $raw_lookup = isset($_POST['dacar_fb_lookup_invoice_reference'])
                    ? wp_unslash($_POST['dacar_fb_lookup_invoice_reference'])
                    : wp_unslash($_POST['dacar_fb_lookup_order_id']);
                $lookup_context = self::build_cabina_lookup_context($raw_lookup);
                $lookup_reference = $lookup_context['lookup_reference'];
                $lookup_display_reference = $lookup_context['lookup_display_reference'];
                $lookup_order_id = $lookup_context['lookup_order_id'];
                $lookup_output_kind = $lookup_context['output_kind'];

                if (!empty($lookup_context['lookup_success'])) {
                    $persist_reference = self::get_cabina_persist_reference($lookup_context);
                    wp_safe_redirect(add_query_arg(
                        [
                            'page' => 'facturas-bonitas-pdfs',
                            'facturas_view' => 'cabina',
                            'dacar_fb_cabina_reference' => $persist_reference,
                            'dacar_fb_cabina_loaded' => '1',
                        ],
                        admin_url('admin.php')
                    ));
                    exit;
                }

                $pdf_notice = $lookup_context['pdf_notice'];
                $pdf_notice_type = $lookup_context['pdf_notice_type'];
            }
        }

        if ($pdf_notice === '' && $request_method !== 'POST' && isset($_GET['dacar_fb_cabina_reference'])) {
            $facturas_view = 'cabina';
            $lookup_context = self::build_cabina_lookup_context(wp_unslash($_GET['dacar_fb_cabina_reference']));
            $lookup_reference = $lookup_context['lookup_reference'];
            $lookup_display_reference = $lookup_context['lookup_display_reference'];
            $lookup_order_id = $lookup_context['lookup_order_id'];
            $lookup_output_kind = $lookup_context['output_kind'];
            $pdf_url = $lookup_context['pdf_url'];
            $pdf_notice = !empty($_GET['dacar_fb_cabina_loaded'])
                ? $lookup_context['pdf_notice']
                : '';
            $pdf_notice_type = $lookup_context['pdf_notice_type'];
        }

        include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/pdfs-page.php';
    }

    private static function plan_can($canonical, $legacy = '') {
        if (!class_exists(FB_Plan::class)) {
            return false;
        }

        if (FB_Plan::can((string) $canonical, true)) {
            return true;
        }

        return $legacy !== '' && FB_Plan::can((string) $legacy, true);
    }

    private static function get_pdf_list_state(): array {
        $page = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $limit = isset($_GET['limit']) ? absint($_GET['limit']) : 25;
        if ($limit <= 0 || $limit > 25) {
            $limit = 25;
        }

        return [
            'page' => $page,
            'limit' => $limit,
        ];
    }

    private static function build_cabina_lookup_context($raw_lookup): array {
        $result = [
            'pdf_notice' => '',
            'pdf_notice_type' => '',
            'pdf_url' => '',
            'lookup_order_id' => 0,
            'lookup_reference' => '',
            'lookup_display_reference' => '',
            'output_kind' => '',
            'lookup_success' => false,
        ];

        $lookup = self::resolve_invoice_lookup_reference($raw_lookup);
        $result['lookup_reference'] = $lookup['input'];
        $result['lookup_display_reference'] = $lookup['document_reference'];
        $result['output_kind'] = in_array((string) ($lookup['output_kind'] ?? ''), ['fiscal', 'courtesy'], true)
            ? (string) $lookup['output_kind']
            : '';
        $order_id = absint($lookup['order_id']);
        $result['lookup_order_id'] = $order_id;

        if (!function_exists('wc_get_order')) {
            $result['pdf_notice'] = __('WooCommerce no esta activo. La busqueda de salidas PDF ligadas a pedidos no esta disponible en modo limitado.', 'dacar-digital-facturas-bonitas');
            $result['pdf_notice_type'] = 'error';
            return $result;
        }

        if ($result['lookup_reference'] === '') {
            $result['pdf_notice'] = __('Introduce un número de factura para cargar el PDF.', 'dacar-digital-facturas-bonitas');
            $result['pdf_notice_type'] = 'error';
            return $result;
        }

        if (!$order_id || !wc_get_order($order_id)) {
            $result['pdf_notice'] = sprintf(
                /* translators: %s: requested document reference. */
                __('No se encontró ningún documento con la referencia "%s".', 'dacar-digital-facturas-bonitas'),
                $result['lookup_reference']
            );
            $result['pdf_notice_type'] = 'error';
            return $result;
        }

        if ($result['output_kind'] === '') {
            $result['pdf_notice'] = __('No se pudo determinar el tipo de documento.', 'dacar-digital-facturas-bonitas');
            $result['pdf_notice_type'] = 'error';
            return $result;
        }

        if ($result['output_kind'] === 'courtesy') {
            $document_key = self::get_order_courtesy_logical_key($order_id);
            if ($document_key === '') {
                $result['pdf_notice'] = __('No se pudo determinar el tipo de documento.', 'dacar-digital-facturas-bonitas');
                $result['pdf_notice_type'] = 'error';
                return $result;
            }

            $nonce = wp_create_nonce('dacar_fb_download_courtesy_document_' . $order_id);
            $result['pdf_url'] = add_query_arg(
                [
                    'action' => 'dacar_fb_download_courtesy_document',
                    'order_id' => $order_id,
                    'document_key' => $document_key,
                    '_wpnonce' => $nonce,
                ],
                admin_url('admin-post.php')
            );
        } else {
            $nonce = wp_create_nonce('dacar_fb_download_invoice_' . $order_id);
            $result['pdf_url'] = add_query_arg(
                [
                    'action' => 'dacar_fb_download_invoice',
                    'order_id' => $order_id,
                    '_wpnonce' => $nonce,
                ],
                admin_url('admin-post.php')
            );
        }

        $display_reference = $result['lookup_display_reference'] !== '' ? $result['lookup_display_reference'] : $result['lookup_reference'];
        $result['pdf_notice'] = $result['output_kind'] === 'courtesy'
            ? sprintf(
                /* translators: %s: courtesy document reference. */
                __('Documento de cortesía %s encontrado.', 'dacar-digital-facturas-bonitas'),
                $display_reference
            )
            : sprintf(
                /* translators: %s: invoice reference. */
                __('Factura %s encontrada.', 'dacar-digital-facturas-bonitas'),
                $display_reference
            );
        $result['pdf_notice_type'] = 'success';
        $result['lookup_success'] = true;

        return $result;
    }

    private static function get_cabina_persist_reference(array $lookup_context): string {
        $lookup_reference = isset($lookup_context['lookup_reference']) ? trim((string) $lookup_context['lookup_reference']) : '';
        $display_reference = isset($lookup_context['lookup_display_reference']) ? trim((string) $lookup_context['lookup_display_reference']) : '';
        $order_id = absint($lookup_context['lookup_order_id'] ?? 0);

        if ($display_reference !== '' && !self::is_order_id_fallback_label($display_reference, $order_id)) {
            return $display_reference;
        }

        if ($lookup_reference !== '') {
            return $lookup_reference;
        }

        return $order_id > 0 ? (string) $order_id : '';
    }

    private static function is_order_id_fallback_label(string $reference, int $order_id): bool {
        $reference = trim($reference);
        if ($reference === '') {
            return false;
        }

        if ($order_id > 0 && $reference === '#' . $order_id) {
            return true;
        }

        return (bool) preg_match('/^#\\d+$/', $reference);
    }

    private static function build_pdf_rows(array $filters) {
        $rows = [];

        foreach (self::get_invoice_order_ids() as $order_id) {
            $rows = array_merge($rows, self::build_document_rows_for_order($order_id));
        }

        usort($rows, function ($a, $b) {
            return $b['timestamp'] <=> $a['timestamp'];
        });

        $total = count($rows);
        $offset = ($filters['page'] - 1) * $filters['limit'];
        $rows = array_slice($rows, $offset, $filters['limit']);

        return [
            'rows'  => $rows,
            'total' => $total,
        ];
    }

    private static function build_document_rows_for_order(int $order_id): array {
        $rows = [];

        $invoice_path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '');
        $invoice_path = is_string($invoice_path) ? trim($invoice_path) : '';
        $safe_invoice_path = $invoice_path !== ''
            ? \DacarDigital\FacturasBonitas\FB_Storage::resolve_invoice_path($invoice_path)
            : '';
        if ($safe_invoice_path !== '' && is_readable($safe_invoice_path)) {
            $generated_at = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_generated_at', true, '');
            $rows[] = self::build_document_row(
                $order_id,
                'fiscal',
                self::get_order_invoice_reference_label($order_id),
                '',
                $safe_invoice_path,
                $generated_at
            );
        }

        $courtesy_path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_path', true, '');
        $courtesy_path = is_string($courtesy_path) ? trim($courtesy_path) : '';
        $safe_courtesy_path = $courtesy_path !== ''
            ? \DacarDigital\FacturasBonitas\FB_Storage::resolve_courtesy_document_path($courtesy_path)
            : '';
        if (
            ($safe_courtesy_path === '' || !is_readable($safe_courtesy_path))
            && class_exists('\\DacarDigital\\FacturasBonitas\\FB_Courtesy_Output_Locator')
        ) {
            $safe_courtesy_path = \DacarDigital\FacturasBonitas\FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id);
        }

        if ($safe_courtesy_path !== '' && is_readable($safe_courtesy_path)) {
            $generated_at = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_generated_at', true, '');
            $rows[] = self::build_document_row(
                $order_id,
                'courtesy',
                self::get_order_courtesy_reference_label($order_id),
                self::get_order_courtesy_logical_key($order_id),
                $safe_courtesy_path,
                $generated_at
            );
        }

        return $rows;
    }

    private static function build_document_row($order_id, string $output_kind, string $document_reference, string $document_key, string $file_path, $generated_at): array {
        $timestamp = 0;
        if (!empty($generated_at)) {
            $timestamp = is_numeric($generated_at) ? absint($generated_at) : (int) strtotime((string) $generated_at);
        } elseif (is_file($file_path)) {
            $timestamp = absint(filemtime($file_path));
        }

        return [
            'order_id'            => absint($order_id),
            'output_kind'         => $output_kind,
            'document_reference'  => $document_reference,
            'document_key'        => $document_key,
            'timestamp'           => max(0, $timestamp),
            'file_path'           => $file_path,
        ];
    }

    private static function get_invoice_order_ids(): array {
        if (!function_exists('wc_get_orders')) {
            return [];
        }

        $args = [
            'limit'   => -1,
            'return'  => 'ids',
            'orderby' => 'date',
            'order'   => 'DESC',
        ];

        if (function_exists('wc_get_order_statuses')) {
            $args['status'] = array_map(static function ($status) {
                return strpos($status, 'wc-') === 0 ? substr($status, 3) : $status;
            }, array_keys(wc_get_order_statuses()));
        }

        return array_values(array_unique(array_filter(array_map('absint', wc_get_orders($args)))));
    }

    /** Settings screen. */
    public static function render_page() {
        $settings = self::settings_with_provider_state();
        $active_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';
        $support_admin_provider = class_exists(FB_Provider_Coordinator::class)
            ? FB_Provider_Coordinator::support_admin_provider()
            : null;
        $support_admin_tab = null;
        $support_admin_html = '';
        if ($support_admin_provider instanceof FB_Support_Admin_Provider_Interface) {
            try {
                $candidate_tab = $support_admin_provider->tab_definition();
                if (
                    is_array($candidate_tab)
                    && isset($candidate_tab['slug'], $candidate_tab['title'], $candidate_tab['capability'])
                    && 1 === preg_match('/^[a-z][a-z0-9_-]{0,63}$/', (string) $candidate_tab['slug'])
                    && '' !== trim((string) $candidate_tab['title'])
                    && 'manage_options' === (string) $candidate_tab['capability']
                ) {
                    $support_admin_tab = [
                        'slug' => sanitize_key((string) $candidate_tab['slug']),
                        'title' => sanitize_text_field((string) $candidate_tab['title']),
                        'capability' => 'manage_options',
                    ];
                }
            } catch (\Throwable $throwable) {
                $support_admin_tab = null;
            }
        }
        if ($active_tab === 'pdf') {
            wp_safe_redirect(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina'));
            exit;
        }
        $general_notice = '';
        $general_notice_type = '';
        if (!function_exists('wc_get_order')) {
            $general_notice = __('WooCommerce no esta activo. Puedes seguir usando Facturas Bonitas en WordPress.', 'dacar-digital-facturas-bonitas');
            $general_notice_type = 'info';
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dacar_fb_general_nonce'])) {
            if (!current_user_can('manage_options')) {
                $general_notice = __('No tienes permisos para guardar estos ajustes.', 'dacar-digital-facturas-bonitas');
                $general_notice_type = 'error';
            } elseif (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dacar_fb_general_nonce'])), 'dacar_fb_save_general_settings')) {
                $general_notice = __('Nonce inválido para guardar.', 'dacar-digital-facturas-bonitas');
                $general_notice_type = 'error';
            } else {
                $incoming = isset($_POST['dacar_fb_settings']) && is_array($_POST['dacar_fb_settings'])
                    ? wp_unslash($_POST['dacar_fb_settings'])
                    : [];

                $incoming = array_merge($settings, $incoming);

                $settings = self::update_common_settings($incoming, $settings);
                if (FB_Settings::has_numbering_validation_errors()) {
                    $general_notice = __('La serie no es válida. Usa uno o dos segmentos alfanuméricos de hasta 7 caracteres.', 'dacar-digital-facturas-bonitas');
                    $general_notice_type = 'error';
                } else {
                    $general_notice = __('Ajustes Free guardados localmente.', 'dacar-digital-facturas-bonitas');
                    $general_notice_type = 'success';
                }
            }
        }

        $preview_html    = '';
        $preview_error   = '';
        $preview_notice  = '';
        $preview_mode    = 'demo';
        $preview_document_type = !empty($settings['document']['courtesy_enabled'])
            ? 'courtesy_document'
            : 'simplified_invoice';

        if (!$preview_html) {
            $preview_mode = 'demo';
        }

        $visual_preview_requested = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (
                current_user_can('manage_options')
                && isset($_POST['dacar_fb_preview_nonce'])
                && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dacar_fb_preview_nonce'])), 'dacar_fb_preview_action')
                && isset($_POST['dacar_fb_settings'])
                && is_array($_POST['dacar_fb_settings'])
                && isset($_POST['dacar_fb_visual_action'])
                && 'preview' === sanitize_key(wp_unslash($_POST['dacar_fb_visual_action']))
            ) {
                $preview_incoming = wp_unslash($_POST['dacar_fb_settings']);
                $candidate = FB_Provider_Coordinator::execute_visual(
                    FB_Provider_Contract::VISUAL_OPERATION_SANITIZE_SETTINGS,
                    ['input' => $preview_incoming, 'stored' => $settings]
                );
                if (is_array($candidate)) {
                    $settings = $candidate;
                    $visual_preview_requested = true;
                }
            }
        }

        $preview_document_type = !empty($settings['document']['courtesy_enabled'])
            ? 'courtesy_document'
            : 'simplified_invoice';

        if (empty($preview_error) && $active_tab === 'bonitas') {
            if (class_exists('DacarDigital\\FacturasBonitas\\FB_Provider_Coordinator')) {
                $preview_settings = $settings;
                $preview_settings['_fb_preview_document_type'] = $preview_document_type;
                $rendered_preview = \DacarDigital\FacturasBonitas\FB_Provider_Coordinator::execute_visual(
                    \DacarDigital\FacturasBonitas\FB_Provider_Contract::VISUAL_OPERATION_RENDER_PREVIEW,
                    [
                        'settings' => $preview_settings,
                        'document_type' => $preview_document_type,
                        'explicit_action' => $visual_preview_requested,
                    ]
                );
                if (is_string($rendered_preview)) {
                    $preview_html = $rendered_preview;
                } else {
                    $preview_error = __('No se pudo cargar el proveedor visual de Bonitas.', 'dacar-digital-facturas-bonitas');
                }
            } else {
                $preview_error = __('No se pudo cargar el preview modular de Bonitas.', 'dacar-digital-facturas-bonitas');
            }
        }
        $visual_selection = class_exists(FB_Provider_Coordinator::class)
            ? FB_Provider_Coordinator::visual_selection()
            : ['provider_id' => '', 'hard_block' => true, 'reason_code' => 'visual_coordinator_unavailable'];
        $visual_admin = false;
        if ($active_tab === 'bonitas' && empty($visual_selection['hard_block'])) {
            $visual_admin = FB_Provider_Coordinator::execute_visual(
                FB_Provider_Contract::VISUAL_OPERATION_RENDER_ADMIN,
                [
                    'action' => 'fragment',
                    'settings' => $settings,
                    'preview_html' => $preview_html,
                    'preview_error' => $preview_error,
                    'preview_document_type' => $preview_document_type,
                ]
            );
        }
        if (
            is_array($support_admin_tab)
            && $active_tab === $support_admin_tab['slug']
            && current_user_can($support_admin_tab['capability'])
        ) {
            try {
                $rendered_support = $support_admin_provider->render([
                    'active_tab' => $active_tab,
                    'page_slug' => 'facturas-bonitas',
                ]);
                $support_admin_html = is_string($rendered_support) ? $rendered_support : '';
            } catch (\Throwable $throwable) {
                $support_admin_html = '';
            }
        }
        include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/settings-page.php';
    }
    private static function gate_log($line)
    {
        if (class_exists('DacarDigital\\FacturasBonitas\\FB_Logger') && method_exists('DacarDigital\\FacturasBonitas\\FB_Logger', 'gate_log')) {
            \DacarDigital\FacturasBonitas\FB_Logger::gate_log($line);
        }
    }

}
