<?php

namespace DacarDigital\FacturasBonitas;

if ( ! defined('ABSPATH') ) {
    exit;
}


class FB_Admin {

    private static $initialized = false;

    /** Admin bootstrap. */
    public static function init() {
        if (self::$initialized) { return; }
        self::$initialized = true;
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        add_action('admin_notices', [__CLASS__, 'issuer_notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_post_dacar_fb_download_invoice', [__CLASS__, 'download_invoice_handler']);
        add_action('admin_post_dacar_fb_download_courtesy_document', [__CLASS__, 'download_courtesy_document_handler']);
        add_action('admin_post_dacar_fb_recover_pdf', [__CLASS__, 'recover_pdf_handler']);
        add_action('woocommerce_admin_order_data_after_order_details', [__CLASS__, 'pdf_recovery_control']);
        add_action('admin_post_dacar_fb_regenerate_invoice', [__CLASS__, 'regenerate_invoice_handler']);
        add_action('admin_post_dacar_fb_license_activate', [__CLASS__, 'license_activate_handler']);
        add_action('admin_post_dacar_fb_license_sync_entitlement', [__CLASS__, 'license_sync_entitlement_handler']);
        add_action('admin_post_dacar_fb_license_deactivate', [__CLASS__, 'license_deactivate_handler']);
        add_action('wp_ajax_dacar_fb_regenerate_bonitas_assets', [__CLASS__, 'regenerate_bonitas_assets_handler']);
        add_action('wp_ajax_dacar_fb_visual_session_create', [__CLASS__, 'visual_session_create_handler']);
        add_action('wp_ajax_dacar_fb_visual_session_preview', [__CLASS__, 'visual_session_preview_handler']);
        add_action('wp_ajax_dacar_fb_visual_config_save', [__CLASS__, 'visual_config_save_handler']);
        add_action('wp_ajax_dacar_fb_visual_config_get', [__CLASS__, 'visual_config_get_handler']);
        add_action('wp_ajax_dacar_fb_visual_draft_save', [__CLASS__, 'visual_draft_save_handler']);
        add_action('wp_ajax_dacar_fb_visual_draft_discard', [__CLASS__, 'visual_draft_discard_handler']);
        add_action('admin_post_dacar_fb_visual_nojs_reject', [__CLASS__, 'visual_nojs_reject_handler']);
    }

    public static function issuer_notice(): void {
        if (!current_user_can('manage_options')) { return; }
        $screen = get_current_screen();
        if (!$screen || !in_array($screen->id, ['toplevel_page_facturas-bonitas', 'woocommerce_page_wc-orders', 'shop_order', 'edit-shop_order'], true)) {
            return;
        }
        if (($screen->id === 'toplevel_page_facturas-bonitas' && self::active_settings_tab() === 'general')
            || FB_Settings::issuer_ready()) {
            return;
        }
        printf('<div class="notice notice-warning"><p><a href="%s">%s</a></p></div>',
            esc_url(admin_url('admin.php?page=facturas-bonitas&tab=general')),
            esc_html_x('Complete your business details in General before issuing invoices or courtesy documents.', 'plugin interface', 'dacar-digital-facturas-bonitas')
        );
    }

    /** Register admin menus. */
    public static function register_menu() {

        add_menu_page(
            _x('Facturas Bonitas', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            _x('Facturas Bonitas', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'manage_options',
            'facturas-bonitas',
            [__CLASS__, 'render_page'],
            'dashicons-media-document',
            56
        );

        add_submenu_page(
            'facturas-bonitas',
            _x('Welcome', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            _x('Welcome', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'manage_options',
            'facturas-bonitas',
            [__CLASS__, 'render_page']
        );

        add_submenu_page(
            'facturas-bonitas',
            _x('Documents', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            _x('Documents', 'plugin interface', 'dacar-digital-facturas-bonitas'),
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
        if ($hook === 'toplevel_page_facturas-bonitas' && self::active_settings_tab() === 'bienvenida') {
            return; // Informational page: no visual editor, media or service initialization.
        }
        wp_enqueue_media();
        wp_enqueue_script(
            'dacar-fb-admin',
            $js_url,
            ['jquery'],
            $js_ver,
            true
        );
        wp_localize_script(
            'dacar-fb-admin',
            'DacarFBAdminAssets',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'regenerateNonce' => wp_create_nonce('dacar_fb_regenerate_bonitas_assets'),
                'regenerateAction' => 'dacar_fb_regenerate_bonitas_assets',
                'regeneratingLabel' => _x('Regenerating...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'regenerateLabel' => _x('Regenerate images', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'genericError' => _x('The prepared images could not be regenerated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualActionsEnabled' => self::visual_editor_available() && class_exists(FB_Connection_Credentials_Store::class) && FB_Connection_Credentials_Store::has_credentials(),
                'visualSessionCreateNonce' => wp_create_nonce('dacar_fb_visual_session_create'),
                'visualSessionCreateAction' => 'dacar_fb_visual_session_create',
                'visualSessionPreviewNonce' => wp_create_nonce('dacar_fb_visual_session_preview'),
                'visualSessionPreviewAction' => 'dacar_fb_visual_session_preview',
                'visualConfigSaveNonce' => wp_create_nonce('dacar_fb_visual_config_save'),
                'visualConfigSaveAction' => 'dacar_fb_visual_config_save',
                'visualConfigGetNonce' => wp_create_nonce('dacar_fb_visual_config_get'),
                'visualConfigGetAction' => 'dacar_fb_visual_config_get',
                'visualConfigAdoptNonce' => wp_create_nonce('dacar_fb_visual_config_adopt_remote'),
                'visualConfigAdoptAction' => 'dacar_fb_visual_config_adopt_remote',
                'visualDraftSaveNonce' => wp_create_nonce('dacar_fb_visual_draft_save'),
                'visualDraftSaveAction' => 'dacar_fb_visual_draft_save',
                'visualDraftDiscardNonce' => wp_create_nonce('dacar_fb_visual_draft_discard'),
                'visualDraftDiscardAction' => 'dacar_fb_visual_draft_discard',
                'visualTier' => self::visual_editor_available() ? FB_Settings::get_plan_tier() : 'free',
                'visualSessionLoadingLabel' => _x('Activating template...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualPreviewLoadingLabel' => _x('Generating Premium preview...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualSaveLoadingLabel' => _x('Saving design...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualPreviewReadyLabel' => _x('Premium preview generated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualPreviewReadyDocumentLabel' => _x('Preview generated:', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualPreviewRefreshDocumentLabel' => _x('Update the preview to see this sample document.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualPreviewRefreshChangesLabel' => _x('Update the preview to see the saved changes.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualSaveReadyLabel' => _x('Design saved.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'savingDraftLabel' => _x('Saving draft...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'templateDraftErrorLabel' => _x('The template could not be kept as a draft.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'imagePendingLabel' => _x('The image is waiting to be prepared.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'imageEmptyLabel' => _x('No image configured.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'selectLogoLabel' => _x('Select logo', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'useLogoLabel' => _x('Use logo', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'selectWatermarkLabel' => _x('Select watermark', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'useImageLabel' => _x('Use image', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'selectBackgroundLabel' => _x('Select corporate background', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'useBackgroundLabel' => _x('Use background', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'regenerationDoneLabel' => _x('Regeneration complete. Check the status of each image.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncSavedLabel' => _x('Design saved.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncDraftLabel' => _x('Draft pending; the active design has not changed.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncChangedLabel' => _x('The active design no longer matches the draft baseline.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncPendingLabel' => _x('Design saved; the local copy still needs confirmation.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncMissingLabel' => _x('There is no active design yet.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncOfflineLabel' => _x('Active design not verified; your draft is kept.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncErrorLabel' => _x('The active design could not be verified or loaded; your draft is kept.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'syncCheckingLabel' => _x('Checking active design...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'designVerifyErrorLabel' => _x('The active design could not be verified. You can keep a local draft.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'designChangedLabel' => _x('The active design has changed. Reload it or save this draft locally.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'designReferenceMissingLabel' => _x('A confirmed reference is required to save.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'localConfirmationLabel' => _x('Design saved, but the local copy still needs confirmation. Reload to recover without saving again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'localDraftErrorLabel' => _x('The local draft could not be saved.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'discardDraftConfirmLabel' => _x('Discard the pending draft and load the active design?', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'loadingLabel' => _x('Loading...', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'seriesValidationLabel' => _x('Use one or two alphanumeric segments of up to 7 characters.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                /* translators: numbered placeholders are the plan name or series and digit count. */
                'requiredPlanFormat' => _x('Required plan: %1$s', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'requiredPlanLabel' => _x('Required plan', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                /* translators: numbered placeholders are the plan name or series and digit count. */
                'seriesNoteFormat' => _x('Series %1$s with %2$d numeric digits.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                'visualErrorLabel' => _x('The Premium visual action could not be completed.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ]
        );
    }

    /** Settings registration. */
    public static function register_settings() {
        register_setting(
            'dacar_fb_settings_group',
            'dacar_fb_settings',
            [
                'sanitize_callback' => __NAMESPACE__ . '\\fb_sanitize_settings',
            ]
        );

    }

    public static function regenerate_bonitas_assets_handler() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error([
                'message' => _x('You do not have permission to regenerate images.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ], 403);
        }

        check_ajax_referer('dacar_fb_regenerate_bonitas_assets', 'nonce');

        if (!class_exists('\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Asset_Regenerator')) {
            wp_send_json_error([
                'message' => _x('The image regenerator was not found.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ], 500);
        }

        $lock_key = 'dacar_fb_bonitas_assets_regenerating';
        if (get_transient($lock_key)) {
            wp_send_json_error([
                'message' => _x('Regeneration is already in progress.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ], 429);
        }

        set_transient($lock_key, 1, 30);

        try {
            $result = \DacarDigital\FacturasBonitas\FB_Bonitas_Asset_Regenerator::regenerate_existing_settings();
        } catch (\Throwable $e) {
            delete_transient($lock_key);
            wp_send_json_error([
                'message' => _x('The prepared images could not be regenerated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ], 500);
        }

        delete_transient($lock_key);
        wp_send_json_success($result);
    }

    public static function visual_session_create_handler() {
        self::assert_visual_ajax('dacar_fb_visual_session_create');

        if (!self::visual_client_ready(['visual_session_create'])) {
            self::send_visual_ajax_error('fb_visual_client_unavailable', 503);
        }

        $builder = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Config_Payload';
        if (!class_exists($builder) || !method_exists($builder, 'session_create_payload')) {
            self::send_visual_ajax_error('fb_visual_payload_builder_unavailable', 500);
        }

        $settings = self::visual_session_settings_from_post();
        $payload = $builder::session_create_payload($settings);
        $result = FB_Cerebro_Client::visual_session_create($payload);
        if (empty($result['ok'])) {
            self::send_visual_result_error($result, 'fb_visual_session_create_error');
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $session_ref = isset($data['session_ref']) ? sanitize_text_field((string) $data['session_ref']) : '';
        if (strpos($session_ref, 'fbvs_') !== 0 || self::visual_response_has_forbidden_key($data)) {
            self::send_visual_ajax_error('fb_visual_session_response_invalid', 502);
        }

        wp_send_json_success([
            'session_ref' => $session_ref,
            'template_id' => isset($data['template_id']) ? sanitize_key((string) $data['template_id']) : '',
            'template_version' => isset($data['template_version']) ? sanitize_text_field((string) $data['template_version']) : '',
            'effective_tier' => isset($data['effective_tier']) ? sanitize_key((string) $data['effective_tier']) : '',
            'expires_at' => isset($data['expires_at']) ? sanitize_text_field((string) $data['expires_at']) : '',
            'source' => 'visual_session_create',
        ]);
    }

    public static function visual_session_preview_handler() {
        self::assert_visual_ajax('dacar_fb_visual_session_preview');

        if (!self::visual_client_ready(['visual_session_preview_image'])) {
            self::send_visual_ajax_error('fb_visual_client_unavailable', 503);
        }

        $builder = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Config_Payload';
        if (!class_exists($builder) || !method_exists($builder, 'session_preview_payload')) {
            self::send_visual_ajax_error('fb_visual_payload_builder_unavailable', 500);
        }

        $session_ref = isset($_POST['session_ref']) ? sanitize_text_field(wp_unslash($_POST['session_ref'])) : '';
        if (strpos($session_ref, 'fbvs_') !== 0) {
            self::send_visual_ajax_error('fb_visual_session_ref_invalid', 422);
        }

        $preview_document_type = 'simplified';
        if (array_key_exists('preview_document_type', $_POST)) {
            $raw_preview_document_type = wp_unslash($_POST['preview_document_type']);
            if (!is_string($raw_preview_document_type)) {
                self::send_visual_ajax_error('fb_visual_preview_document_type_invalid', 422);
            }
            $preview_document_type = trim($raw_preview_document_type);
            if (!in_array($preview_document_type, ['normal', 'simplified', 'courtesy'], true)) {
                self::send_visual_ajax_error('fb_visual_preview_document_type_invalid', 422);
            }
        }

        $draft = self::visual_draft_from_post();
		self::assert_visual_assets_ready($draft);
		try {
			$payload = $builder::session_preview_payload($session_ref, $draft, $preview_document_type);
		} catch (\Throwable $e) {
			self::send_visual_builder_error($e);
		}
        $result = FB_Cerebro_Client::visual_session_preview_image($payload);
        if (empty($result['ok'])) {
            self::send_visual_result_error($result, 'fb_visual_session_preview_error');
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $visual_preview = isset($result['visual_preview']) && is_array($result['visual_preview']) ? $result['visual_preview'] : [];
        if (!self::is_safe_visual_image_response($data) || self::visual_response_has_forbidden_key($visual_preview)) {
            self::send_visual_ajax_error('fb_visual_preview_response_invalid', 502);
        }

        $normalization = isset($visual_preview['normalization']) && is_array($visual_preview['normalization']) ? $visual_preview['normalization'] : [];
		$asset_refs = self::safe_visual_asset_refs($normalization['asset_refs'] ?? []);
		$asset_hashes = self::safe_visual_asset_hashes($payload['asset_uploads'] ?? []);
        wp_send_json_success([
            'image_data_uri' => (string) $data['image_data_uri'],
            'image_bytes' => isset($data['image_bytes']) ? (int) $data['image_bytes'] : 0,
            'image_sha256' => isset($data['image_sha256']) ? sanitize_text_field((string) $data['image_sha256']) : '',
            'expires_at' => isset($data['expires_at']) ? sanitize_text_field((string) $data['expires_at']) : '',
            'config_hash' => isset($normalization['config_hash']) ? sanitize_text_field((string) $normalization['config_hash']) : '',
            'session_ref' => $session_ref,
			'asset_refs' => $asset_refs,
			'asset_hashes' => $asset_hashes,
            'source' => 'visual_session_preview',
        ]);
    }

    public static function visual_config_save_handler() {
        self::assert_visual_ajax('dacar_fb_visual_config_save');
        if (FB_Bonitas_Visual_Sync_State::read()['sync_status'] === 'remote_saved_local_pending') {
            self::send_visual_ajax_error('fb_visual_remote_save_pending_recovery', 409);
        }

        if (!self::visual_client_ready(['visual_config_save'])) {
            self::send_visual_ajax_error('fb_visual_client_unavailable', 503);
        }

        $builder = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Config_Payload';
        if (!class_exists($builder) || !method_exists($builder, 'config_save_payload')) {
            self::send_visual_ajax_error('fb_visual_payload_builder_unavailable', 500);
        }

		$expected_config_hash = isset($_POST['expected_config_hash'])
			? strtolower(trim(sanitize_text_field(wp_unslash($_POST['expected_config_hash']))))
			: '';
		if ($expected_config_hash !== '' && !preg_match('/^sha256:[a-f0-9]{64}$/', $expected_config_hash)) {
			self::send_visual_ajax_error('fb_visual_expected_config_hash_invalid', 422);
		}
		$draft = self::visual_draft_from_post();
		self::assert_visual_assets_ready($draft);
		try {
			$payload = $builder::config_save_payload($draft, $expected_config_hash);
		} catch (\Throwable $e) {
			self::send_visual_builder_error($e);
		}
        $previous_draft = FB_Bonitas_Visual_Draft::read();
        $draft_base_hash = $previous_draft !== [] ? (string) $previous_draft['base_config_hash'] : $expected_config_hash;
        if (!FB_Bonitas_Visual_Draft::save($draft, $draft_base_hash)) {
            self::send_visual_ajax_error('fb_visual_draft_persist_failed', 500);
        }
        $saved_draft_fingerprint = FB_Bonitas_Visual_Draft::read()['fingerprint'] ?? '';
        $result = FB_Cerebro_Client::visual_config_save($payload);
        if (empty($result['ok'])) {
            self::send_visual_result_error($result, 'fb_visual_config_save_error');
        }

        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        if (self::visual_response_has_forbidden_key($data)) {
            self::send_visual_ajax_error('fb_visual_config_save_response_invalid', 502);
        }

        $visual_config_ref = isset($data['visual_config_ref']) ? sanitize_text_field((string) $data['visual_config_ref']) : '';
        $config_hash = isset($data['config_hash']) ? sanitize_text_field((string) $data['config_hash']) : '';
        if ($visual_config_ref === '' || strpos($config_hash, 'sha256:') !== 0) {
            self::send_visual_ajax_error('fb_visual_config_save_response_invalid', 502);
        }

		$asset_refs = self::safe_visual_asset_refs($data['asset_refs'] ?? []);
		$asset_hashes = self::safe_visual_asset_hashes($payload['asset_uploads'] ?? []);
		$target_draft = $draft;
		$sync_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Sync_State';
		$sync_state = [];
		if (class_exists($sync_class)) {
			$target_draft = self::merge_visual_asset_remote_state($target_draft, $asset_refs, $asset_hashes);
			$sync_state = $sync_class::record_saved($data, $target_draft);
		}
        $updated = FB_Settings::update_visual($target_draft);
        $sync_state = $sync_class::confirm_local_draft($updated);
        if (($sync_state['sync_status'] ?? '') === 'synced') {
            FB_Bonitas_Visual_Draft::clear_if_fingerprint($saved_draft_fingerprint);
        }
        $remaining_draft = FB_Bonitas_Visual_Draft::read();
        if (($sync_state['sync_status'] ?? '') === 'synced' && $remaining_draft !== []) {
            // A has been confirmed remotely, but a later saved B still exists.
            $sync_state = $sync_class::record_status('local_dirty');
        }

        // Return only normalized scalar controls submitted by this editor.
        // Never expose the rest of the settings or asset preparation metadata.
        $visual_fields = [];
        $collect_fields = function (array $incoming, array $normalized, string $path) use (&$collect_fields, &$visual_fields): void {
            foreach ($incoming as $key => $value) {
                if (!array_key_exists($key, $normalized) || self::visual_response_has_forbidden_key([$key => null])) {
                    continue;
                }
                $name = $path . '[' . $key . ']';
                if (is_array($value) && is_array($normalized[$key])) {
                    $collect_fields($value, $normalized[$key], $name);
                } elseif (is_scalar($normalized[$key])) {
                    $visual_fields[$name] = $name === 'dacar_fb_settings[watermark][opacity]'
                        ? (int) round((float) $normalized[$key] * 100)
                        : $normalized[$key];
                }
            }
        };
        $incoming = isset($_POST['dacar_fb_settings']) && is_array($_POST['dacar_fb_settings'])
            ? wp_unslash($_POST['dacar_fb_settings']) : [];
        $collect_fields(array_intersect_key($incoming, array_flip(FB_Settings::visual_keys())), $updated, 'dacar_fb_settings');

        wp_send_json_success([
            'visual_config_ref' => $visual_config_ref,
            'config_hash' => $config_hash,
            'status' => isset($data['status']) ? sanitize_key((string) $data['status']) : '',
            'updated_at' => isset($data['updated_at']) ? sanitize_text_field((string) $data['updated_at']) : '',
            'warnings' => isset($data['warnings']) && is_array($data['warnings']) ? array_values(array_map('sanitize_text_field', $data['warnings'])) : [],
			'asset_refs' => $asset_refs,
			'asset_hashes' => $asset_hashes,
			'draft_fingerprint' => isset($sync_state['last_synced_draft_fingerprint']) ? $sync_state['last_synced_draft_fingerprint'] : '',
			'sync_status' => isset($sync_state['sync_status']) ? $sync_state['sync_status'] : 'remote_saved_local_pending',
            'has_draft' => $remaining_draft !== [],
            'draft_base_hash' => (string) ($remaining_draft['base_config_hash'] ?? ''),
            'visual_fields' => $visual_fields,
            'source' => 'visual_config_save',
        ]);
    }

    public static function visual_config_get_handler() {
        self::assert_visual_ajax('dacar_fb_visual_config_get');
        $context = self::visual_active_context(FB_Settings::get());
        wp_send_json_success([
            'sync_status' => $context['status'],
            'config_hash' => $context['config_hash'],
            'visual_config_ref' => $context['visual_config_ref'],
            'has_draft' => $context['draft'] !== [],
            'source' => 'visual_config_get',
        ]);
    }

    public static function visual_draft_save_handler() {
        self::assert_visual_ajax('dacar_fb_visual_draft_save');
        $base_hash = isset($_POST['expected_config_hash'])
            ? strtolower(trim(sanitize_text_field(wp_unslash($_POST['expected_config_hash'])))) : '';
        $existing = FB_Bonitas_Visual_Draft::read();
        if ($existing !== []) {
            $base_hash = (string) $existing['base_config_hash'];
        }
        if ($base_hash !== '' && !preg_match('/^sha256:[a-f0-9]{64}$/', $base_hash)) {
            self::send_visual_ajax_error('fb_visual_expected_config_hash_invalid', 422);
        }
        $draft = self::visual_draft_from_post();
        if (!FB_Bonitas_Visual_Draft::save($draft, $base_hash)) {
            self::send_visual_ajax_error('fb_visual_draft_persist_failed', 500);
        }
        wp_send_json_success(['sync_status' => 'local_dirty', 'source' => 'visual_draft_save']);
    }

    public static function visual_draft_discard_handler() {
        self::assert_visual_ajax('dacar_fb_visual_draft_discard');
        if (FB_Bonitas_Visual_Sync_State::read()['sync_status'] === 'remote_saved_local_pending') {
            self::send_visual_ajax_error('fb_visual_remote_save_pending_recovery', 409);
        }
        $draft = FB_Bonitas_Visual_Draft::read();
        if (($draft['origin'] ?? '') === 'legacy_ambiguous') {
            if (!self::visual_client_ready(['visual_config_get'])) {
                self::send_visual_ajax_error('fb_visual_client_unavailable', 503);
            }
            $result = FB_Cerebro_Client::visual_config_get(true);
            if (empty($result['ok'])) {
                self::send_visual_result_error($result, 'fb_visual_config_get_error');
            }
            $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
            $adopted = FB_Bonitas_Visual_Sync_State::adopt_remote(FB_Settings::get(), $data);
            if (empty($adopted['ok'])) {
                self::send_visual_ajax_error('fb_visual_remote_config_not_representable', 409);
            }
            $updated = FB_Settings::update_visual($adopted['settings']);
            if (FB_Bonitas_Visual_Sync_State::fingerprint($updated) !== $adopted['fingerprint']) {
                self::send_visual_ajax_error('fb_visual_settings_update_failed', 500);
            }
            FB_Bonitas_Visual_Sync_State::record_remote($data, $updated);
        }
        if ($draft !== [] && !FB_Bonitas_Visual_Draft::clear_if_fingerprint((string) $draft['fingerprint'])) {
            self::send_visual_ajax_error('fb_visual_draft_discard_failed', 500);
        }
        wp_send_json_success(['source' => 'visual_draft_discard']);
    }

    public static function visual_nojs_reject_handler() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html_x('You do not have permission to edit this design.', 'plugin interface', 'dacar-digital-facturas-bonitas'), '', ['response' => 403]);
        }
        wp_die(esc_html_x('Use the JavaScript editor to save a Premium design. Neither the active design nor the draft has been changed.', 'plugin interface', 'dacar-digital-facturas-bonitas'), '', ['response' => 409]);
    }

    /**
     * Read remote active before rendering the Premium editor. A local option is
     * replaced only when it is already equal to remote or has a proven sync
     * fingerprint. Unclassified legacy changes become a protected draft.
     */
    private static function visual_active_context(array $cache): array {
        $draft = FB_Bonitas_Visual_Draft::read();
        $prior_state = FB_Bonitas_Visual_Sync_State::read();
        $preserve_pending = ($prior_state['sync_status'] ?? '') === 'remote_saved_local_pending';
        $context = [
            'settings' => FB_Bonitas_Visual_Draft::overlay($cache, $draft),
            'status' => 'unknown_offline',
            'config_hash' => '',
            'visual_config_ref' => '',
            'draft' => $draft,
        ];
        if (!self::visual_client_ready(['visual_config_get'])) {
            if (!$preserve_pending) {
                self::record_visual_sync_status('unknown_offline');
            }
            return $context;
        }
        $result = FB_Cerebro_Client::visual_config_get(true);
        if (empty($result['ok'])) {
            $code = isset($result['error_code']) ? sanitize_key((string) $result['error_code']) : '';
            $context['status'] = $code === 'fb_visual_config_not_found'
                ? 'remote_missing'
                : (self::visual_network_failure($result) ? 'unknown_offline' : 'error_visible');
            if ($preserve_pending && $context['status'] === 'remote_missing') {
                $context['status'] = 'remote_saved_local_pending';
            }
            if (!$preserve_pending) {
                self::record_visual_sync_status($context['status']);
            }
            return $context;
        }
        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        if (!FB_Bonitas_Visual_Sync_State::valid_remote_data($data, true)) {
            if (!$preserve_pending) {
                self::record_visual_sync_status('error_visible');
            }
            $context['status'] = 'error_visible';
            return $context;
        }
        $adopted = FB_Bonitas_Visual_Sync_State::adopt_remote($cache, $data);
        if (empty($adopted['ok'])) {
            if (!$preserve_pending) {
                self::record_visual_sync_status('error_visible');
            }
            $context['status'] = 'error_visible';
            return $context;
        }
        $context['config_hash'] = (string) $data['config_hash'];
        $context['visual_config_ref'] = (string) $data['visual_config_ref'];
        $previous = FB_Bonitas_Visual_Sync_State::read();
        $cache_fingerprint = FB_Bonitas_Visual_Sync_State::fingerprint($cache);
        $remote_fingerprint = (string) $adopted['fingerprint'];
        $cache_matches = $cache_fingerprint !== '' && hash_equals($cache_fingerprint, $remote_fingerprint);
        $cache_confirmed = $cache_matches || (
            ($previous['last_synced_draft_fingerprint'] ?? '') !== ''
            && hash_equals((string) $previous['last_synced_draft_fingerprint'], $cache_fingerprint)
        );
        $pending_recovery = ($previous['sync_status'] ?? '') === 'remote_saved_local_pending'
            && hash_equals((string) ($previous['last_synced_config_hash'] ?? ''), (string) $data['config_hash']);

        // Recover a known active cache without losing an editor selection. A
        // matching base alone is insufficient: the owner, active reference and
        // confirmed projection must still match, and the draft must preserve
        // every cached visual value apart from the selected template.
        $editor_recovery = false;
        if (!$cache_confirmed && !$pending_recovery && !$preserve_pending
            && ($draft['origin'] ?? '') === 'editor'
            && FB_Owner_Context::matches($previous['owner_fingerprint'] ?? '')
            && hash_equals((string) ($previous['last_synced_config_hash'] ?? ''), (string) $data['config_hash'])
            && hash_equals((string) ($previous['last_synced_visual_config_ref'] ?? ''), (string) $data['visual_config_ref'])
            && hash_equals((string) ($previous['last_synced_draft_fingerprint'] ?? ''), $remote_fingerprint)
            && hash_equals((string) ($draft['base_config_hash'] ?? ''), (string) $data['config_hash'])
        ) {
            $cache_visual = array_intersect_key($cache, array_flip(FB_Settings::visual_keys()));
            $draft_visual = is_array($draft['visual'] ?? null) ? $draft['visual'] : [];
            $editor_recovery = array_diff_key($cache_visual, $draft_visual) === []
                && ($draft['fingerprint'] ?? '') !== ''
                && hash_equals((string) $draft['fingerprint'], FB_Bonitas_Visual_Sync_State::fingerprint(
                    FB_Bonitas_Visual_Draft::overlay($cache, $draft)
                ));
            foreach ($cache_visual as $key => $value) {
                if ($key !== 'active_template' && (!array_key_exists($key, $draft_visual) || $draft_visual[$key] !== $value)) {
                    $editor_recovery = false;
                    break;
                }
            }
        }

        if (!$cache_confirmed && !$pending_recovery && !$editor_recovery) {
            if ($draft === [] && FB_Bonitas_Visual_Draft::save($cache, (string) ($previous['last_synced_config_hash'] ?? ''), 'legacy_ambiguous')) {
                $draft = FB_Bonitas_Visual_Draft::read();
            }
            $context['draft'] = $draft;
            $context['settings'] = FB_Bonitas_Visual_Draft::overlay($adopted['settings'], $draft);
            $context['status'] = 'error_visible';
            if (!$preserve_pending) {
                self::record_visual_sync_status('error_visible');
            }
            return $context;
        }
        $active = $cache_matches ? $cache : FB_Settings::update_visual($adopted['settings']);
        if (FB_Bonitas_Visual_Sync_State::fingerprint($active) !== $remote_fingerprint) {
            $context['status'] = $pending_recovery ? 'remote_saved_local_pending' : 'error_visible';
            if (!$pending_recovery) {
                self::record_visual_sync_status('error_visible');
            }
            return $context;
        }
        if ($pending_recovery) {
            $state = FB_Bonitas_Visual_Sync_State::confirm_local_draft($active);
            if (($state['sync_status'] ?? '') !== 'synced') {
                $context['status'] = 'remote_saved_local_pending';
                $context['draft'] = $draft;
                $context['settings'] = FB_Bonitas_Visual_Draft::overlay($active, $draft);
                return $context;
            }
            if (($state['sync_status'] ?? '') === 'synced' && $draft !== []) {
                $with_refs = FB_Bonitas_Visual_Sync_State::merge_asset_refs(
                    FB_Bonitas_Visual_Draft::overlay($active, $draft),
                    is_array($data['visual_config']['asset_refs'] ?? null) ? $data['visual_config']['asset_refs'] : []
                );
                if (FB_Bonitas_Visual_Sync_State::fingerprint($with_refs) === (string) ($previous['last_synced_draft_fingerprint'] ?? '')) {
                    FB_Bonitas_Visual_Draft::clear_if_fingerprint((string) $draft['fingerprint']);
                    $draft = FB_Bonitas_Visual_Draft::read();
                }
            }
        }
        $state = FB_Bonitas_Visual_Sync_State::record_remote($data, $active);
        $context['status'] = $draft !== [] ? 'local_dirty' : ($state['sync_status'] ?? 'error_visible');
        if ($draft !== []) {
            FB_Bonitas_Visual_Sync_State::record_status('local_dirty');
        }
        $context['draft'] = $draft;
        $context['settings'] = FB_Bonitas_Visual_Draft::overlay($active, $draft);
        return $context;
    }

    public static function visual_config_adopt_remote_handler() {
        self::assert_visual_ajax('dacar_fb_visual_config_adopt_remote');
        if (!self::visual_client_ready(['visual_config_get']) || !class_exists(FB_Settings::class)) {
            self::send_visual_ajax_error('fb_visual_client_unavailable', 503);
        }
        $result = FB_Cerebro_Client::visual_config_get(true);
        if (empty($result['ok'])) {
            self::send_visual_result_error($result, 'fb_visual_config_get_error');
        }
        $data = isset($result['data']) && is_array($result['data']) ? $result['data'] : [];
        $sync_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Sync_State';
        if (!class_exists($sync_class)) {
            self::send_visual_ajax_error('fb_visual_sync_unavailable', 500);
        }
        $adopted = $sync_class::adopt_remote(FB_Settings::get(), $data);
        if (empty($adopted['ok']) || !isset($adopted['settings']) || !is_array($adopted['settings'])) {
            self::record_visual_sync_status('error_visible');
            self::send_visual_ajax_error(isset($adopted['code']) ? sanitize_key((string) $adopted['code']) : 'fb_visual_remote_config_invalid', 409);
        }
        if (!method_exists(FB_Settings::class, 'update_visual')) {
            self::send_visual_ajax_error('fb_visual_settings_update_unavailable', 500);
        }
        $saved = FB_Settings::update_visual($adopted['settings']);
        $sync_class::record_saved($data, $saved);
        $state = $sync_class::confirm_local_draft($saved);
        wp_send_json_success([
            'sync_status' => $state['sync_status'],
            'config_hash' => $data['config_hash'],
            'visual_config_ref' => $data['visual_config_ref'],
            'draft_fingerprint' => $state['last_synced_draft_fingerprint'],
            'source' => 'visual_config_adopt_remote',
        ]);
    }

	private static function visual_sync_call(string $method, array $arguments, array $fallback): array {
		$class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Visual_Sync_State';
		return class_exists($class) && method_exists($class, $method)
			? (array) call_user_func_array([$class, $method], $arguments)
			: $fallback;
	}

	private static function record_visual_sync_status(string $status): void {
		self::visual_sync_call('record_status', [$status], []);
	}

	private static function visual_network_failure(array $result): bool {
		$status = isset($result['status_code']) ? (int) $result['status_code'] : 0;
		$code = isset($result['error_code']) ? (string) $result['error_code'] : '';
		return $status === 0 || strpos($code, 'transport') !== false || strpos($code, 'connection_') === 0;
	}

	private static function send_visual_builder_error(\Throwable $error): void {
		$code = sanitize_key($error->getMessage());
		if (strpos($code, 'fb_visual_asset_') !== 0
			&& $code !== 'fb_visual_layers_conflict'
			&& $code !== 'fb_visual_preview_document_type_invalid'
		) {
			$code = 'fb_visual_payload_builder_invalid';
		}
		self::send_visual_ajax_error($code, self::visual_asset_http_status($code));
	}

	private static function assert_visual_assets_ready(array $settings): void {
		if (!class_exists(FB_Bonitas_Assets::class)) {
			return;
		}

		$branding = isset($settings['branding']) && is_array($settings['branding']) ? $settings['branding'] : [];
		$watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : [];
		$assets = [];

		if (($branding['logo_mode'] ?? 'text') === 'image') {
			$assets['logo'] = isset($branding['logo']) && is_array($branding['logo']) ? $branding['logo'] : [];
		}
		if (!empty($watermark['enabled']) && ($watermark['type'] ?? 'none') === 'image') {
			$assets['watermark'] = isset($watermark['image']) && is_array($watermark['image']) ? $watermark['image'] : [];
		}
		if (!empty($settings['corporate_bg_enabled'])) {
			$assets['corporate_background'] = isset($settings['corporate_bg_image']) && is_array($settings['corporate_bg_image'])
				? $settings['corporate_bg_image']
				: [];
		}

		foreach ($assets as $asset) {
			if (FB_Bonitas_Assets::is_ready($asset)) {
				continue;
			}

			$status = FB_Bonitas_Assets::admin_status($asset);
			$detail = isset($status['detail_code']) ? sanitize_key((string) $status['detail_code']) : '';
			$code = self::visual_asset_error_code($detail);
			self::send_visual_ajax_error($code, self::visual_asset_http_status($code));
		}
	}

	private static function visual_asset_error_code(string $detail): string {
		return class_exists(FB_Bonitas_Assets::class)
			? FB_Bonitas_Assets::error_code($detail)
			: 'fb_visual_asset_not_ready';
	}

	private static function visual_asset_http_status(string $code): int {
		return $code === 'fb_visual_asset_too_large'
			|| $code === 'fb_visual_asset_pixels_exceeded'
			|| $code === 'fb_visual_asset_prepared_too_large'
			|| (bool) preg_match('/^fb_visual_asset_(logo|watermark|corporate_background)_hard_limit$/', $code)
			? 413
			: 422;
	}

	private static function safe_visual_asset_refs($refs): array {
		if (!is_array($refs)) {
			return [];
		}
		$safe = [];
		foreach (['logo', 'watermark', 'corporate_background'] as $kind) {
			$ref = isset($refs[$kind]) && is_scalar($refs[$kind]) ? sanitize_text_field((string) $refs[$kind]) : '';
			if (strpos($ref, 'fbasset_') === 0) {
				$safe[$kind] = $ref;
			}
		}
		return $safe;
	}

	private static function safe_visual_asset_hashes($uploads): array {
		if (!is_array($uploads)) {
			return [];
		}
		$safe = [];
		foreach (['logo', 'watermark', 'corporate_background'] as $kind) {
			$hash = isset($uploads[$kind]['sha256']) && is_scalar($uploads[$kind]['sha256'])
				? strtolower(trim((string) $uploads[$kind]['sha256']))
				: '';
			if (preg_match('/^sha256:[a-f0-9]{64}$/', $hash)) {
				$safe[$kind] = $hash;
			}
		}
		return $safe;
	}

	private static function merge_visual_asset_remote_state(array $settings, array $refs, array $hashes): array {
		$paths = [
			'logo' => ['branding', 'logo'],
			'watermark' => ['watermark', 'image'],
			'corporate_background' => ['corporate_bg_image'],
		];

		foreach ($paths as $kind => $path) {
			$ref = isset($refs[$kind]) && is_scalar($refs[$kind])
				? sanitize_text_field((string) $refs[$kind])
				: '';
			if (strpos($ref, 'fbasset_') !== 0) {
				continue;
			}

			if (count($path) === 1) {
				$asset = isset($settings[$path[0]]) && is_array($settings[$path[0]]) ? $settings[$path[0]] : [];
			} else {
				$parent = isset($settings[$path[0]]) && is_array($settings[$path[0]]) ? $settings[$path[0]] : [];
				$asset = isset($parent[$path[1]]) && is_array($parent[$path[1]]) ? $parent[$path[1]] : [];
			}

			$previous_ref = isset($asset['remote_ref']) && is_scalar($asset['remote_ref'])
				? sanitize_text_field((string) $asset['remote_ref'])
				: '';
			$hash = isset($hashes[$kind]) && is_scalar($hashes[$kind])
				? strtolower(trim((string) $hashes[$kind]))
				: '';
			$asset['remote_ref'] = $ref;
			if (preg_match('/^sha256:[a-f0-9]{64}$/', $hash)) {
				$asset['remote_sha256'] = $hash;
			} elseif ($previous_ref !== $ref) {
				$asset['remote_sha256'] = '';
			}

			if (count($path) === 1) {
				$settings[$path[0]] = $asset;
			} else {
				$settings[$path[0]] = isset($settings[$path[0]]) && is_array($settings[$path[0]]) ? $settings[$path[0]] : [];
				$settings[$path[0]][$path[1]] = $asset;
			}
		}

		return $settings;
	}

    private static function assert_visual_ajax(string $nonce_action): void {
        if (!current_user_can('manage_options')) {
            self::send_visual_ajax_error('fb_visual_permission_denied', 403);
        }

        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, $nonce_action)) {
            self::send_visual_ajax_error('fb_visual_nonce_invalid', 400);
        }
        if (in_array($nonce_action, ['dacar_fb_visual_session_create', 'dacar_fb_visual_session_preview',
            'dacar_fb_visual_config_save', 'dacar_fb_visual_draft_save'], true) && !self::visual_editor_available()) {
            self::send_visual_ajax_error('fb_visual_permission_denied', 403);
        }
    }

    private static function visual_editor_available(): bool {
        $entitlement = class_exists(FB_Entitlement_Provider::class) ? FB_Entitlement_Provider::effective_entitlement() : [];
        // A verified visual grant opens the editor; Billing and final render
        // balance are independent and are never inferred from this capability.
        return ($entitlement['capabilities']['bonitas.corporate_background'] ?? false) === true;
    }

    private static function visual_client_ready(array $methods): bool {
        if (!class_exists(FB_Cerebro_Client::class)) {
            return false;
        }
        foreach ($methods as $method) {
            if (!method_exists(FB_Cerebro_Client::class, $method)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Resolve only the context required to create a visual session.
     *
     * Session creation consumes the active template, not prepared assets. Using
     * the complete visual sanitizer here needlessly opens and republishes every
     * selected image before the first preview.
     */
    private static function visual_session_settings_from_post(): array {
        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        if ($settings === []) {
            return [];
        }

        if (class_exists(FB_Bonitas_Visual_Draft::class)) {
            $settings = FB_Bonitas_Visual_Draft::overlay($settings, FB_Bonitas_Visual_Draft::read());
        }

        $incoming = (isset($_POST['dacar_fb_settings']) && is_array($_POST['dacar_fb_settings']))
            ? wp_unslash($_POST['dacar_fb_settings'])
            : [];
        if (array_key_exists('active_template', $incoming) && is_scalar($incoming['active_template'])) {
            $settings['active_template'] = sanitize_key((string) $incoming['active_template']);
        }

        if (class_exists(FB_Capability_Contract::class)) {
            $tier = class_exists(FB_Plan::class) ? (string) FB_Plan::resolve_tier() : 'free';
            $settings['active_template'] = FB_Capability_Contract::normalize_template_slug(
                $settings['active_template'] ?? '',
                $tier
            );
        } else {
            $settings['active_template'] = 'minimal-free-v3';
        }

        return $settings;
    }

    private static function visual_draft_from_post(): array {
        $current_settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        if (class_exists(FB_Bonitas_Visual_Draft::class)) {
            $current_settings = FB_Bonitas_Visual_Draft::overlay($current_settings, FB_Bonitas_Visual_Draft::read());
        }
        $incoming = (isset($_POST['dacar_fb_settings']) && is_array($_POST['dacar_fb_settings']))
            ? wp_unslash($_POST['dacar_fb_settings'])
            : [];
        // The existing form displays the translated default footer in a custom
        // textarea. Leaving that value untouched must retain default semantics.
        if (isset($incoming['footer']['text']) && is_scalar($incoming['footer']['text'])) {
            $posted_footer = FB_Settings::sanitize_footer_text($incoming['footer']['text'], 240);
            $default_footer = FB_Settings::sanitize_footer_text(
                __('Factura creada con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas'),
                240
            );
            if ($posted_footer === '' || (
                ($current_settings['footer']['mode'] ?? 'default') === 'default'
                && $posted_footer === $default_footer
                && empty($incoming['footer']['url'])
            )) {
                $incoming['footer'] = ['mode' => 'default', 'text' => '', 'url' => ''];
            }
        }
		$candidate = array_replace_recursive($current_settings, $incoming);

        return class_exists(FB_Settings::class)
			? FB_Settings::sanitize($candidate)
            : [];
    }

    private static function send_visual_result_error(array $result, string $fallback_code): void {
        $code = isset($result['error_code']) ? sanitize_key((string) $result['error_code']) : $fallback_code;
        $status = self::visual_http_status($code, isset($result['status_code']) ? (int) $result['status_code'] : 0);
        self::send_visual_ajax_error($code !== '' ? $code : $fallback_code, $status);
    }

    private static function send_visual_ajax_error(string $code, int $status): void {
		$code = sanitize_key($code);
        wp_send_json_error([
			'code' => $code,
			'message' => self::visual_error_message($code),
        ], $status);
    }

	private static function visual_error_message(string $code): string {
		if (class_exists(FB_Bonitas_Assets::class)) {
			$asset_message = FB_Bonitas_Assets::user_message($code);
			if ($asset_message !== '') {
				return $asset_message;
			}
		}
		$messages = [
			'fb_preview_image_rate_limited' => _x('Preview is temporarily busy. Wait a minute and try again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_preview_image_not_ready' => _x('The preview is still being prepared. Try again shortly.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_layers_conflict' => _x('The watermark and corporate background cannot be enabled together.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_preview_document_type_invalid' => _x('Select a valid sample document and try again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_config_conflict' => _x('The active design has changed. Reload it before saving again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_expected_config_hash_invalid' => _x('Reload the active design before saving again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_remote_save_pending_recovery' => _x('The design was saved, but its local copy has not been recovered. Reload the page.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_visual_client_unavailable' => _x('The visual connection is temporarily unavailable. Try again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
			'fb_connection_credentials_missing' => _x('The connection to Facturas Bonitas is not configured.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
		];

		return $messages[$code] ?? _x('The Premium visual action could not be completed.', 'plugin interface', 'dacar-digital-facturas-bonitas');
	}

    private static function visual_http_status(string $code, int $remote_status): int {
        if ($code === 'fb_connection_credentials_missing') {
            return 503;
        }
        if (in_array($code, [
            'fb_visual_payload_invalid',
            'fb_visual_forbidden_field',
            'fb_visual_session_ref_invalid',
            'fb_action_version_invalid',
        ], true)) {
            return 422;
        }
        if ($remote_status >= 400 && $remote_status < 500) {
            return $remote_status;
        }

        return 502;
    }

    private static function is_safe_visual_image_response(array $data): bool {
        if (self::visual_response_has_forbidden_key($data)) {
            return false;
        }

        $image_data_uri = isset($data['image_data_uri']) ? (string) $data['image_data_uri'] : '';
        $prefix = 'data:image/png;base64,';
        if (strpos($image_data_uri, $prefix) !== 0) {
            return false;
        }

        $encoded = substr($image_data_uri, strlen($prefix));
        if ($encoded === '' || preg_match('/[^A-Za-z0-9+\/=]/', $encoded) === 1) {
            return false;
        }

        $decoded = base64_decode($encoded, true);
        if (!is_string($decoded) || strncmp($decoded, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return false;
        }

        $image_bytes = isset($data['image_bytes']) ? (int) $data['image_bytes'] : 0;
        if ($image_bytes < 1 || $image_bytes !== strlen($decoded) || $image_bytes > 4194304) {
            return false;
        }

        $image_info = @getimagesizefromstring($decoded);
        if (!is_array($image_info)
            || ($image_info['mime'] ?? '') !== 'image/png'
            || (int) ($image_info[0] ?? 0) < 1
            || (int) ($image_info[1] ?? 0) < 1
            || (int) ($image_info[0] ?? 0) > 4096
            || (int) ($image_info[1] ?? 0) > 4096
        ) {
            return false;
        }

        $hash = isset($data['image_sha256']) ? strtolower((string) $data['image_sha256']) : '';
        if ($hash !== ''
            && (preg_match('/^[a-f0-9]{64}$/', $hash) !== 1 || !hash_equals($hash, hash('sha256', $decoded)))
        ) {
            return false;
        }

        return true;
    }

    private static function visual_response_has_forbidden_key(array $data): bool {
        $forbidden = [
            'html',
            'css',
            'php',
            'template_path',
            'prepared_path',
            'original_url',
            'image_path',
            'pdf_path',
            'secret',
            'token',
            'credentials',
            'signed_payload',
            'headers',
        ];

        foreach ($data as $key => $value) {
            $normalized_key = is_string($key) ? strtolower($key) : '';
            if (in_array($normalized_key, $forbidden, true)) {
                return true;
            }
            if (is_array($value) && self::visual_response_has_forbidden_key($value)) {
                return true;
            }
        }

        return false;
    }

    public static function license_activate_handler() {
        self::assert_license_admin_post('dacar_fb_license_activate');

        $token = isset($_POST['dacar_fb_activation_token'])
            ? sanitize_text_field(wp_unslash($_POST['dacar_fb_activation_token']))
            : '';

        if ($token === '' || !class_exists(FB_Cerebro_Client::class)) {
            if (class_exists(FB_Entitlement_Store::class)) {
                FB_Entitlement_Store::save_error('license_activation_failed', 'license activation failed');
            }
            self::redirect_license_tab('license_activation_failed');
        }

        $result = FB_Cerebro_Client::activate($token);
        $code = !empty($result['error_code']) ? sanitize_key((string) $result['error_code']) : '';

        if (!empty($result['ok'])) {
            self::redirect_license_tab('license_connected');
        }

        if (class_exists(FB_Entitlement_Store::class)) {
            FB_Entitlement_Store::save_error($code !== '' ? $code : 'license_activation_failed', 'license activation failed');
        }

        if ($code === 'cerebro_base_url_missing') {
            self::redirect_license_tab('cerebro_base_url_missing');
        }

        self::redirect_license_tab('license_activation_failed');
    }

    public static function license_sync_entitlement_handler() {
        self::assert_license_admin_post('dacar_fb_license_sync_entitlement');

        if (!class_exists(FB_Connection_Credentials_Store::class) || !FB_Connection_Credentials_Store::has_credentials()) {
            if (class_exists(FB_Entitlement_Store::class)) {
                FB_Entitlement_Store::save_error('license_credentials_missing', 'license credentials missing');
            }
            self::redirect_license_tab('license_credentials_missing');
        }

        if (!class_exists(FB_Cerebro_Client::class)) {
            if (class_exists(FB_Entitlement_Store::class)) {
                FB_Entitlement_Store::save_error('entitlement_sync_failed', 'entitlement sync failed');
            }
            self::redirect_license_tab('entitlement_sync_failed');
        }

        $result = FB_Cerebro_Client::fetch_entitlement(true);
        $code = !empty($result['error_code']) ? sanitize_key((string) $result['error_code']) : '';

        if (!empty($result['ok'])) {
            self::redirect_license_tab('entitlement_synced');
        }

        if (class_exists(FB_Entitlement_Store::class)) {
            FB_Entitlement_Store::save_error($code !== '' ? $code : 'entitlement_sync_failed', 'entitlement sync failed');
        }

        if ($code === 'cerebro_base_url_missing') {
            self::redirect_license_tab('cerebro_base_url_missing');
        }

        self::redirect_license_tab('entitlement_sync_failed');
    }

    public static function license_deactivate_handler() {
        self::assert_license_admin_post('dacar_fb_license_deactivate');
        if (!class_exists(FB_Cerebro_Client::class)) {
            self::redirect_license_tab('license_deactivation_failed');
        }
        $result = FB_Cerebro_Client::deactivate();
        if (!empty($result['ok'])) {
            self::redirect_license_tab('license_deactivated');
        }
        self::redirect_license_tab('license_deactivation_failed');
    }

    private static function assert_license_admin_post($nonce_action) {
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : '';
        if ($method !== 'POST') {
            wp_die(
                esc_html_x('Invalid request.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                esc_html_x('Invalid request', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                ['response' => 405]
            );
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html_x('You do not have permission to manage the license.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                esc_html_x('Insufficient permissions', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                ['response' => 403]
            );
        }

        check_admin_referer($nonce_action);
    }

    private static function redirect_license_tab($status) {
        $allowed = [
            'license_connected',
            'license_activation_failed',
            'entitlement_synced',
            'entitlement_sync_failed',
            'cerebro_base_url_missing',
            'license_credentials_missing',
            'license_deactivated',
            'license_deactivation_failed',
            'invalid_request',
        ];
        $status = sanitize_key((string) $status);
        if (!in_array($status, $allowed, true)) {
            $status = 'invalid_request';
        }

        wp_safe_redirect(add_query_arg([
            'page' => 'facturas-bonitas',
            'tab' => 'licencia',
            'dacar_fb_license_status' => $status,
        ], admin_url('admin.php')));
        exit;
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

        $issued_reference = self::requested_issued_pdf_reference();
        if ($issued_reference !== '') {
            $path = self::get_issued_cabina_path($order_id, 'fiscal', $issued_reference);
            $real_path = $path;
        } elseif (\DacarDigital\FacturasBonitas\FB_Local_Emission_Store::has($order_id)) {
            $path = \DacarDigital\FacturasBonitas\FB_PDF_Output_Locator::get_current_invoice_path($order_id);
            $real_path = $path;
        } elseif (($cloud = FB_Storage::selected_cloud_invoice_output($order)) !== null) {
            $path = $cloud['path'] ?? '';
            $real_path = $path;
        } else {
            $path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '');
            self::gate_log('[FB_GATE_0_5] step=download_start order=' . $order_id . ' file=' . __FILE__ . ' line=' . __LINE__ . ' requested_path=' . $path);
            if (empty($path)) {
                $path = \DacarDigital\FacturasBonitas\FB_Storage::ensure_registered($order_id);
                self::gate_log('[FB_GATE_0_5] step=download_ensure_registered order=' . $order_id . ' file=' . __FILE__ . ' line=' . __LINE__ . ' meta_written=' . $path);
                if (empty($path)) {
                    self::download_invoice_fail(404, 'not_found', $order_id, $started_at, 'invoice_meta_missing');
                }
            }
    
            $real_path = \DacarDigital\FacturasBonitas\FB_Storage::resolve_bunker_invoice_path($path);
        }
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

        if (!class_exists('\\DacarDigital\\FacturasBonitas\\FB_Courtesy_Output_Locator')) {
            self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_locator_missing');
        }

        $issued_reference = self::requested_issued_pdf_reference();
        if ($issued_reference !== '') {
            $real_path = self::get_issued_cabina_path($order_id, 'courtesy', $issued_reference);
        } else {
            if (!self::courtesy_document_key_matches($order_id, $document_key)) {
                self::download_courtesy_document_fail(404, 'not_found', $order_id, $started_at, 'courtesy_reference_mismatch');
            }
            $real_path = \DacarDigital\FacturasBonitas\FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order);
        }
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

    protected static function can_current_user_download_order_invoice($order_id, $order) {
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

    protected static function stream_pdf_download($real_path, $filename, $disposition = 'inline') {
        $disposition = $disposition === 'attachment' ? 'attachment' : 'inline';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        nocache_headers();
        header('Content-Length: ' . filesize($real_path));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream an authorized original without loading the PDF into memory.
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
    /** Admin PDF regeneration. */
    public static function pdf_recovery_control($order): void
    {
        $id = (int) $order->get_id();
        $state = FB_Orchestrator::pdf_recovery_status($id);
        $labels = [
            'pending' => __('Pending reconciliation', 'dacar-digital-facturas-bonitas'),
            'available' => __('Recovery available', 'dacar-digital-facturas-bonitas'),
            'running' => __('Recovering PDF', 'dacar-digital-facturas-bonitas'),
            'generated' => __('PDF available', 'dacar-digital-facturas-bonitas'),
        ];
        if (!isset($labels[$state])) { return; }
        echo '<p>' . esc_html($labels[$state]) . '</p>';
        if ($state !== 'available') { return; }
        // Keep this POST separate from the WooCommerce edit-order form.
        echo '<button class="button" type="submit" form="dacar-fb-recover-pdf">'
            . esc_html__('Recover PDF using one free render', 'dacar-digital-facturas-bonitas') . '</button>';
        add_action('admin_footer', static function () use ($id) {
            echo '<form method="post" id="dacar-fb-recover-pdf" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="dacar_fb_recover_pdf">';
            echo '<input type="hidden" name="order_id" value="' . esc_attr((string) $id) . '">';
            wp_nonce_field('dacar_fb_recover_pdf_' . $id);
            echo '</form>';
        });
    }

    public static function recover_pdf_handler(): void
    {
        $id = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
        if (!$id || !current_user_can('manage_options')) { wp_die(esc_html__('Access denied.', 'dacar-digital-facturas-bonitas')); }
        check_admin_referer('dacar_fb_recover_pdf_' . $id);
        FB_Orchestrator::recover_first_pdf($id);
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    public static function regenerate_invoice_handler() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html_x('You do not have permission to regenerate invoices.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }

        $nonce = '';
        if (isset($_POST['dacar_fb_regen_nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['dacar_fb_regen_nonce']));
        } elseif (isset($_GET['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));
        }
        if (!wp_verify_nonce($nonce, 'dacar_fb_regenerate_invoice')) {
            wp_die(esc_html_x('Invalid security token for regenerating invoices.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 400);
        }

        $order_id = 0;
        if (isset($_POST['dacar_fb_lookup_invoice_reference'])) {
            $lookup = self::resolve_invoice_lookup_reference(wp_unslash($_POST['dacar_fb_lookup_invoice_reference']), 'fiscal');
            $order_id = $lookup['output_kind'] === 'fiscal' ? absint($lookup['order_id']) : 0;
        } elseif (isset($_POST['dacar_fb_lookup_order_id'])) {
            $lookup = self::resolve_invoice_lookup_reference(wp_unslash($_POST['dacar_fb_lookup_order_id']), 'fiscal');
            $order_id = $lookup['output_kind'] === 'fiscal' ? absint($lookup['order_id']) : 0;
        } elseif (isset($_GET['order_id'])) {
            $order_id = absint($_GET['order_id']);
        }
        if (!FB_Orchestrator::can_regenerate_invoice($order_id)) {
            wp_die(esc_html_x('Your plan does not allow regenerating invoices.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }
        if (!function_exists('wc_get_order')) {
            $result = 'error_wc';
        } elseif (!$order_id || !wc_get_order($order_id)) {
            $result = 'error_order';
        } else {
            $generated = \DacarDigital\FacturasBonitas\FB_Orchestrator::regenerate_invoice($order_id);
            $result = $generated ? 'success' : 'error_generate';
        }

        $redirect_base = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina');
        $redirect = add_query_arg(
            [
                'dacar_fb_regen'  => $result,
                'order_id'  => $order_id,
            ],
            $redirect_base
        );

        wp_safe_redirect($redirect);
        exit;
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
    protected static function resolve_invoice_lookup_reference($raw_reference, string $kind = ''): array {
        $input = is_string($raw_reference) ? trim(sanitize_text_field($raw_reference)) : '';
        $result = [
            'input' => $input,
            'order_id' => 0,
            'document_reference' => '',
            'matched_by' => '',
            'output_kind' => '',
            'status' => 'not_found',
        ];

        if ($input === '' || !function_exists('wc_get_order')) {
            return $result;
        }

        if (preg_match('/^#?([0-9]+)$/D', $input, $match)) {
            $order_id = absint($match[1]);
            if (!$order_id || !wc_get_order($order_id)) {
                return $result;
            }
            $result['order_id'] = $order_id;
            $result['matched_by'] = 'order_id';
            $kinds = [];
            if (self::order_has_fiscal_output($order_id)) {
                $kinds[] = 'fiscal';
            }
            if (self::order_has_courtesy_output($order_id)) {
                $kinds[] = 'courtesy';
            }
            if (count($kinds) > 1 && $kind === '') {
                $result['status'] = 'choose_kind';
                return $result;
            }
            if ($kind === '') {
                $kind = $kinds[0] ?? '';
            }
            if (!in_array($kind, $kinds, true)) {
                $result['status'] = 'no_output';
                return $result;
            }
            $result['output_kind'] = $kind;
            $result['document_reference'] = self::issued_reference($order_id, $kind);
            $result['status'] = 'matched';
            return $result;
        }

        $matches = self::find_issued_documents($input);
        if (count($matches) > 1) {
            $result['status'] = 'ambiguous';
            return $result;
        }
        return $matches ? array_replace($result, $matches[0], ['status' => 'matched']) : $result;
    }

    private static function issued_reference(int $order_id, string $kind): string {
        return $kind === 'courtesy'
            ? self::get_order_courtesy_reference_label($order_id)
            : self::get_order_invoice_reference_label($order_id);
    }

    private static function find_issued_documents(string $reference): array {
        $meta_keys = [
            'fiscal' => ['_dacar_fb_document_output_reference_v1', '_dacar_fb_invoice_number'],
            'courtesy' => ['_dacar_fb_courtesy_document_output_reference_v1', '_dacar_fb_courtesy_document_number'],
        ];
        $number = self::normalize_invoice_reference_for_lookup($reference);
        $pattern = preg_quote($reference);
        if ($number['is_valid']) {
            // Search each indexed meta key separately. An OR tree over multiple
            // key/value joins can multiply rows for every order in large stores.
            $separator = '[^A-Za-z0-9]+';
            $series = array_map('preg_quote', explode('/', $number['series']));
            $display_number = implode($separator, $series) . $separator . '0*' . $number['sequence_value']
                . $separator . $number['sequence_year'] . '([^0-9]|$)';
            $pattern .= '|' . preg_quote($number['logical_key']) . '|' . $display_number;
        }

        $matches = [];
        $priority = 0;
        $limit = 100;
        foreach ($meta_keys as $kind => [$modern_key, $legacy_key]) {
            foreach ([$modern_key, $legacy_key] as $key) {
                $query = [['key' => $key, 'value' => $pattern, 'compare' => 'REGEXP']];
                $page = 1;
                do {
                    $ids = self::get_invoice_lookup_candidate_ids($query, $limit, $page++);
                    foreach ($ids as $order_id) {
                        $order_id = absint($order_id);
                        $label = self::issued_reference($order_id, $kind);
                        if ($label === '#' . $order_id) {
                            continue;
                        }
                        $candidate_priority = 0;
                        if ($label === $reference) {
                            $candidate_priority = 2;
                        } elseif (self::issued_alias_matches($order_id, $reference, $number, $modern_key, $legacy_key, $label)) {
                            $candidate_priority = 1;
                        }
                        if ($candidate_priority === 0 || $candidate_priority < $priority) {
                            continue;
                        }
                        if ($candidate_priority > $priority) {
                            $priority = $candidate_priority;
                            $matches = [];
                        }
                        if (count($matches) < 2) {
                            $matches[$order_id . ':' . $kind] = [
                                'order_id' => $order_id,
                                'document_reference' => $label,
                                'matched_by' => $kind === 'courtesy' ? 'courtesy_reference' : 'invoice_reference',
                                'output_kind' => $kind,
                            ];
                        }
                        if ($priority === 2 && count($matches) === 2) {
                            return array_values($matches);
                        }
                    }
                } while (count($ids) === $limit);
            }
        }
        return array_values($matches);
    }

    private static function issued_alias_matches(
        int $order_id, string $reference, array $number, string $modern_key, string $legacy_key, string $label
    ): bool {
        $modern = FB_Order_Meta::get($order_id, $modern_key, true, []);
        $legacy = FB_Order_Meta::get($order_id, $legacy_key, true, '');
        if ($legacy === $reference) {
            return true;
        }
        if (!$number['is_valid']) {
            return false;
        }
        return (is_array($modern) && ($modern['logical_key'] ?? '') === $number['logical_key'])
            || self::invoice_references_share_logical_key($reference, $label)
            || (is_string($legacy) && self::invoice_references_share_logical_key($reference, $legacy));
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
    private static function get_invoice_lookup_candidate_ids(array $meta_query, int $limit, int $page): array {
        $order_util = '\Automattic\WooCommerce\Utilities\OrderUtil';
        if (class_exists($order_util) && $order_util::custom_orders_table_usage_is_enabled()) {
            $data_store = \Automattic\WooCommerce\Internal\DataStores\Orders\OrdersTableDataStore::class;
            $orders_table = $data_store::get_orders_table_name();
            $meta_table = $data_store::get_meta_table_name();
            $order_id = $orders_table . '.id';
            $select = 'SELECT ' . $order_id . ' FROM ';
            $native_join = $select . $orders_table . ' INNER JOIN ' . $meta_table . ' AS meta0 ON ';
            $meta_first = $select . $meta_table . ' AS meta0 STRAIGHT_JOIN ' . $orders_table . ' ON ';
            $orderby = '/ ORDER BY ' . preg_quote($order_id . ' ASC', '/') . '(?= LIMIT [0-9]+, [0-9]+$)/D';
            $query_filter = static function (string $sql, $order_query, array $args) use ($native_join, $meta_first, $orderby, $order_id): string {
                if (empty($args['dacar_fb_cabina_reference_query']) || strpos($sql, $native_join) !== 0) {
                    return $sql;
                }
                // Start with the reference meta key, then page the matches in the same numeric order.
                $ordered = preg_replace($orderby, ' ORDER BY ' . $order_id . ' + 0 ASC', $sql, 1, $changes);
                return $changes === 1 && is_string($ordered)
                    ? $meta_first . substr($ordered, strlen($native_join))
                    : $sql;
            };
            add_filter('woocommerce_orders_table_query_sql', $query_filter, 10, 3);
            try {
                $ids = wc_get_orders([
                    'type' => 'shop_order', 'limit' => $limit, 'paged' => $page, 'return' => 'ids',
                    'orderby' => 'ID', 'order' => 'ASC', 'meta_query' => $meta_query,
                    'dacar_fb_cabina_reference_query' => true,
                ]);
            } finally {
                remove_filter('woocommerce_orders_table_query_sql', $query_filter, 10);
            }
        } else {
            $query = new \WP_Query([
                'post_type' => 'shop_order', 'post_status' => array_keys(wc_get_order_statuses()),
                'posts_per_page' => $limit, 'paged' => $page, 'fields' => 'ids',
                'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'meta_query' => $meta_query,
            ]);
            $ids = $query->posts;
        }
        return is_array($ids) ? $ids : [];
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

    private static function invoice_references_share_logical_key(string $left, string $right): bool {
        $left = self::normalize_invoice_reference_for_lookup($left);
        $right = self::normalize_invoice_reference_for_lookup($right);

        return !empty($left['is_valid'])
            && !empty($right['is_valid'])
            && $left['logical_key'] !== ''
            && $left['logical_key'] === $right['logical_key'];
    }

    /** Compatibility delegates; state and limits belong to the common service. */
    public static function maybe_recover_remote_obligations_after_upgrade(): array {
        return FB_Remote_Recovery::maybe_recover_remote_obligations_after_upgrade();
    }

    public static function recover_remote_obligations_for_documents(): array {
        return FB_Remote_Recovery::recover_remote_obligations_for_documents();
    }

    /** Invoices screen. */
    public static function render_pdfs_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html_x('You do not have permission to access this section.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }

        $dacar_fb_can_global_listing = FB_Module_Access::billing('pdf.global_listing');
        $can_invoice_filters = FB_Module_Access::billing('pdf.invoice_filters');

        $request_method = isset($_SERVER['REQUEST_METHOD'])
            ? strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])))
            : '';
        $dacar_fb_facturas_view = $dacar_fb_can_global_listing && isset($_REQUEST['facturas_view'])
            && sanitize_key(wp_unslash($_REQUEST['facturas_view'])) === 'emitidas' ? 'emitidas' : 'cabina';

        $rows = $log_lines = [];
        $total_rows = $total_pages = 0;
        $filters = self::simple_pdf_filters();
        $current_page = $filters['page'];
        $limit = $filters['limit'];
        if ($dacar_fb_facturas_view === 'emitidas') {
            self::recover_remote_obligations_for_documents();
            if ($can_invoice_filters) {
                $filters = FB_Billing_Admin::get_pdf_filters(true);
            }
            $error_ids = $can_invoice_filters ? FB_Billing_Admin::diagnostic_error_ids() : [];
            $rows_data = FB_Billing_Admin::build_pdf_rows($filters, $error_ids);
            $rows = $rows_data['rows'];
            $total_rows = $rows_data['total'];
            $current_page = $filters['page'];
            $limit = $filters['limit'];
            $total_pages = $limit > 0 ? (int) ceil($total_rows / $limit) : 1;
        }
        $pdf_notice = '';
        $pdf_notice_type = '';
        $pdf_url = '';
        $lookup_order_id = 0;
        $lookup_reference = '';
        $lookup_display_reference = '';
        $lookup_output_kind = '';
        $lookup_success = false;
        $lookup_status = '';
        $lookup_issued_reference = '';
        if ($request_method === 'POST' && (isset($_POST['dacar_fb_lookup_invoice_reference']) || isset($_POST['dacar_fb_lookup_order_id']))) {
            $dacar_fb_facturas_view = 'cabina';
            if (!current_user_can('manage_options')) {
                $pdf_notice = _x('You do not have permission to search for invoices.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } elseif (!check_admin_referer('dacar_fb_lookup_action', 'dacar_fb_lookup_nonce')) {
                $pdf_notice = _x('Invalid security token for the invoice search.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } else {
                $raw_lookup = isset($_POST['dacar_fb_lookup_invoice_reference'])
                    ? wp_unslash($_POST['dacar_fb_lookup_invoice_reference'])
                    : wp_unslash($_POST['dacar_fb_lookup_order_id']);
                $lookup_context = self::build_cabina_lookup_context($raw_lookup, self::cabina_kind($_POST['dacar_fb_cabina_kind'] ?? ''));
                $lookup_reference = $lookup_context['lookup_reference'];
                $lookup_display_reference = $lookup_context['lookup_display_reference'];
                $lookup_order_id = $lookup_context['lookup_order_id'];
                $lookup_output_kind = $lookup_context['output_kind'];
                $lookup_status = $lookup_context['status'];

                if (!empty($lookup_context['lookup_success'])) {
                    wp_safe_redirect(add_query_arg(
                        [
                            'page' => 'facturas-bonitas-pdfs',
                            'facturas_view' => 'cabina',
                            'dacar_fb_cabina_reference' => (string) $lookup_order_id,
                            'dacar_fb_cabina_kind' => $lookup_output_kind,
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
            $dacar_fb_facturas_view = 'cabina';
            $lookup_context = self::build_cabina_lookup_context(
                wp_unslash($_GET['dacar_fb_cabina_reference']), self::cabina_kind($_GET['dacar_fb_cabina_kind'] ?? '')
            );
            $lookup_reference = $lookup_context['lookup_reference'];
            $lookup_display_reference = $lookup_context['lookup_display_reference'];
            $lookup_order_id = $lookup_context['lookup_order_id'];
            $lookup_output_kind = $lookup_context['output_kind'];
            $pdf_url = $lookup_context['pdf_url'];
            $lookup_status = $lookup_context['status'];
            $lookup_issued_reference = $lookup_context['lookup_success'] ? $lookup_display_reference : '';
            $pdf_notice = !empty($_GET['dacar_fb_cabina_loaded'])
                ? $lookup_context['pdf_notice']
                : '';
            $pdf_notice_type = $lookup_context['pdf_notice_type'];
        }

        if ($pdf_notice === '' && isset($_GET['dacar_fb_regen'])) {
            $dacar_fb_facturas_view = 'cabina';
            $regen_status = sanitize_key(wp_unslash($_GET['dacar_fb_regen']));
            $regen_order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
            $lookup_order_id = $regen_order_id;
            if ($regen_order_id > 0) {
                $lookup_display_reference = self::get_order_invoice_reference_label($regen_order_id);
                $lookup_reference = $lookup_display_reference;
            }

            if ($regen_status === 'success') {
                $pdf_notice = _x('PDF regenerated successfully.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'success';
                if ($regen_order_id) {
                    $nonce = wp_create_nonce('dacar_fb_download_invoice_' . $regen_order_id);
                    $pdf_url = add_query_arg(
                        [
                            'action' => 'dacar_fb_download_invoice',
                            'order_id' => $regen_order_id,
                            '_wpnonce' => $nonce,
                        ],
                        admin_url('admin-post.php')
                    );
                }
            } elseif ($regen_status === 'error_order') {
                $pdf_notice = _x('The requested invoice was not found.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } elseif ($regen_status === 'error_wc') {
                $pdf_notice = _x('WooCommerce is inactive. Regenerating order-linked PDF documents is unavailable in limited mode.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            } else {
                $pdf_notice = _x('Error regenerating PDF.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $pdf_notice_type = 'error';
            }
        }

        $lookup_success = $pdf_url !== '' && !empty($lookup_order_id);

        $can_regenerate = $lookup_order_id > 0 && FB_Orchestrator::can_regenerate_invoice($lookup_order_id);
        if (FB_Module_Access::billing_ready()) {
            include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/notices.php';
        }
        include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/pdfs-page.php';
    }

    /** Bulk regeneration. */


    /** Export log. */


    /** Local version download. */


    /** Local version restore. */


    protected static function plan_can($canonical, $legacy = '') {
        if (!class_exists(FB_Plan::class)) {
            return false;
        }

        if (FB_Plan::can((string) $canonical, true)) {
            return true;
        }

        return $legacy !== '' && FB_Plan::can((string) $legacy, true);
    }



    private static function cabina_kind($value): string {
        return is_string($value) && in_array($value, ['fiscal', 'courtesy'], true) ? $value : '';
    }

    public static function requested_issued_pdf_reference(): string {
        if (!isset($_GET['dacar_fb_issued_reference']) || !is_string($_GET['dacar_fb_issued_reference'])) {
            return '';
        }
        return trim(sanitize_text_field(wp_unslash($_GET['dacar_fb_issued_reference'])));
    }

    public static function get_issued_cabina_path(int $order_id, string $kind, string $reference): string {
        if ($reference === '' || self::issued_reference($order_id, $kind) !== $reference) {
            return '';
        }
        return $kind === 'courtesy'
            ? FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id)
            : FB_PDF_Output_Locator::get_current_invoice_path($order_id);
    }

    private static function build_cabina_lookup_context($raw_lookup, string $kind = ''): array {
        $lookup = self::resolve_invoice_lookup_reference($raw_lookup, $kind);
        $result = [
            'pdf_notice' => '',
            'pdf_notice_type' => 'error',
            'pdf_url' => '',
            'lookup_order_id' => $lookup['order_id'],
            'lookup_reference' => $lookup['input'],
            'lookup_display_reference' => $lookup['document_reference'],
            'output_kind' => $lookup['output_kind'],
            'lookup_success' => false,
            'status' => $lookup['status'],
        ];

        if (!function_exists('wc_get_order')) {
            $result['pdf_notice'] = _x('WooCommerce is inactive. Searching for order-linked PDF documents is unavailable in limited mode.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        } elseif ($lookup['input'] === '') {
            $result['pdf_notice'] = _x('Enter a document number or order ID.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        } elseif ($lookup['status'] === 'ambiguous') {
            $result['pdf_notice'] = _x('Several documents match this number. Enter the order ID.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        } elseif ($lookup['status'] === 'choose_kind') {
            $result['pdf_notice_type'] = 'info';
            $result['pdf_notice'] = _x('This order has an invoice and a courtesy receipt. Choose the document to open.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        } elseif ($lookup['status'] === 'no_output') {
            $result['pdf_notice'] = _x('This order has no issued document of the requested type.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        } elseif ($lookup['status'] !== 'matched') {
            $result['pdf_notice'] = sprintf(
                /* translators: %s: requested document reference. */
                _x('No document was found with the reference "%s".', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                $lookup['input']
            );
        } else {
            $order_id = $lookup['order_id'];
            $is_courtesy = $lookup['output_kind'] === 'courtesy';
            $reference = $lookup['document_reference'];
            if (self::get_issued_cabina_path($order_id, $lookup['output_kind'], $reference) === '') {
                $result['status'] = 'unavailable';
                $result['pdf_notice'] = _x('The document was found. Its stored PDF is currently unavailable.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                return $result;
            }
            $action = $is_courtesy ? 'dacar_fb_download_courtesy_document' : 'dacar_fb_download_invoice';
            $parameters = [
                'action' => $action,
                'order_id' => $order_id,
                'dacar_fb_issued_reference' => rawurlencode($reference),
                '_wpnonce' => wp_create_nonce($action . '_' . $order_id),
            ];
            if ($is_courtesy) {
                $parameters['document_key'] = self::get_order_courtesy_logical_key($order_id);
            }
            $result['pdf_url'] = add_query_arg($parameters, admin_url('admin-post.php'));
            if ($is_courtesy) {
                /* translators: %s: Full reference of the issued courtesy receipt. */
                $notice_format = _x('Courtesy receipt %s found.', 'plugin interface', 'dacar-digital-facturas-bonitas');
            } else {
                /* translators: %s: Full reference of the issued invoice. */
                $notice_format = _x('Invoice %s found.', 'plugin interface', 'dacar-digital-facturas-bonitas');
            }
            $result['pdf_notice'] = sprintf($notice_format, $reference);
            $result['pdf_notice_type'] = 'success';
            $result['lookup_success'] = true;
        }
        return $result;
    }

    protected static function build_row($order_id, $meta_path, $file_info, $generated_at, $status) {
        $timestamp = 0;
        if (!empty($generated_at)) {
            $timestamp = absint($generated_at);
        } elseif ($file_info && !empty($file_info['mtime'])) {
            $timestamp = absint($file_info['mtime']);
        }

        return [
            'order_id'  => $order_id,
            'output_kind' => 'fiscal',
            'status'    => $status,
            'timestamp' => $timestamp,
            'file_path' => $file_info ? $file_info['path'] : '',
            'meta_path' => is_string($meta_path) ? $meta_path : '',
        ];
    }

    protected static function build_courtesy_row(int $order_id): array {
        $meta_path = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_path', true, '');
        $reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        $document_key = is_array($reference) ? (string) ($reference['logical_key'] ?? ($reference['document_id'] ?? '')) : '';
        $path = class_exists('\\DacarDigital\\FacturasBonitas\\FB_Courtesy_Output_Locator')
            ? \DacarDigital\FacturasBonitas\FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order_id)
            : '';
        $generated_at = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_generated_at', true, '');
        $timestamp = is_numeric($generated_at) ? absint($generated_at) : (int) strtotime((string) $generated_at);
        if ($timestamp <= 0 && $path !== '' && is_file($path)) {
            $timestamp = absint(filemtime($path));
        }

        $status = $path !== '' && is_readable($path)
            ? 'generated'
            : self::resolve_remote_missing_file_status($order_id, 'error');

        return [
            'order_id' => $order_id,
            'output_kind' => 'courtesy',
            'document_reference' => self::get_order_courtesy_reference_label($order_id),
            'document_key' => $document_key,
            'status' => $status,
            'timestamp' => $timestamp,
            'file_path' => $path,
            'meta_path' => is_string($meta_path) ? $meta_path : '',
        ];
    }

    protected static function resolve_status($order_id, $meta_path, $file_info, array $error_ids) {
        $has_file = $file_info && !empty($file_info['path']) && is_readable($file_info['path']);
        $meta_path = is_string($meta_path) ? $meta_path : '';

        if ($has_file) {
            return 'generated';
        }

        if ($meta_path !== '' && !\DacarDigital\FacturasBonitas\FB_Storage::is_safe_path($meta_path)) {
            return 'error';
        }

        if ($meta_path !== '' && !$has_file) {
            return 'error';
        }

        $remote_status = self::resolve_remote_missing_file_status($order_id, '');
        if ($remote_status !== '') {
            return $remote_status;
        }

        if (function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
            if ($order && $order->has_status('completed')) {
                return 'pending';
            }
        }

        return 'pending';
    }

    /** Resolve the public listing state for a remote document without a file. */
    public static function resolve_remote_missing_file_status(int $order_id, string $fallback): string {
        if (!class_exists(FB_Orchestrator::class)) {
            return $fallback;
        }
        $state = FB_Orchestrator::remote_obligation_state($order_id);
        if (in_array($state, ['remote_pending', 'finalizing', 'adopting'], true)) {
            return 'pending';
        }
        if ($state === 'absent') {
            return $fallback;
        }
        return 'error';
    }

    protected static function get_invoice_order_ids($month, $max = 500) {
        if (!function_exists('wc_get_orders')) {
            return [];
        }

        $args = [
            'limit'   => min(500, max(1, absint($max))),
            'return'  => 'ids',
            'orderby' => 'date',
            'order'   => 'DESC',
        ];

        if (function_exists('wc_get_order_statuses')) {
            $args['status'] = array_map(static function ($status) {
                return strpos($status, 'wc-') === 0 ? substr($status, 3) : $status;
            }, array_keys(wc_get_order_statuses()));
        }

        $range = self::get_month_range($month);
        if ($range) {
            $args['date_created'] = $range;
        }

        return array_values(array_unique(array_filter(array_map('absint', wc_get_orders($args)))));
    }

    protected static function is_courtesy_only_order($order_id, $invoice_path): bool {
        $invoice_path = is_string($invoice_path) ? trim($invoice_path) : '';
        if ($invoice_path !== '') {
            return false;
        }

        return self::order_has_courtesy_output($order_id) && !self::order_has_fiscal_output($order_id);
    }

    private static function get_month_range($month) {
        if ($month === 'all') {
            return null;
        }

        try {
            $start = new \DateTime($month . '-01 00:00:00', new \DateTimeZone('UTC'));
            $end = clone $start;
            $end->modify('first day of next month');
            return $start->format('Y-m-d H:i:s') . '...' . $end->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function is_safe_invoice_path($path) {
        return \DacarDigital\FacturasBonitas\FB_Storage::is_safe_path($path);
    }





    /** Settings screen. */
    private static function active_settings_tab(): string {
        $fallback = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'general' : 'bienvenida';
        $tab = isset($_GET['tab']) && is_string($_GET['tab'])
            ? sanitize_key(wp_unslash($_GET['tab']))
            : '';
        return in_array($tab, ['bienvenida', 'general', 'facturas', 'documento-cortesia', 'plantillas', 'bonitas', 'licencia', 'pdf'], true)
            ? $tab
            : $fallback;
    }

    public static function render_page() {
        $dacar_fb_settings = FB_Settings::get();
        $active_tab = self::active_settings_tab();
        $request_method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))
            : 'GET';
        if ($active_tab === 'pdf') {
            wp_safe_redirect(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina'));
            exit;
        }
        $general_notice = '';
        $general_notice_type = '';
        $courtesy_sync_state = class_exists(FB_Billing_Settings_Sync::class)
            ? FB_Billing_Settings_Sync::state()
            : [];
        if (
            $active_tab === 'documento-cortesia'
            && $request_method !== 'POST'
            && class_exists(FB_Document_Mode_State::class)
            && FB_Document_Mode_State::should_refresh()
        ) {
            FB_Document_Mode_State::refresh();
        }
        if (!function_exists('wc_get_order')) {
            $general_notice = _x('WooCommerce is inactive. You can still use Facturas Bonitas in WordPress.', 'plugin interface', 'dacar-digital-facturas-bonitas');
            $general_notice_type = 'info';
        }
        if ($request_method === 'POST' && isset($_POST['dacar_fb_general_nonce'])) {
            if (!current_user_can('manage_options')) {
                $general_notice = _x('You do not have permission to save these settings.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $general_notice_type = 'error';
            } elseif (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dacar_fb_general_nonce'])), 'dacar_fb_save_general_settings')) {
                $general_notice = _x('Invalid security token for saving settings.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                $general_notice_type = 'error';
            } else {
                $incoming = isset($_POST['dacar_fb_settings']) && is_array($_POST['dacar_fb_settings'])
                    ? wp_unslash($_POST['dacar_fb_settings'])
                    : [];
                if ($active_tab !== 'general') {
                    unset($incoming['seller']);
                }
                $issuer_invalid = $active_tab === 'general'
                    && FB_Settings::missing_issuer_fields($incoming['seller'] ?? []) !== [];
                if ($issuer_invalid) {
                    // Redisplay this request only. Never persist or synchronize the rejected values.
                    $general_seller_attempt = is_array($incoming['seller'] ?? null) ? $incoming['seller'] : [];
                    $issuer_warning = _x('Changes not saved. Complete the required fields listed below.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                }
                $seller_email_error = FB_Settings::seller_email_update_error($incoming);
                if (!$issuer_invalid && $seller_email_error === null) {
                    $dacar_fb_settings = FB_Settings::update(array_merge($dacar_fb_settings, $incoming));
                }

                if ($issuer_invalid) {
                    $general_notice = $issuer_warning;
                    $general_notice_type = 'error';
                } elseif ($seller_email_error !== null) {
                    $general_notice = $seller_email_error->get_error_message();
                    $general_notice_type = 'error';
                } elseif (FB_Settings::has_numbering_validation_errors()) {
                    $general_notice = _x('The series is invalid. Use one or two alphanumeric segments of up to 7 characters.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                    $general_notice_type = 'error';
                } elseif (FB_Settings::issuer_ready() && class_exists(FB_Billing_Settings_Sync::class) && FB_Billing_Settings_Sync::should_sync_tab($active_tab)) {
                    $expected_hash = isset($_POST['dacar_fb_billing_expected_config_hash'])
                        ? sanitize_text_field(wp_unslash($_POST['dacar_fb_billing_expected_config_hash']))
                        : (string) ($courtesy_sync_state['remote_config_hash'] ?? '');
                    $sync = FB_Billing_Settings_Sync::save($dacar_fb_settings, $expected_hash);
                    if (!empty($sync['ok'])) {
                        $general_notice = _x('Settings saved and synchronized with Cerebro.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                        $general_notice_type = 'success';
                        if ($active_tab === 'documento-cortesia' && class_exists(FB_Document_Mode_State::class)) {
                            FB_Document_Mode_State::refresh();
                        }
                    } elseif (($sync['error_code'] ?? '') === 'fb_billing_settings_series_in_use') {
                        $general_notice = _x('This series is already used on another website. Choose another to continue. Your local draft was kept, but settings were not synchronized.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                        $general_notice_type = 'error';
                    } elseif (($sync['status'] ?? '') === 'conflict') {
                        $general_notice = _x('The remote settings differ. Your local draft was kept without overwriting them.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                        $general_notice_type = 'error';
                    } elseif (($sync['status'] ?? '') === 'error_visible') {
                        $general_notice = _x('Settings were saved locally, but synchronization needs review.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                        $general_notice_type = 'error';
                    } else {
                        $tier = class_exists(FB_Plan::class) ? FB_Plan::resolve_tier() : FB_Settings::get_plan_tier();
                        if ($tier === 'free' && !FB_Billing_Settings_Sync::should_sync()) {
                            $general_notice = _x('Free settings saved locally.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                            $general_notice_type = 'success';
                        } else {
                            $general_notice = _x('Settings saved locally and awaiting synchronization with Cerebro.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                            $general_notice_type = 'warning';
                        }
                    }
                } else {
                    $general_notice = _x('General settings saved.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                    $general_notice_type = 'success';
                }
            }
        }

        $preview_html    = '';
        $preview_error   = '';
        $preview_notice  = '';
        $preview_mode    = 'demo';
        $preview_tier = class_exists(FB_Plan::class) ? FB_Plan::resolve_tier() : FB_Settings::get_plan_tier();
        $preview_is_free = !self::visual_editor_available();
        if ($preview_is_free) {
            $preview_tier = 'free'; // Editor context only; no entitlement or lane is changed.
        }
        $fb_visual_bootstrap = [
            'status' => 'unknown_offline', 'config_hash' => '', 'visual_config_ref' => '', 'draft' => [],
        ];
        if (!$preview_is_free && in_array($active_tab, ['plantillas', 'bonitas'], true)) {
            $visual_context = self::visual_active_context($dacar_fb_settings);
            $dacar_fb_settings = $visual_context['settings'];
            $fb_visual_bootstrap = $visual_context;
        }
        $preview_document_type = $preview_is_free ? FB_Document_Policy::selected_document_type($dacar_fb_settings) : 'standard_invoice';

        if (!$preview_html) {
            $preview_mode = 'demo';
        }

        if ($request_method === 'POST') {
            if (
                current_user_can('manage_options')
                && isset($_POST['dacar_fb_preview_nonce'])
                && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['dacar_fb_preview_nonce'])), 'dacar_fb_preview_action')
                && isset($_POST['dacar_fb_settings'])
                && is_array($_POST['dacar_fb_settings'])
            ) {
                $preview_incoming = wp_unslash($_POST['dacar_fb_settings']);
                $dacar_fb_settings = FB_Settings::sanitize(array_merge($dacar_fb_settings, $preview_incoming));
            }
        }

        $preview_document_mode = isset($dacar_fb_settings['document']['mode']) && is_string($dacar_fb_settings['document']['mode'])
            ? sanitize_key($dacar_fb_settings['document']['mode'])
            : 'legal_invoice';
        if ($preview_is_free) {
            $preview_document_type = FB_Document_Policy::selected_document_type($dacar_fb_settings);
        } elseif ($preview_document_mode === 'courtesy_document') {
            $preview_document_type = 'courtesy_document';
        } else {
            $preview_document_type = 'standard_invoice';
        }

        if ($preview_is_free && empty($preview_error) && $active_tab === 'bonitas') {
            if (class_exists('DacarDigital\\FacturasBonitas\\FB_Bonitas')) {
                $preview_settings = $dacar_fb_settings;
                $preview_settings['_fb_preview_document_type'] = $preview_document_type;
                $preview_html = \DacarDigital\FacturasBonitas\FB_Bonitas::render_preview($preview_settings);
            } else {
                $preview_error = _x('The Bonitas modular preview could not be loaded.', 'plugin interface', 'dacar-digital-facturas-bonitas');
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

    public static function bulk_regenerate_invoices_handler() {
        if (!FB_Module_Access::billing_ready()) {
            wp_die(esc_html_x('You do not have permission to access this section.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }
        return FB_Billing_Admin::bulk_regenerate_invoices_handler();
    }

    public static function export_pdf_log_handler() {
        if (!FB_Module_Access::billing_ready()) {
            wp_die(esc_html_x('You do not have permission to access this section.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }
        return FB_Billing_Admin::export_pdf_log_handler();
    }

    public static function download_invoice_version_handler() {
        if (!FB_Module_Access::billing_ready()) {
            wp_die(esc_html_x('You do not have permission to access this section.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }
        return FB_Billing_Admin::download_invoice_version_handler();
    }

    public static function restore_invoice_version_handler() {
        if (!FB_Module_Access::billing_ready()) {
            wp_die(esc_html_x('You do not have permission to access this section.', 'plugin interface', 'dacar-digital-facturas-bonitas'), 403);
        }
        return FB_Billing_Admin::restore_invoice_version_handler();
    }

    private static function simple_pdf_filters(): array {
        $decimal_input = ['options' => ['regexp' => '/^[0-9]+$/D']];
        $page = filter_input(INPUT_GET, 'paged', FILTER_VALIDATE_REGEXP, $decimal_input);
        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_REGEXP, $decimal_input);
        return ['order_id' => 0, 'invoice_reference' => '', 'invoice_reference_active' => false,
            'status' => 'all', 'month' => 'all',
            'page' => self::positive_pdf_filter($page, 1, PHP_INT_MAX),
            'limit' => self::positive_pdf_filter($limit, 25, 25)];
    }

    private static function positive_pdf_filter($value, int $default, int $max): int {
        if (!is_string($value)) {
            return $default;
        }

        return filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, [
            'options' => ['default' => $default, 'min_range' => 1, 'max_range' => $max],
        ]);
    }
}
