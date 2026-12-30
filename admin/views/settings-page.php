<?php
if ( ! defined('ABSPATH') ) exit;

if ($active_tab !== 'bienvenida' && class_exists(\DacarDigital\FacturasBonitas\FB_Entitlement_Provider::class) && method_exists(\DacarDigital\FacturasBonitas\FB_Entitlement_Provider::class, 'refresh_if_available')) {
    \DacarDigital\FacturasBonitas\FB_Entitlement_Provider::refresh_if_available();
}
$dacar_fb_visual_is_free = !empty($preview_is_free);
$dacar_fb_visual_draft = isset($fb_visual_bootstrap['draft']) && is_array($fb_visual_bootstrap['draft']) ? $fb_visual_bootstrap['draft'] : [];
$dacar_fb_visual_actions_enabled = class_exists(\DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::class)
    && \DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::has_credentials();
?>
<div class="wrap fb-wrap"
     data-fb-visual-page-status="<?php echo esc_attr((string) ($fb_visual_bootstrap['status'] ?? 'unknown_offline')); ?>"
     data-fb-visual-page-hash="<?php echo esc_attr((string) ($fb_visual_bootstrap['config_hash'] ?? '')); ?>"
     data-fb-visual-page-ref="<?php echo esc_attr((string) ($fb_visual_bootstrap['visual_config_ref'] ?? '')); ?>"
     data-fb-visual-page-draft-base="<?php echo esc_attr((string) ($dacar_fb_visual_draft['base_config_hash'] ?? '')); ?>"
     data-fb-visual-page-has-draft="<?php echo $dacar_fb_visual_draft !== [] ? '1' : '0'; ?>">

    <h1 class="fb-title"><?php echo esc_html_x('Facturas Bonitas - Settings', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h1>
    <p class="fb-subtitle"><?php echo esc_html_x('Configure the plugin appearance and manage both the WooCommerce workflow and manual documents.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>

    <?php
    $dacar_fb_tab_bienvenida         = 'bienvenida';
    $dacar_fb_tab_general            = 'general';
    $dacar_fb_tab_facturas           = 'facturas';
    $dacar_fb_tab_documento_cortesia = 'documento-cortesia';
    $dacar_fb_tab_plantillas         = 'plantillas';
    $dacar_fb_tab_bonitas            = 'bonitas';
    $dacar_fb_tab_licencia           = 'licencia';
    ?>

    <h2 class="nav-tab-wrapper dacar-fb-admin-mt-16">
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_bienvenida)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_bienvenida) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('Welcome', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_general)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_general || $active_tab === '') ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('General', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_facturas)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_facturas) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('Invoices', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_documento_cortesia)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_documento_cortesia) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_plantillas)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_plantillas) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('Templates', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_bonitas)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_bonitas) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('Bonitas', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $dacar_fb_tab_licencia)); ?>" class="nav-tab <?php echo ($active_tab === $dacar_fb_tab_licencia) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html_x('License', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
    </h2>


    <?php if ($active_tab === $dacar_fb_tab_bienvenida) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-bienvenida.php'; ?>
    <?php elseif ($active_tab === $dacar_fb_tab_general || $active_tab === '') : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-general.php'; ?>
    <?php elseif ($active_tab === $dacar_fb_tab_facturas) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-facturas.php'; ?>
    <?php elseif ($active_tab === $dacar_fb_tab_documento_cortesia) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-documento-cortesia.php'; ?>
    <?php elseif ($active_tab === $dacar_fb_tab_licencia) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-licencia.php'; ?>
    <?php elseif ($active_tab === $dacar_fb_tab_plantillas) : ?>
    <?php
    $dacar_fb_tier = \DacarDigital\FacturasBonitas\FB_Settings::get_plan_tier();
    $dacar_fb_templates = $dacar_fb_visual_is_free
        ? \DacarDigital\FacturasBonitas\FB_Templates::get_templates('plantillas', 'free')
        : \DacarDigital\FacturasBonitas\FB_Templates::get_templates('invoices/official');
    $dacar_fb_selected = (string) ($dacar_fb_settings['active_template'] ?? '');
    $dacar_fb_placeholder_preview = \DacarDigital\FacturasBonitas\FB_Templates::get_preview_placeholder_url();
    ?>
    <div class="fb-layout">
        <form method="post" action="<?php echo esc_url($dacar_fb_visual_is_free ? admin_url('options.php') : admin_url('admin-post.php')); ?>" class="fb-form" id="fb-templates-form">
            <?php if ($dacar_fb_visual_is_free) : ?>
                <?php settings_fields('dacar_fb_settings_group'); ?>
                <h2><?php echo esc_html_x('Local invoice · Minimal Free', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php echo esc_html_x('Facturas Bonitas Free works locally without a license or connection to DACAR Digital.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php else : ?>
                <input type="hidden" name="action" value="dacar_fb_visual_nojs_reject">
                <h2>Bonitas cloud</h2>
                <p class="fb-note"><?php echo esc_html_x('The selected template is kept as a draft until you save the design in Bonitas.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php endif; ?>
            <div class="fb-template-grid">
                <?php foreach ($dacar_fb_templates as $dacar_fb_slug => $dacar_fb_tpl) : ?>
                    <label class="fb-template-card <?php echo $dacar_fb_selected === $dacar_fb_slug ? 'selected' : ''; ?>"
                           data-fb-template-card="1" data-template-slug="<?php echo esc_attr($dacar_fb_slug); ?>"
                           data-template-type="<?php echo esc_attr($dacar_fb_tpl['origin'] ?? 'plantillas'); ?>"
                           data-template-label="<?php echo esc_attr($dacar_fb_tpl['label']); ?>"
                           data-template-preview="<?php echo esc_url($dacar_fb_tpl['preview'] ?? $dacar_fb_placeholder_preview); ?>"
                           data-template-locked="0">
                        <input type="radio" name="dacar_fb_settings[active_template]" value="<?php echo esc_attr($dacar_fb_slug); ?>" <?php checked($dacar_fb_selected, $dacar_fb_slug); ?>>
                        <img src="<?php echo esc_url($dacar_fb_tpl['preview'] ?? $dacar_fb_placeholder_preview); ?>" class="fb-template-img" alt="<?php echo esc_attr($dacar_fb_tpl['label']); ?>">
                        <span class="fb-template-name"><?php echo esc_html($dacar_fb_tpl['label']); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </form>
        <?php if ($dacar_fb_visual_is_free) : ?>
            <section class="fb-card" data-fb-cloud-service-discovery>
                <h2><?php echo esc_html_x('Bonitas cloud · optional service', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p><?php echo esc_html_x('These four layouts and the corporate background are generated by our cloud service. Connect a free account to use them; no Billing purchase is required.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                <p class="fb-note"><?php echo esc_html_x('Samples of the cloud service; they are not local Dompdf templates.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                <div class="fb-template-grid">
                    <?php foreach (\DacarDigital\FacturasBonitas\FB_Templates::get_templates('invoices/official') as $dacar_fb_slug => $dacar_fb_tpl) : ?>
                        <a class="fb-cloud-sample" data-fb-cloud-sample="<?php echo esc_attr($dacar_fb_slug); ?>" href="<?php echo esc_url($dacar_fb_tpl['preview'] ?? $dacar_fb_placeholder_preview); ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?php echo esc_url($dacar_fb_tpl['preview'] ?? $dacar_fb_placeholder_preview); ?>" class="fb-template-img" alt="<?php echo esc_attr($dacar_fb_tpl['label']); ?>">
                            <span class="fb-template-name"><?php echo esc_html($dacar_fb_tpl['label']); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=licencia')); ?>"><?php echo esc_html_x('License', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?> · Bonitas cloud</a></p>
            </section>
        <?php endif; ?>
    </div>
    <?php else : ?>
    <?php if ($dacar_fb_visual_is_free) : ?>
        <h2><?php echo esc_html_x('Local invoice · Minimal Free', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
        <p class="fb-note"><?php echo esc_html_x('Facturas Bonitas Free works locally without a license or connection to DACAR Digital.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        <p class="fb-note"><a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=plantillas')); ?>"><?php echo esc_html_x('Bonitas cloud · optional service', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a></p>
        <?php if (\DacarDigital\FacturasBonitas\FB_Bonitas_Visual_Draft::read() !== []) : ?>
            <p class="fb-note"><?php echo esc_html_x('Your cloud design is preserved. Reconnect to use it; these controls apply only to the local template.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        <?php endif; ?>
    <?php else : ?>
        <h2>Bonitas cloud</h2>
    <?php endif; ?>
    <div class="fb-layout">

        <form method="post" action="<?php echo esc_url($dacar_fb_visual_is_free ? admin_url('options.php') : admin_url('admin-post.php')); ?>" class="fb-form" id="fb-settings-form">
            <?php if ($dacar_fb_visual_is_free) : ?>
                <?php settings_fields('dacar_fb_settings_group'); ?>
                <?php do_settings_sections('dacar_fb_settings_group'); ?>
            <?php else : ?>
                <input type="hidden" name="action" value="dacar_fb_visual_nojs_reject">
            <?php endif; ?>
            <input type="hidden" name="dacar_fb_settings[active_template]" value="<?php echo esc_attr(isset($dacar_fb_settings['active_template']) ? sanitize_key((string) $dacar_fb_settings['active_template']) : ''); ?>" data-fb-active-template-input>
            <?php
            $dacar_fb_has_plan = class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class);
            $dacar_fb_tier = $dacar_fb_visual_is_free ? 'free' : ($dacar_fb_has_plan ? \DacarDigital\FacturasBonitas\FB_Plan::resolve_tier() : \DacarDigital\FacturasBonitas\FB_Settings::get_plan_tier());
            $dacar_fb_is_free = ($dacar_fb_tier === 'free');
            $dacar_fb_visual_caps_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Capabilities';
            $dacar_fb_bonitas_caps_missing_for_premium = !$dacar_fb_is_free && !class_exists($dacar_fb_visual_caps_class);
            $dacar_fb_visual_can = static function (string $capability) use ($dacar_fb_tier): bool {
                if (strpos($capability, 'bonitas.') === 0) {
                    $caps_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Capabilities';
                    if (class_exists($caps_class)) {
                        $key = substr($capability, 8);
                        $caps = $caps_class::for_tier($dacar_fb_tier);
                        if (is_array($caps)) {
                            if (array_key_exists($key, $caps)) {
                                return !empty($caps[$key]);
                            }
                            if (array_key_exists($capability, $caps)) {
                                return !empty($caps[$capability]);
                            }
                        }

                        return false;
                    }

                    return false;
                }

                if (class_exists(\DacarDigital\FacturasBonitas\FB_Capability_Contract::class)) {
                    return \DacarDigital\FacturasBonitas\FB_Capability_Contract::can($capability, $dacar_fb_tier);
                }

                if (class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class) && \DacarDigital\FacturasBonitas\FB_Plan::can($capability, true)) {
                    return true;
                }

                return false;
            };
            $dacar_fb_visual_value = static function (string $capability, $default = null) use ($dacar_fb_tier) {
                if (strpos($capability, 'bonitas.') === 0) {
                    $caps_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Capabilities';
                    if (!class_exists($caps_class)) {
                        return $default;
                    }

                    $key = strpos($capability, 'bonitas.') === 0 ? substr($capability, 8) : $capability;
                    $caps = $caps_class::for_tier($dacar_fb_tier);
                    if (is_array($caps) && array_key_exists($key, $caps)) {
                        return $caps[$key];
                    }
                    if (is_array($caps) && array_key_exists($capability, $caps)) {
                        return $caps[$capability];
                    }

                    return $default;
                }

                if (class_exists(\DacarDigital\FacturasBonitas\FB_Capability_Contract::class) && method_exists(\DacarDigital\FacturasBonitas\FB_Capability_Contract::class, 'value')) {
                    return \DacarDigital\FacturasBonitas\FB_Capability_Contract::value($capability, $dacar_fb_tier, $default);
                }

                return $default;
            };
            $dacar_fb_can_corporate_background = $dacar_fb_visual_can('bonitas.corporate_background');
            $dacar_fb_asset_status = static function (array $asset): array {
                if (class_exists('\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Assets')) {
                    return \DacarDigital\FacturasBonitas\FB_Bonitas_Assets::admin_status($asset);
                }

                return [
                    'status' => 'not_prepared',
                    'detail_code' => '',
                    'label' => _x('The image is awaiting preparation.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                    'prepared' => false,
                    'prepared_url' => '',
                ];
            };
            $dacar_fb_render_asset_status = static function (string $asset_type, array $asset, bool $allowed = true) use ($dacar_fb_asset_status): void {
                if (!$allowed) {
                    return;
                }

                $status = $dacar_fb_asset_status($asset);
                $code = isset($status['status']) && is_string($status['status']) ? sanitize_key($status['status']) : 'not_prepared';
                $detail = isset($status['detail_code']) && is_string($status['detail_code']) ? sanitize_key($status['detail_code']) : '';
                $dacar_fb_label = isset($status['label']) && is_string($status['label']) ? $status['label'] : _x('The image is awaiting preparation.', 'plugin interface', 'dacar-digital-facturas-bonitas');
                ?>
                <div class="fb-asset-status fb-asset-status--<?php echo esc_attr($code); ?>" data-fb-asset-status="<?php echo esc_attr($asset_type); ?>" data-fb-asset-code="<?php echo esc_attr($code); ?>" data-fb-asset-detail="<?php echo esc_attr($detail); ?>">
                    <span class="fb-asset-status__dot" aria-hidden="true"></span>
                    <span class="fb-asset-status__text"><?php echo esc_html($dacar_fb_label); ?></span>
                </div>
                <?php
            };
            ?>

            <?php if ($dacar_fb_bonitas_caps_missing_for_premium) : ?>
                <div class="notice notice-error">
                    <p><?php echo esc_html_x('The Bonitas capabilities layer could not be loaded. Premium controls remain locked until the technical issue is resolved.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                </div>
            <?php endif; ?>

            <div class="fb-cols fb-bonitas-shell">
                <div class="fb-col">
                    <?php
                    $dacar_fb_image_editor_available = function_exists('wp_image_editor_supports')
                        ? wp_image_editor_supports(['mime_type' => 'image/jpeg'])
                        : false;
                    ?>
                    <?php if (!$dacar_fb_is_free && !$dacar_fb_image_editor_available) : ?>
                        <div class="fb-asset-status fb-asset-status--not_prepared">
                            <span class="fb-asset-status__dot" aria-hidden="true"></span>
                            <span class="fb-asset-status__text"><?php echo esc_html_x('The WordPress image editor is unavailable on this server. New images cannot be optimized until GD or Imagick is enabled.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                    <?php endif; ?>

                    <details class="fb-acc" open>
                        <summary><?php echo esc_html_x('Logo', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                        <div class="fb-acc-body">
                            <div class="fb-card dacar-fb-admin-card-reset">
                                <?php
                                $dacar_fb_branding = isset($dacar_fb_settings['branding']) && is_array($dacar_fb_settings['branding']) ? $dacar_fb_settings['branding'] : [];
                                $dacar_fb_logo_mode = is_string($dacar_fb_branding['logo_mode'] ?? '') ? $dacar_fb_branding['logo_mode'] : 'text';
                                if (!in_array($dacar_fb_logo_mode, ['text', 'image'], true)) {
                                    $dacar_fb_logo_mode = 'text';
                                }
                                $dacar_fb_logo_text = isset($dacar_fb_branding['text']) && is_string($dacar_fb_branding['text']) ? $dacar_fb_branding['text'] : '';
                                $dacar_fb_logo_id  = isset($dacar_fb_branding['logo']['id']) ? absint($dacar_fb_branding['logo']['id']) : 0;
                                $dacar_fb_logo_url = isset($dacar_fb_branding['logo']['url']) ? $dacar_fb_branding['logo']['url'] : '';
                                $dacar_fb_logo_text_value = $dacar_fb_logo_text;
                                $dacar_fb_logo_text_hint = function_exists('get_bloginfo') ? get_bloginfo('name') : '';
                                $dacar_fb_logo_align = is_string($dacar_fb_branding['align'] ?? '') ? $dacar_fb_branding['align'] : 'left';
                                if (!in_array($dacar_fb_logo_align, ['left', 'center', 'right'], true)) {
                                    $dacar_fb_logo_align = 'left';
                                }
                                $dacar_fb_logo_text_size = is_string($dacar_fb_branding['logo_text_size'] ?? '') ? $dacar_fb_branding['logo_text_size'] : 'm';
                                if ($dacar_fb_logo_text_size === 'xl') {
                                    $dacar_fb_logo_text_size = 'l';
                                }
                                if (!in_array($dacar_fb_logo_text_size, ['s', 'm', 'l'], true)) {
                                    $dacar_fb_logo_text_size = 'm';
                                }
                                $dacar_fb_logo_image_size = is_string($dacar_fb_branding['logo_image_size'] ?? '') ? $dacar_fb_branding['logo_image_size'] : 'm';
                                if ($dacar_fb_logo_image_size === 'xl') {
                                    $dacar_fb_logo_image_size = 'l';
                                }
                                if (!in_array($dacar_fb_logo_image_size, ['s', 'm', 'l'], true)) {
                                    $dacar_fb_logo_image_size = 'm';
                                }
                                $dacar_fb_logo_text_weight = is_string($dacar_fb_branding['logo_text_weight'] ?? '') ? $dacar_fb_branding['logo_text_weight'] : 'semibold';
                                if (!in_array($dacar_fb_logo_text_weight, ['regular', 'semibold', 'bold'], true)) {
                                    $dacar_fb_logo_text_weight = 'semibold';
                                }
                                $dacar_fb_logo_on_corporate_background = !empty($dacar_fb_branding['logo_on_corporate_background']);
                                $dacar_fb_is_basic_plus = $dacar_fb_visual_can('bonitas.logo_image');
                                $dacar_fb_is_pro_suite = $dacar_fb_visual_can('bonitas.logo_fit_cover');
                                $dacar_fb_is_proplus = $dacar_fb_visual_can('bonitas.logo_on_corporate_background');
                                $dacar_fb_active_template_for_logo = is_string($dacar_fb_settings['active_template'] ?? '') ? sanitize_key($dacar_fb_settings['active_template']) : '';
                                $dacar_fb_is_minimal_free_logo_layout = ($dacar_fb_tier === 'free' || $dacar_fb_active_template_for_logo === 'minimal-free-v3');
                                $dacar_fb_is_basic_normal_02_logo_layout = ($dacar_fb_active_template_for_logo === 'basic-normal-02');
                                $dacar_fb_is_basic_normal_04_logo_layout = ($dacar_fb_active_template_for_logo === 'basic-normal-04');
                                $dacar_fb_has_two_logo_weights = in_array($dacar_fb_active_template_for_logo, ['basic-normal-01', 'basic-normal-02', 'basic-normal-03', 'basic-normal-04'], true);
                                $dacar_fb_logo_weight_preference = $dacar_fb_logo_text_weight;
                                $dacar_fb_logo_single_weight_fonts = [];
                                $dacar_fb_logo_effective_font = 'inter';
                                if ($dacar_fb_has_two_logo_weights && $dacar_fb_is_pro_suite) {
                                    $dacar_fb_logo_typography_caps = \DacarDigital\FacturasBonitas\FB_Bonitas_Capabilities::for_tier($dacar_fb_tier);
                                    $dacar_fb_logo_typography = \DacarDigital\FacturasBonitas\FB_Bonitas_Feature_Typography::build(
                                        is_array($dacar_fb_settings['typography'] ?? null) ? $dacar_fb_settings['typography'] : [],
                                        $dacar_fb_logo_typography_caps
                                    );
                                    $dacar_fb_logo_effective_font = $dacar_fb_logo_typography['font_family'];
                                    $dacar_fb_logo_single_weight_fonts = \DacarDigital\FacturasBonitas\FB_Bonitas_Feature_Typography::single_weight_logo_fonts();
                                }
                                $dacar_fb_logo_has_single_weight = in_array($dacar_fb_logo_effective_font, $dacar_fb_logo_single_weight_fonts, true);
                                $dacar_fb_logo_align_preference = $dacar_fb_logo_align;
                                if ($dacar_fb_is_basic_normal_02_logo_layout) {
                                    $dacar_fb_logo_align = 'center';
                                }
                                if ($dacar_fb_has_two_logo_weights && $dacar_fb_logo_text_weight === 'semibold') {
                                    $dacar_fb_logo_text_weight = 'bold';
                                }
                                if ($dacar_fb_is_minimal_free_logo_layout && $dacar_fb_logo_align === 'right') {
                                    $dacar_fb_logo_align = 'center';
                                }
                                if ($dacar_fb_is_basic_normal_04_logo_layout && $dacar_fb_logo_align === 'right') {
                                    $dacar_fb_logo_align = 'center';
                                }
                                if ($dacar_fb_is_basic_normal_04_logo_layout && $dacar_fb_logo_text_size === 'l') {
                                    $dacar_fb_logo_text_size = 'm';
                                }
                                if (!$dacar_fb_is_basic_plus) {
                                    $dacar_fb_logo_mode = 'text';
                                }
                                ?>

                                <div class="fb-bonitas-radio-stack dacar-fb-admin-mt-8">
                                    <label class="fb-bonitas-radio-line">
                                        <input type="radio" name="dacar_fb_settings[branding][logo_mode]" value="text" <?php checked('text', $dacar_fb_logo_mode); ?>>
                                        <span><?php echo esc_html_x('Text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                    </label>
                                    <label class="fb-bonitas-radio-line <?php echo $dacar_fb_is_basic_plus ? '' : 'is-disabled'; ?>">
                                        <input type="radio" name="dacar_fb_settings[branding][logo_mode]" value="image" <?php checked('image', $dacar_fb_logo_mode); ?> <?php echo $dacar_fb_is_basic_plus ? '' : 'disabled aria-disabled="true"'; ?>>
                                        <span><?php echo esc_html_x('Image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                    </label>
                                </div>

                                <div class="dacar-fb-admin-mt-8<?php echo esc_attr(($dacar_fb_logo_mode === 'text') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-logo-text>
                                    <label class="dacar-fb-admin-field-stack">
                                        <span><?php echo esc_html_x('Logo text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <input type="text" name="dacar_fb_settings[branding][text]" value="<?php echo esc_attr($dacar_fb_logo_text_value); ?>" placeholder="<?php echo esc_attr($dacar_fb_logo_text_hint); ?>" class="fb-input fb-bonitas-text-input" maxlength="18">
                                    </label>
                                    <?php if ($dacar_fb_is_basic_plus) : ?>
                                        <label class="dacar-fb-admin-field-stack dacar-fb-admin-mt-8">
                                            <span><?php echo esc_html_x('Logo text size', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <span class="fb-bonitas-select-wrap">
                                                <select name="dacar_fb_settings[branding][logo_text_size]" class="fb-input fb-bonitas-select-control">
                                                    <option value="s" <?php selected($dacar_fb_logo_text_size, 's'); ?>><?php echo esc_html_x('Small', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <option value="m" <?php selected($dacar_fb_logo_text_size, 'm'); ?>><?php echo esc_html_x('Normal', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <?php if (!$dacar_fb_is_basic_normal_04_logo_layout) : ?>
                                                        <option value="l" <?php selected($dacar_fb_logo_text_size, 'l'); ?>><?php echo esc_html_x('Large', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <?php endif; ?>
                                                </select>
                                            </span>
                                        </label>
                                    <?php endif; ?>
                                    <?php if ($dacar_fb_is_pro_suite) : ?>
                                        <label class="dacar-fb-admin-field-stack dacar-fb-admin-mt-8"<?php if ($dacar_fb_has_two_logo_weights) : ?> data-fb-logo-weight-fonts="<?php echo esc_attr(wp_json_encode($dacar_fb_logo_single_weight_fonts)); ?>" data-fb-logo-weight-font="<?php echo esc_attr($dacar_fb_logo_effective_font); ?>"<?php endif; ?>>
                                            <span><?php echo esc_html_x('Logo font weight', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <span class="fb-bonitas-select-wrap<?php echo $dacar_fb_logo_has_single_weight ? ' dacar-fb-is-hidden' : ''; ?>" data-fb-logo-weight-choices>
                                                <select name="dacar_fb_settings[branding][logo_text_weight]" class="fb-input fb-bonitas-select-control">
                                                    <option value="regular" <?php selected($dacar_fb_logo_text_weight, 'regular'); ?>><?php echo esc_html_x('Normal', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <?php if (!$dacar_fb_has_two_logo_weights) : ?>
                                                    <option value="semibold" <?php selected($dacar_fb_logo_text_weight, 'semibold'); ?>><?php echo esc_html_x('Medium', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <?php endif; ?>
                                                    <option value="<?php echo esc_attr($dacar_fb_has_two_logo_weights && $dacar_fb_logo_weight_preference === 'semibold' ? 'semibold' : 'bold'); ?>" <?php selected($dacar_fb_logo_text_weight, 'bold'); ?>><?php echo esc_html_x('Strong', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                </select>
                                            </span>
                                            <?php if ($dacar_fb_has_two_logo_weights) : ?>
                                            <span class="fb-input<?php echo $dacar_fb_logo_has_single_weight ? '' : ' dacar-fb-is-hidden'; ?>" data-fb-logo-single-weight role="status"><?php echo esc_html_x('Single weight', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <?php endif; ?>
                                        </label>
                                    <?php endif; ?>
                                </div>

                                <div class="dacar-fb-admin-mt-12<?php echo esc_attr(($dacar_fb_logo_mode === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-logo-uploader>
                                    <div class="dacar-fb-admin-weight-600 dacar-fb-admin-mb-6"><?php echo esc_html_x('Logo image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></div>
                                    <input type="hidden" id="fb-logo-id" name="dacar_fb_settings[branding][logo][id]" value="<?php echo esc_attr($dacar_fb_logo_id); ?>">
                                    <input type="hidden" id="fb-logo-url" name="dacar_fb_settings[branding][logo][url]" value="<?php echo esc_attr($dacar_fb_logo_url); ?>">

                                    <div class="fb-logo-actions">
                                        <button type="button" class="button fb-upload-logo fb-bonitas-action-button fb-bonitas-action-button--primary" <?php echo $dacar_fb_is_basic_plus ? '' : 'disabled aria-disabled="true"'; ?>>
                                            <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                                            <span><?php echo esc_html_x('Select logo', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </button>
                                        <button type="button" class="button fb-remove-logo fb-bonitas-action-button fb-bonitas-action-button--secondary" id="fb-remove-logo" <?php echo $dacar_fb_is_basic_plus ? '' : 'disabled aria-disabled="true"'; ?>>
                                            <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                                            <span><?php echo esc_html_x('Remove logo', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </button>
                                        <img id="fb-logo-preview" class="dacar-fb-admin-image-preview<?php echo esc_attr($dacar_fb_logo_url ? '' : ' dacar-fb-is-hidden'); ?>" src="<?php echo esc_url($dacar_fb_logo_url); ?>">
                                    </div>
                                    <?php $dacar_fb_render_asset_status('logo_image', is_array($dacar_fb_branding['logo'] ?? null) ? $dacar_fb_branding['logo'] : [], $dacar_fb_is_basic_plus && $dacar_fb_logo_mode === 'image'); ?>
                                    <?php if ($dacar_fb_is_basic_plus) : ?>
                                        <label class="dacar-fb-admin-field-stack dacar-fb-admin-mt-8 dacar-fb-admin-max-240">
                                            <span><?php echo esc_html_x('Logo image size', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <span class="fb-bonitas-select-wrap">
                                                <select name="dacar_fb_settings[branding][logo_image_size]" class="fb-input fb-bonitas-select-control">
                                                    <option value="s" <?php selected($dacar_fb_logo_image_size, 's'); ?>><?php echo esc_html_x('Small', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <option value="m" <?php selected($dacar_fb_logo_image_size, 'm'); ?>><?php echo esc_html_x('Normal', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    <option value="l" <?php selected($dacar_fb_logo_image_size, 'l'); ?>><?php echo esc_html_x('Large', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                </select>
                                            </span>
                                        </label>
                                    <?php endif; ?>
                                </div>

                                <div class="dacar-fb-admin-mt-12 dacar-fb-admin-max-240">
                                    <label class="dacar-fb-admin-field-stack">
                                        <span><?php echo esc_html_x('Alignment', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <span class="fb-bonitas-select-wrap">
                                            <select name="dacar_fb_settings[branding][align]" class="fb-input fb-bonitas-select-control" <?php echo $dacar_fb_is_basic_normal_02_logo_layout ? 'disabled aria-disabled="true"' : ''; ?>>
                                                <?php if (!$dacar_fb_is_basic_normal_02_logo_layout) : ?>
                                                <option value="left" <?php selected($dacar_fb_logo_align, 'left'); ?>><?php echo esc_html_x('Left', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                <?php endif; ?>
                                                <option value="center" <?php selected($dacar_fb_logo_align, 'center'); ?>><?php echo esc_html_x('Center', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                <?php if (!$dacar_fb_is_minimal_free_logo_layout && !$dacar_fb_is_basic_normal_02_logo_layout && !$dacar_fb_is_basic_normal_04_logo_layout) : ?>
                                                    <option value="right" <?php selected($dacar_fb_logo_align, 'right'); ?>><?php echo esc_html_x('Right', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                <?php endif; ?>
                                            </select>
                                        </span>
                                        <?php if ($dacar_fb_is_basic_normal_02_logo_layout) : ?>
                                            <?php // Keep the general preference for layouts that allow alignment. ?>
                                            <input type="hidden" name="dacar_fb_settings[branding][align]" value="<?php echo esc_attr($dacar_fb_logo_align_preference); ?>">
                                        <?php endif; ?>
                                    </label>
                                </div>
                                <?php if ($dacar_fb_is_proplus) : ?>
                                    <label class="dacar-fb-admin-inline-center dacar-fb-admin-mt-12">
                                        <input type="checkbox" name="dacar_fb_settings[branding][logo_on_corporate_background]" value="1" <?php checked($dacar_fb_logo_on_corporate_background); ?>>
                                        <span><?php echo esc_html_x('Logo over corporate background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                    </label>
                                <?php endif; ?>
                                <?php if (current_user_can('manage_options') && !$dacar_fb_is_free) : ?>
                                    <div class="fb-asset-regenerator" data-fb-asset-regenerator>
                                        <button type="button" class="button fb-bonitas-action-button fb-bonitas-action-button--secondary" data-fb-regenerate-assets>
                                            <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                            <span data-fb-regenerate-assets-label><?php echo esc_html_x('Regenerate images', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </button>
                                        <span class="fb-note" data-fb-regenerate-assets-message><?php echo esc_html_x('Prepare the configured images again without changing the originals.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>

                    <details class="fb-acc">
                        <summary><?php echo esc_html_x('Fonts', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                        <div class="fb-acc-body">
                            <div class="fb-card dacar-fb-admin-card-reset">
                                <p class="fb-note"><?php echo esc_html_x('Main font for the document.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>

                                <?php
                                $dacar_fb_bonitas_caps_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Capabilities';
                                $dacar_fb_typography_feature_class = '\\DacarDigital\\FacturasBonitas\\FB_Bonitas_Feature_Typography';
                                $dacar_fb_typography_caps = class_exists($dacar_fb_bonitas_caps_class) ? $dacar_fb_bonitas_caps_class::for_tier($dacar_fb_tier) : [];
                                $dacar_fb_typography_feature_available = class_exists($dacar_fb_typography_feature_class)
                                    && method_exists($dacar_fb_typography_feature_class, 'available_fonts_for_mode');
                                $dacar_fb_fonts_mode = isset($dacar_fb_typography_caps['typography_mode']) ? (string) $dacar_fb_typography_caps['typography_mode'] : 'fixed';
                                $dacar_fb_typography_user_selectable = $dacar_fb_visual_can('bonitas.typography_user_selectable')
                                    || !empty($dacar_fb_typography_caps['typography_user_selectable']);
                                $dacar_fb_typography_cloud_catalog = !empty($dacar_fb_typography_caps['typography_cloud_catalog']);
                                $dacar_fb_typography_fixed_pack = !empty($dacar_fb_typography_caps['typography_fixed_pack']);
                                $dacar_fb_typography = isset($dacar_fb_settings['typography']) && is_array($dacar_fb_settings['typography']) ? $dacar_fb_settings['typography'] : [];
                                $dacar_fb_font_selected = $dacar_fb_typography['font_family'] ?? ($dacar_fb_settings['font_family'] ?? \DacarDigital\FacturasBonitas\FB_Settings::FONT_INTER);

                                $dacar_fb_allowed_font_slugs = $dacar_fb_typography_feature_available
                                    ? $dacar_fb_typography_feature_class::available_fonts_for_mode($dacar_fb_fonts_mode)
                                    : [\DacarDigital\FacturasBonitas\FB_Settings::FONT_INTER];
                                if (!is_array($dacar_fb_allowed_font_slugs)) {
                                    $dacar_fb_allowed_font_slugs = [];
                                }
                                $dacar_fb_font_labels = [
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_INTER         => _x('Inter', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_MONTSERRAT    => _x('Montserrat', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_PLAYFAIR      => _x('Playfair Display', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_SOURCE_SANS_3 => _x('Source Sans 3', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_MERRIWEATHER  => _x('Merriweather', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_ROBOTO        => _x('Roboto', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_OSWALD        => _x('Oswald', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_LATO          => _x('Lato', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                    \DacarDigital\FacturasBonitas\FB_Settings::FONT_EB_GARAMOND   => _x('EB Garamond', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                ];
                                $dacar_fb_font_label = static function ($dacar_fb_slug) use ($dacar_fb_font_labels) {
                                    return $dacar_fb_font_labels[$dacar_fb_slug] ?? ucwords(str_replace('-', ' ', (string) $dacar_fb_slug));
                                };

                                $dacar_fb_options_fonts = [];
                                foreach ($dacar_fb_allowed_font_slugs as $dacar_fb_slug) {
                                    $dacar_fb_label = $dacar_fb_font_label($dacar_fb_slug);
                                    $dacar_fb_options_fonts[] = ['slug' => $dacar_fb_slug, 'label' => $dacar_fb_label, 'locked' => false];
                                }

                                if (empty($dacar_fb_options_fonts)) {
                                    $dacar_fb_options_fonts[] = ['slug' => \DacarDigital\FacturasBonitas\FB_Settings::FONT_INTER, 'label' => _x('Inter', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'locked' => false];
                                }
                                $dacar_fb_allowed_slugs_fonts = $dacar_fb_allowed_font_slugs;
                                if (!in_array($dacar_fb_font_selected, $dacar_fb_allowed_slugs_fonts, true)) {
                                    $dacar_fb_font_selected = $dacar_fb_options_fonts[0]['slug'];
                                }
                                ?>

                                <?php if ($dacar_fb_fonts_mode === 'fixed') : ?>
                                    <p class="dacar-fb-admin-section-label"><?php echo esc_html_x('Font: Inter (fixed in FREE)', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <input type="hidden" name="dacar_fb_settings[typography][font_family]" value="inter">
                                    <p class="fb-note dacar-fb-admin-mt-6"><?php echo esc_html_x('Cloud font catalog', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                <?php elseif ($dacar_fb_typography_fixed_pack && !$dacar_fb_typography_user_selectable) : ?>
                                    <p class="dacar-fb-admin-section-label"><?php echo esc_html_x('Basic pack: 4 fixed fonts', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <input type="hidden" name="dacar_fb_settings[typography][font_family]" value="inter">
                                    <div class="dacar-fb-admin-responsive-grid">
                                        <?php foreach ($dacar_fb_options_fonts as $dacar_fb_opt) : ?>
                                            <div class="dacar-fb-admin-bordered-inline">
                                                <span>
                                                    <div class="dacar-fb-admin-weight-700"><?php echo esc_html($dacar_fb_opt['label']); ?></div>
                                                    <div class="dacar-fb-admin-secondary-text">Aa Bb Cc</div>
                                                </span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <p class="fb-note dacar-fb-admin-mt-8"><?php echo esc_html_x('Basic uses a fixed font pack. Pro lets you choose the global font.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                <?php elseif ($dacar_fb_typography_cloud_catalog) : ?>
                                    <p class="dacar-fb-admin-section-label"><?php echo esc_html_x('Cloud font catalog', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <label class="dacar-fb-admin-field-stack dacar-fb-admin-max-360">
                                        <span><?php echo esc_html_x('Global font', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <span class="fb-bonitas-select-wrap">
                                            <select name="dacar_fb_settings[typography][font_family]" class="fb-input fb-bonitas-select-control">
                                                <?php foreach ($dacar_fb_options_fonts as $dacar_fb_opt) : ?>
                                                    <option value="<?php echo esc_attr($dacar_fb_opt['slug']); ?>" <?php selected($dacar_fb_font_selected, $dacar_fb_opt['slug']); ?>>
                                                        <?php echo esc_html($dacar_fb_opt['label']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </span>
                                    </label>
                                <?php else : ?>
                                    <div class="fb-font-card-list <?php echo in_array($dacar_fb_tier, ['basic', 'pro'], true) ? 'fb-font-card-list--soft' : ''; ?>">
                                        <?php foreach ($dacar_fb_options_fonts as $dacar_fb_opt) : ?>
                                            <?php
                                            $dacar_fb_is_locked = !empty($dacar_fb_opt['locked']);
                                            $dacar_fb_is_selected = (!$dacar_fb_is_locked && $dacar_fb_font_selected === $dacar_fb_opt['slug']);
                                            ?>
                                            <label class="fb-font-card <?php echo $dacar_fb_is_selected ? 'is-selected' : ''; ?> <?php echo $dacar_fb_is_locked ? 'fb-option-locked' : ''; ?>">
                                                <input type="radio"
                                                       name="dacar_fb_settings[typography][font_family]"
                                                       value="<?php echo esc_attr($dacar_fb_opt['slug']); ?>"
                                                       <?php checked($dacar_fb_is_selected); ?>
                                                       <?php disabled($dacar_fb_is_locked); ?>
                                                       aria-disabled="<?php echo esc_attr($dacar_fb_is_locked ? 'true' : 'false'); ?>">
                                                <span class="fb-font-card__body">
                                                    <span class="fb-font-card__name"><?php echo esc_html($dacar_fb_opt['label']); ?></span>
                                                    <span class="fb-font-card__sample">Aa Bb Cc</span>
                                                    <?php if ($dacar_fb_is_locked) : ?>
                                                        <div class="fb-lock-label dacar-fb-admin-mt-4"><?php echo esc_html_x('LOCKED', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></div>
                                                    <?php endif; ?>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                            </div>
                        </div>
                    </details>

                    <details class="fb-acc">
                        <summary><?php echo esc_html_x('Colors', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                        <div class="fb-acc-body">
                            <div class="fb-card dacar-fb-admin-card-reset">
                                <?php
                                $dacar_fb_colors_caps = [];
                                if (class_exists('\DacarDigital\FacturasBonitas\FB_Bonitas_Capabilities')) {
                                    $dacar_fb_colors_caps = \DacarDigital\FacturasBonitas\FB_Bonitas_Capabilities::for_tier($dacar_fb_tier);
                                }

                                $dacar_fb_colors_mode = isset($dacar_fb_colors_caps['colors_mode']) ? (string) $dacar_fb_colors_caps['colors_mode'] : null;
                                if (!$dacar_fb_colors_mode && class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)) {
                                    $dacar_fb_colors_mode = \DacarDigital\FacturasBonitas\FB_Plan::can('bonitas.colors_mode');
                                }
                                if (!$dacar_fb_colors_mode && class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)) {
                                    $dacar_fb_colors_mode = \DacarDigital\FacturasBonitas\FB_Plan::can('colors_mode');
                                }
                                if (!$dacar_fb_colors_mode) {
                                    $dacar_fb_colors_mode = 'palette_free';
                                }
                                $dacar_fb_colors_intensity_allowed = $dacar_fb_visual_can('bonitas.colors_intensity')
                                    || !empty($dacar_fb_colors_caps['colors_intensity']);
                                $dacar_fb_colors_background_picker = $dacar_fb_visual_can('bonitas.colors_background_picker')
                                    || !empty($dacar_fb_colors_caps['colors_background_picker'])
                                    || in_array($dacar_fb_colors_mode, ['picker_pro', 'picker_proplus'], true);
                                $dacar_fb_colors_text_picker = !empty($dacar_fb_colors_caps['colors_text_picker']);
                                $dacar_fb_colors = isset($dacar_fb_settings['colors']) && is_array($dacar_fb_settings['colors']) ? $dacar_fb_settings['colors'] : [];
                                $dacar_fb_bg_main = $dacar_fb_colors['bg_main'] ?? \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_WHITE;
                                $dacar_fb_bg_main_raw = $dacar_fb_colors['bg_main_raw'] ?? $dacar_fb_bg_main;
                                $dacar_fb_text_main = $dacar_fb_colors['text_main'] ?? \DacarDigital\FacturasBonitas\FB_Settings::COLOR_TEXT_CARBON;
                                $dacar_fb_bg_intensity = $dacar_fb_colors['bg_intensity'] ?? 'soft';
                                if (!in_array($dacar_fb_bg_intensity, ['soft', 'medium', 'strong'], true)) {
                                    $dacar_fb_bg_intensity = 'soft';
                                }
                                ?>
                                <p class="fb-note"><?php echo esc_html_x('Set the main colors of your invoices.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>

                                <?php if ($dacar_fb_is_free && $dacar_fb_colors_mode === 'palette_free') : ?>
                                    <?php
                                    $dacar_fb_free_bg_options = [
                                        ['label' => _x('White', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_WHITE],
                                        ['label' => _x('Sky blue', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_SKY],
                                    ];
                                    $dacar_fb_allowed_bg = array_column($dacar_fb_free_bg_options, 'value');
                                    if (!in_array($dacar_fb_bg_main_raw, $dacar_fb_allowed_bg, true)) {
                                        $dacar_fb_bg_main_raw = \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_WHITE;
                                    }
                                    ?>
                                    <label class="dacar-fb-admin-field-heading"><?php echo esc_html_x('Base background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></label>
                                    <div class="fb-corp-radio-grid fb-free-color-options dacar-fb-admin-mb-8">
                                        <?php foreach ($dacar_fb_free_bg_options as $dacar_fb_opt) : ?>
                                            <label class="fb-corp-radio-option">
                                                <input type="radio"
                                                       name="dacar_fb_settings[colors][bg_main]"
                                                       value="<?php echo esc_attr($dacar_fb_opt['value']); ?>"
                                                       <?php checked($dacar_fb_bg_main_raw, $dacar_fb_opt['value']); ?>>
                                                <span><?php echo esc_html($dacar_fb_opt['label']); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                
<?php elseif ($dacar_fb_colors_mode === 'palette_basic') : ?>
                                    <?php
                                    $dacar_fb_accent_options = [
                                        ['label' => _x('White', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_WHITE],
                                        ['label' => _x('Salmon', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_SALMON],
                                        ['label' => _x('Green', 'plugin interface', 'dacar-digital-facturas-bonitas'),  'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_GREEN],
                                        ['label' => _x('Sky blue', 'plugin interface', 'dacar-digital-facturas-bonitas'),  'value' => \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_SKY],
                                    ];
                                    $dacar_fb_allowed_accents = array_column($dacar_fb_accent_options, 'value');
                                    if (!in_array($dacar_fb_bg_main_raw, $dacar_fb_allowed_accents, true)) {
                                        $dacar_fb_bg_main_raw = \DacarDigital\FacturasBonitas\FB_Settings::COLOR_BG_WHITE;
                                    }
                                    $dacar_fb_text_main = \DacarDigital\FacturasBonitas\FB_Settings::COLOR_TEXT_CARBON;
                                    ?>
                                    <label class="dacar-fb-admin-field-heading"><?php echo esc_html_x('Base background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></label>
                                    <div class="fb-corp-radio-grid fb-basic-color-options dacar-fb-admin-mb-8">
                                        <?php foreach ($dacar_fb_accent_options as $dacar_fb_opt) : ?>
                                            <label class="fb-corp-radio-option">
                                                <input type="radio"
                                                       name="dacar_fb_settings[colors][bg_main]"
                                                       value="<?php echo esc_attr($dacar_fb_opt['value']); ?>"
                                                       <?php checked($dacar_fb_bg_main_raw, $dacar_fb_opt['value']); ?>>
                                                <span><?php echo esc_html($dacar_fb_opt['label']); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>

                                    <?php if ($dacar_fb_colors_intensity_allowed) : ?>
                                        <label class="dacar-fb-admin-field-heading"><?php echo esc_html_x('Background intensity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></label>
                                        <div class="fb-corp-radio-grid fb-basic-color-options dacar-fb-admin-mb-8">
                                            <?php
                                            $dacar_fb_intensity_options = [
                                                ['label' => _x('Soft (recommended)', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => 'soft'],
                                                ['label' => _x('Medium', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => 'medium'],
                                                ['label' => _x('Strong', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'value' => 'strong'],
                                            ];
                                            ?>
                                            <?php foreach ($dacar_fb_intensity_options as $dacar_fb_opt) : ?>
                                                <label class="fb-corp-radio-option">
                                                    <input type="radio"
                                                           name="dacar_fb_settings[colors][bg_intensity]"
                                                           value="<?php echo esc_attr($dacar_fb_opt['value']); ?>"
                                                           <?php checked($dacar_fb_bg_intensity, $dacar_fb_opt['value']); ?>>
                                                    <span><?php echo esc_html($dacar_fb_opt['label']); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else : ?>
                                        <input type="hidden" name="dacar_fb_settings[colors][bg_intensity]" value="<?php echo esc_attr($dacar_fb_bg_intensity); ?>">
                                    <?php endif; ?>

                                    <p class="fb-note dacar-fb-admin-mt-0"><?php echo esc_html_x('The text is fixed to keep it readable.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <input type="hidden" name="dacar_fb_settings[colors][text_main]" value="<?php echo esc_attr($dacar_fb_text_main); ?>">
                                    <input type="hidden" name="dacar_fb_settings[colors][bg_secondary]" value="<?php echo esc_attr($dacar_fb_bg_main_raw); ?>">
                                <?php else : ?>
                                    <div class="fb-color-picker-stack">
                                        <?php if ($dacar_fb_colors_background_picker) : ?>
                                            <label class="fb-color-picker-field"><?php echo esc_html_x('Primary background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                                                <input type="color" name="dacar_fb_settings[colors][bg_main]" value="<?php echo esc_attr($dacar_fb_bg_main_raw); ?>">
                                            </label>
                                        <?php else : ?>
                                            <input type="hidden" name="dacar_fb_settings[colors][bg_main]" value="<?php echo esc_attr($dacar_fb_bg_main_raw); ?>">
                                        <?php endif; ?>

                                        <?php if ($dacar_fb_colors_text_picker) : ?>
                                            <label class="fb-color-picker-field"><?php echo esc_html_x('Primary text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                                                <input type="color" name="dacar_fb_settings[colors][text_main]" value="<?php echo esc_attr($dacar_fb_text_main); ?>">
                                            </label>
                                        <?php else : ?>
                                            <input type="hidden" name="dacar_fb_settings[colors][text_main]" value="<?php echo esc_attr(\DacarDigital\FacturasBonitas\FB_Settings::COLOR_TEXT_CARBON); ?>">
                                        <?php endif; ?>
                                    </div>
                                    <input type="hidden" name="dacar_fb_settings[colors][bg_intensity]" value="<?php echo esc_attr($dacar_fb_bg_intensity); ?>">
                                    <p class="fb-note dacar-fb-admin-mt-8"><?php echo esc_html_x('Warning: your chosen color may affect document readability. Always check the preview before saving.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <p class="fb-note dacar-fb-admin-mt-4"><?php echo esc_html_x('Text color adjusts automatically to the background.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>

                    <details class="fb-acc">
                        <summary><?php echo esc_html_x('Footer', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                        <div class="fb-acc-body">
                            <div class="fb-card dacar-fb-admin-card-reset">
                                <?php
                                $dacar_fb_footer_defaults = [
                                    'mode' => 'default',
                                    'text' => '',
                                    'url'  => '',
                                ];
                                $dacar_fb_footer = isset($dacar_fb_settings['footer']) && is_array($dacar_fb_settings['footer']) ? $dacar_fb_settings['footer'] : [];
                                $dacar_fb_footer = array_merge($dacar_fb_footer_defaults, $dacar_fb_footer);
                                $dacar_fb_footer_default_text = __('Factura creada con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas');
                                $dacar_fb_footer_text = is_string($dacar_fb_footer['text']) ? $dacar_fb_footer['text'] : '';
                                $dacar_fb_footer_editable = $dacar_fb_visual_can('bonitas.footer_editable');
                                $dacar_fb_footer_maxlength = (int) $dacar_fb_visual_value('bonitas.footer_max_chars', $dacar_fb_footer_editable ? 160 : 0);
                                if ($dacar_fb_footer_editable && $dacar_fb_footer_maxlength <= 0) {
                                    $dacar_fb_footer_maxlength = 160;
                                }
                                $dacar_fb_footer_text_value = $dacar_fb_footer_text !== '' ? $dacar_fb_footer_text : $dacar_fb_footer_default_text;
                                ?>

                                <?php if (!$dacar_fb_footer_editable) : ?>
                                    <label class="fb-footer-text-field">
                                        <span><?php echo esc_html_x('Footer text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <textarea class="fb-input fb-bonitas-textarea" rows="2" disabled readonly><?php echo esc_textarea($dacar_fb_footer_default_text); ?></textarea>
                                        <input type="hidden" name="dacar_fb_settings[footer][text]" value="<?php echo esc_attr($dacar_fb_footer_default_text); ?>">
                                    </label>
                                <?php else : ?>
                                    <input type="hidden" name="dacar_fb_settings[footer][mode]" value="custom">
                                    <label class="fb-footer-text-field">
                                        <span><?php echo esc_html_x('Footer text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <textarea name="dacar_fb_settings[footer][text]" class="fb-input fb-bonitas-textarea" rows="2" maxlength="<?php echo (int) $dacar_fb_footer_maxlength; ?>"><?php echo esc_textarea($dacar_fb_footer_text_value); ?></textarea>
                                        <span class="fb-note fb-footer-text-field__note"><?php
                                        /* translators: %d: maximum number of footer characters. */
                                        printf(esc_html_x('Maximum %d characters and 2 lines.', 'plugin interface', 'dacar-digital-facturas-bonitas'), (int) $dacar_fb_footer_maxlength);
                                        ?></span>
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                    <details class="fb-acc">
                        <summary><?php echo esc_html_x('Watermark', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                        <div class="fb-acc-body">
                            <div class="fb-card dacar-fb-admin-card-reset">
                                <?php if ($dacar_fb_can_corporate_background) : ?>
                                    <p class="fb-note dacar-fb-admin-margin-0-0-8"><?php echo esc_html_x('Corporate backgrounds and watermarks cannot be enabled together. Enabling one disables the other.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                <?php endif; ?>
                                <?php
                                $dacar_fb_wm_defaults = [
                                    'enabled' => false,
                                    'type'    => 'none',
                                    'mode'    => 'standard',
                                    'text'    => '',
                                    'opacity' => 0.08,
                                    'size'    => 48,
                                    'angle'   => -30,
                                    'image'   => ['id' => 0, 'url' => ''],
                                ];
                                $dacar_fb_watermark = isset($dacar_fb_settings['watermark']) && is_array($dacar_fb_settings['watermark']) ? $dacar_fb_settings['watermark'] : [];
                                $dacar_fb_watermark = array_replace_recursive($dacar_fb_wm_defaults, $dacar_fb_watermark);
                                $dacar_fb_wm_text = $dacar_fb_watermark['text'] ?? '';
                                $dacar_fb_can_watermark_image = $dacar_fb_visual_can('bonitas.watermark_image');
                                $dacar_fb_can_watermark_premium_mode = $dacar_fb_visual_can('bonitas.watermark_premium_mode');
                                ?>

                                <?php if (!$dacar_fb_can_watermark_image) : ?>
                                    <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="1">
                                    <input type="hidden" name="dacar_fb_settings[watermark][type]" value="text">
                                    <input type="hidden" name="dacar_fb_settings[watermark][image][id]" value="0">
                                    <input type="hidden" name="dacar_fb_settings[watermark][image][url]" value="">
                                    <div class="dacar-fb-admin-mt-8">
                                        <label class="dacar-fb-admin-field-stack">
                                            <span><?php echo esc_html_x('Watermark text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <input type="text" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($dacar_fb_wm_text); ?>" class="fb-input fb-bonitas-text-input" maxlength="20">
                                        </label>
                                    </div>
                                <?php elseif (!$dacar_fb_can_watermark_premium_mode) : ?>
                                    <?php
                                    $dacar_fb_wm_enabled = !empty($dacar_fb_watermark['enabled']);
                                    $dacar_fb_wm_type = is_string($dacar_fb_watermark['type'] ?? '') ? $dacar_fb_watermark['type'] : 'text';
                                    if (!in_array($dacar_fb_wm_type, ['text', 'image'], true)) {
                                        $dacar_fb_wm_type = 'text';
                                    }
                                    $dacar_fb_wm_image_id = isset($dacar_fb_watermark['image']['id']) ? absint($dacar_fb_watermark['image']['id']) : 0;
                                    $dacar_fb_wm_image_url = isset($dacar_fb_watermark['image']['url']) && is_string($dacar_fb_watermark['image']['url']) ? $dacar_fb_watermark['image']['url'] : '';
                                    $dacar_fb_wm_opacity = isset($dacar_fb_watermark['opacity']) ? (float) $dacar_fb_watermark['opacity'] : 0.08;
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = $dacar_fb_wm_opacity / 100;
                                    }
                                    if ($dacar_fb_wm_opacity < 0) {
                                        $dacar_fb_wm_opacity = 0;
                                    }
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = 1;
                                    }
                                    $dacar_fb_wm_opacity_percent = (int) round($dacar_fb_wm_opacity * 100);
                                    ?>
                                    <div data-fb-wm>
                                        <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="0">
                                        <label class="fb-bonitas-radio-line dacar-fb-admin-mt-6">
                                            <input type="checkbox" name="dacar_fb_settings[watermark][enabled]" value="1" <?php checked($dacar_fb_wm_enabled); ?>>
                                            <span><?php echo esc_html_x('Enable watermark', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </label>

                                        <div class="fb-bonitas-radio-stack dacar-fb-admin-mt-10<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-type>
                                            <label class="fb-bonitas-radio-line">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="text" <?php checked('text', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                            <label class="fb-bonitas-radio-line">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="image" <?php checked('image', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-8<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'text') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-text>
                                            <label class="dacar-fb-admin-field-stack">
                                                <span><?php echo esc_html_x('Watermark text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                <input type="text" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($dacar_fb_wm_text); ?>" class="fb-input fb-bonitas-text-input" maxlength="20">
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-10<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-image>
                                            <input type="hidden" id="fb-wm-id" name="dacar_fb_settings[watermark][image][id]" value="<?php echo esc_attr($dacar_fb_wm_image_id); ?>">
                                            <input type="hidden" id="fb-wm-url" name="dacar_fb_settings[watermark][image][url]" value="<?php echo esc_attr($dacar_fb_wm_image_url); ?>">

                                            <div class="fb-logo-actions fb-watermark-actions dacar-fb-admin-mt-6">
                                                <button type="button" class="button fb-upload-wm fb-bonitas-action-button fb-bonitas-action-button--primary"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php echo esc_html_x('Select image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <button type="button" class="button fb-remove-wm fb-bonitas-action-button fb-bonitas-action-button--secondary"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php echo esc_html_x('Remove image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <img id="fb-wm-preview" class="dacar-fb-admin-image-preview<?php echo esc_attr($dacar_fb_wm_image_url ? '' : ' dacar-fb-is-hidden'); ?>" src="<?php echo esc_url($dacar_fb_wm_image_url); ?>">
                                            </div>
                                            <?php $dacar_fb_render_asset_status('watermark_image', is_array($dacar_fb_watermark['image'] ?? null) ? $dacar_fb_watermark['image'] : [], $dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image'); ?>
                                        </div>

                                        <div class="dacar-fb-admin-mt-12<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-opacity>
                                            <label class="fb-opacity-control">
                                                <span class="fb-opacity-control__head">
                                                    <span><?php echo esc_html_x('Opacity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                    <strong><span data-fb-opacity-value><?php echo esc_html($dacar_fb_wm_opacity_percent); ?></span>%</strong>
                                                </span>
                                                <input class="fb-opacity-control__range" type="range" name="dacar_fb_settings[watermark][opacity]" min="0" max="100" step="1" value="<?php echo esc_attr($dacar_fb_wm_opacity_percent); ?>" data-fb-opacity-range>
                                                <span class="fb-opacity-control__scale" aria-hidden="true">
                                                    <span>0</span>
                                                    <span>100</span>
                                                </span>
                                                <span class="fb-note fb-opacity-control__note"><?php echo esc_html_x('Recommended: 5-20. High values may affect readability.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>
                                    </div>
                                <?php elseif (!$dacar_fb_can_corporate_background) : ?>
                                    <?php
                                    $dacar_fb_wm_enabled = !empty($dacar_fb_watermark['enabled']);
                                    $dacar_fb_wm_type = is_string($dacar_fb_watermark['type'] ?? '') ? $dacar_fb_watermark['type'] : 'text';
                                    if (!in_array($dacar_fb_wm_type, ['text', 'image'], true)) {
                                        $dacar_fb_wm_type = 'text';
                                    }
                                    $dacar_fb_wm_image_id = isset($dacar_fb_watermark['image']['id']) ? absint($dacar_fb_watermark['image']['id']) : 0;
                                    $dacar_fb_wm_image_url = isset($dacar_fb_watermark['image']['url']) && is_string($dacar_fb_watermark['image']['url']) ? $dacar_fb_watermark['image']['url'] : '';
                                    $dacar_fb_wm_opacity = isset($dacar_fb_watermark['opacity']) ? (float) $dacar_fb_watermark['opacity'] : 0.08;
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = $dacar_fb_wm_opacity / 100;
                                    }
                                    if ($dacar_fb_wm_opacity < 0) {
                                        $dacar_fb_wm_opacity = 0;
                                    }
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = 1;
                                    }
                                    $dacar_fb_wm_opacity_percent = (int) round($dacar_fb_wm_opacity * 100);
                                    $dacar_fb_wm_mode = is_string($dacar_fb_watermark['mode'] ?? '') ? $dacar_fb_watermark['mode'] : 'standard';
                                    if ($dacar_fb_wm_mode === 'page') {
                                        $dacar_fb_wm_mode = 'standard';
                                    } elseif ($dacar_fb_wm_mode === 'products') {
                                        $dacar_fb_wm_mode = 'premium';
                                    }
                                    if (!in_array($dacar_fb_wm_mode, ['standard', 'premium'], true)) {
                                        $dacar_fb_wm_mode = 'standard';
                                    }
?>
                                    <div data-fb-wm>
                                        <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="0">
                                        <label class="fb-bonitas-radio-line dacar-fb-admin-mt-6">
                                            <input type="checkbox" name="dacar_fb_settings[watermark][enabled]" value="1" <?php checked($dacar_fb_wm_enabled); ?>>
                                            <span><?php echo esc_html_x('Enable watermark', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </label>

                                        <div class="fb-bonitas-radio-stack dacar-fb-admin-mt-10<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-type>
                                            <label class="fb-bonitas-radio-line">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="text" <?php checked('text', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                            <label class="fb-bonitas-radio-line">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="image" <?php checked('image', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-8<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'text') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-text>
                                            <label class="dacar-fb-admin-field-stack">
                                                <span><?php echo esc_html_x('Watermark text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                <input type="text" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($dacar_fb_wm_text); ?>" class="fb-input fb-bonitas-text-input" maxlength="20">
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-10<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-image>
                                            <input type="hidden" id="fb-wm-id" name="dacar_fb_settings[watermark][image][id]" value="<?php echo esc_attr($dacar_fb_wm_image_id); ?>">
                                            <input type="hidden" id="fb-wm-url" name="dacar_fb_settings[watermark][image][url]" value="<?php echo esc_attr($dacar_fb_wm_image_url); ?>">

                                            <div class="fb-logo-actions fb-watermark-actions dacar-fb-admin-mt-6">
                                                <button type="button" class="button fb-upload-wm fb-bonitas-action-button fb-bonitas-action-button--primary"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php echo esc_html_x('Select image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <button type="button" class="button fb-remove-wm fb-bonitas-action-button fb-bonitas-action-button--secondary"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php echo esc_html_x('Remove image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <img id="fb-wm-preview" class="dacar-fb-admin-image-preview<?php echo esc_attr($dacar_fb_wm_image_url ? '' : ' dacar-fb-is-hidden'); ?>" src="<?php echo esc_url($dacar_fb_wm_image_url); ?>">
                                            </div>
                                            <?php $dacar_fb_render_asset_status('watermark_image', is_array($dacar_fb_watermark['image'] ?? null) ? $dacar_fb_watermark['image'] : [], $dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image'); ?>
                                        </div>

                                        <?php if ($dacar_fb_can_watermark_premium_mode) : ?>
                                            <div class="dacar-fb-admin-mt-8<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-mode>
                                                <label class="dacar-fb-admin-field-stack">
                                                    <span><?php echo esc_html_x('Watermark mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                    <span class="fb-bonitas-select-wrap">
                                                        <select name="dacar_fb_settings[watermark][mode]" class="fb-input fb-bonitas-select-control">
                                                            <option value="standard" <?php selected($dacar_fb_wm_mode, 'standard'); ?>><?php echo esc_html_x('Standard', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                            <option value="premium" <?php selected($dacar_fb_wm_mode, 'premium'); ?>><?php echo esc_html_x('Premium', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                        </select>
                                                    </span>
                                                </label>
                                            </div>
                                        <?php endif; ?>

                                        <div class="dacar-fb-admin-mt-12<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-opacity>
                                            <label class="fb-opacity-control">
                                                <span class="fb-opacity-control__head">
                                                    <span><?php echo esc_html_x('Opacity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                    <strong><span data-fb-opacity-value><?php echo esc_html($dacar_fb_wm_opacity_percent); ?></span>%</strong>
                                                </span>
                                                <input class="fb-opacity-control__range" type="range" name="dacar_fb_settings[watermark][opacity]" min="0" max="100" step="1" value="<?php echo esc_attr($dacar_fb_wm_opacity_percent); ?>" data-fb-opacity-range>
                                                <span class="fb-opacity-control__scale" aria-hidden="true">
                                                    <span>0</span>
                                                    <span>100</span>
                                                </span>
                                                <span class="fb-note fb-opacity-control__note"><?php echo esc_html_x('Recommended: 5-20. High values may affect readability.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>
                                    </div>
                                <?php else : ?>
                                    <?php
                                    $dacar_fb_wm_enabled = !empty($dacar_fb_watermark['enabled']);
                                    $dacar_fb_wm_type = is_string($dacar_fb_watermark['type'] ?? '') ? $dacar_fb_watermark['type'] : 'image';
                                    if (!in_array($dacar_fb_wm_type, ['text', 'image'], true)) {
                                        $dacar_fb_wm_type = 'image';
                                    }
                                    $dacar_fb_wm_image_id = isset($dacar_fb_watermark['image']['id']) ? absint($dacar_fb_watermark['image']['id']) : 0;
                                    $dacar_fb_wm_image_url = isset($dacar_fb_watermark['image']['url']) && is_string($dacar_fb_watermark['image']['url']) ? $dacar_fb_watermark['image']['url'] : '';
                                    $dacar_fb_wm_opacity = isset($dacar_fb_watermark['opacity']) ? (float) $dacar_fb_watermark['opacity'] : 0.08;
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = $dacar_fb_wm_opacity / 100;
                                    }
                                    if ($dacar_fb_wm_opacity < 0) {
                                        $dacar_fb_wm_opacity = 0;
                                    }
                                    if ($dacar_fb_wm_opacity > 1) {
                                        $dacar_fb_wm_opacity = 1;
                                    }
                                    $dacar_fb_wm_opacity_percent = (int) round($dacar_fb_wm_opacity * 100);
                                    $dacar_fb_wm_mode = is_string($dacar_fb_watermark['mode'] ?? '') ? $dacar_fb_watermark['mode'] : 'standard';
                                    if ($dacar_fb_wm_mode === 'page') {
                                        $dacar_fb_wm_mode = 'standard';
                                    } elseif ($dacar_fb_wm_mode === 'products') {
                                        $dacar_fb_wm_mode = 'premium';
                                    }
                                    if (!in_array($dacar_fb_wm_mode, ['standard', 'premium'], true)) {
                                        $dacar_fb_wm_mode = 'standard';
                                    }
                                    ?>
                                    <div data-fb-wm>
                                        <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="0">
                                        <label class="dacar-fb-admin-inline-center dacar-fb-admin-mt-6">
                                            <input type="checkbox" name="dacar_fb_settings[watermark][enabled]" value="1" <?php checked($dacar_fb_wm_enabled); ?>>
                                            <span><?php echo esc_html_x('Enable watermark', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </label>

                                        <div class="fb-bonitas-radio-stack dacar-fb-admin-mt-10<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-type>
                                            <label class="dacar-fb-admin-inline-center">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="text" <?php checked('text', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                            <label class="dacar-fb-admin-inline-center">
                                                <input type="radio" name="dacar_fb_settings[watermark][type]" value="image" <?php checked('image', $dacar_fb_wm_type); ?>>
                                                <span><?php echo esc_html_x('Image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-8<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'text') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-text>
                                            <label class="dacar-fb-admin-field-stack">
                                                <span><?php echo esc_html_x('Watermark text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                <input type="text" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($dacar_fb_wm_text); ?>" class="fb-input" maxlength="20">
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-10<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-mode>
                                            <label class="dacar-fb-admin-field-stack">
                                                <span><?php echo esc_html_x('Mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                <span class="fb-bonitas-select-wrap">
                                                    <select name="dacar_fb_settings[watermark][mode]" class="fb-input fb-bonitas-select-control">
                                                        <option value="standard" <?php selected($dacar_fb_wm_mode, 'standard'); ?>><?php echo esc_html_x('Standard', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                        <option value="premium" <?php selected($dacar_fb_wm_mode, 'premium'); ?>><?php echo esc_html_x('Premium', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                                                    </select>
                                                </span>
                                            </label>
                                        </div>

                                        <div class="dacar-fb-admin-mt-10<?php echo esc_attr(($dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image') ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-image>
                                            <input type="hidden" id="fb-wm-id" name="dacar_fb_settings[watermark][image][id]" value="<?php echo esc_attr($dacar_fb_wm_image_id); ?>">
                                            <input type="hidden" id="fb-wm-url" name="dacar_fb_settings[watermark][image][url]" value="<?php echo esc_attr($dacar_fb_wm_image_url); ?>">

                                            <div class="fb-logo-actions fb-watermark-actions dacar-fb-admin-mt-6">
                                                <button type="button" class="button fb-upload-wm fb-bonitas-action-button fb-bonitas-action-button--primary"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php echo esc_html_x('Select image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <button type="button" class="button fb-remove-wm fb-bonitas-action-button fb-bonitas-action-button--secondary"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php echo esc_html_x('Remove image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                                <img id="fb-wm-preview" class="dacar-fb-admin-image-preview<?php echo esc_attr($dacar_fb_wm_image_url ? '' : ' dacar-fb-is-hidden'); ?>" src="<?php echo esc_url($dacar_fb_wm_image_url); ?>">
                                            </div>
                                            <?php $dacar_fb_render_asset_status('watermark_image', is_array($dacar_fb_watermark['image'] ?? null) ? $dacar_fb_watermark['image'] : [], $dacar_fb_wm_enabled && $dacar_fb_wm_type === 'image'); ?>

                                        </div>

                                        <div class="dacar-fb-admin-mt-12<?php echo esc_attr($dacar_fb_wm_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-wm-opacity>
                                            <label class="fb-opacity-control">
                                                <span class="fb-opacity-control__head">
                                                    <span><?php echo esc_html_x('Opacity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                    <strong><span data-fb-opacity-value><?php echo esc_html($dacar_fb_wm_opacity_percent); ?></span>%</strong>
                                                </span>
                                                <input class="fb-opacity-control__range" type="range" name="dacar_fb_settings[watermark][opacity]" min="0" max="100" step="1" value="<?php echo esc_attr($dacar_fb_wm_opacity_percent); ?>" data-fb-opacity-range>
                                                <span class="fb-opacity-control__scale" aria-hidden="true">
                                                    <span>0</span>
                                                    <span>100</span>
                                                </span>
                                                <span class="fb-note fb-opacity-control__note"><?php echo esc_html_x('Recommended: 5-20. High values may affect readability.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                    <?php if ($dacar_fb_can_corporate_background) : ?>
                        <details class="fb-acc">
                            <summary><?php echo esc_html_x('Corporate background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></summary>
                            <div class="fb-acc-body">
                                <div class="fb-card dacar-fb-admin-card-reset">
                                    <?php
                                    $dacar_fb_corp_enabled = !empty($dacar_fb_settings['corporate_bg_enabled']);
                                    $dacar_fb_corp_image = isset($dacar_fb_settings['corporate_bg_image']) && is_array($dacar_fb_settings['corporate_bg_image'])
                                        ? $dacar_fb_settings['corporate_bg_image']
                                        : [];
                                    $dacar_fb_corp_image_id = isset($dacar_fb_corp_image['id']) ? absint($dacar_fb_corp_image['id']) : 0;
                                    $dacar_fb_corp_image_url = isset($dacar_fb_corp_image['url']) && is_string($dacar_fb_corp_image['url']) ? $dacar_fb_corp_image['url'] : '';
                                    $dacar_fb_corp_opacity = isset($dacar_fb_settings['corporate_bg_opacity']) ? (int) $dacar_fb_settings['corporate_bg_opacity'] : 10;
                                    if ($dacar_fb_corp_opacity < 0) {
                                        $dacar_fb_corp_opacity = 0;
                                    }
                                    if ($dacar_fb_corp_opacity > 100) {
                                        $dacar_fb_corp_opacity = 100;
                                    }
                                    $dacar_fb_corp_mode = isset($dacar_fb_settings['corporate_bg_mode']) && is_string($dacar_fb_settings['corporate_bg_mode'])
                                        ? sanitize_key($dacar_fb_settings['corporate_bg_mode'])
                                        : 'safe';
                                    if (!in_array($dacar_fb_corp_mode, ['safe', 'impact'], true)) {
                                        $dacar_fb_corp_mode = 'safe';
                                    }
                                    $dacar_fb_corp_text_color = isset($dacar_fb_settings['corporate_bg_text_color']) && is_string($dacar_fb_settings['corporate_bg_text_color'])
                                        ? sanitize_key($dacar_fb_settings['corporate_bg_text_color'])
                                        : 'white';
                                    if (!in_array($dacar_fb_corp_text_color, ['white', 'black'], true)) {
                                        $dacar_fb_corp_text_color = 'white';
                                    }
                                    ?>
                                    <p class="fb-note dacar-fb-admin-margin-zero"><?php echo esc_html_x('Add a full-page corporate background to your invoice.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                                    <div class="dacar-fb-admin-mt-10">
                                        <label class="dacar-fb-admin-inline-center">
                                            <input type="hidden" name="dacar_fb_settings[corporate_bg_enabled]" value="0">
                                            <input type="checkbox" name="dacar_fb_settings[corporate_bg_enabled]" value="1" <?php checked($dacar_fb_corp_enabled); ?>>
                                            <span><?php echo esc_html_x('Enable corporate background', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </label>
                                    </div>
                                    <div class="dacar-fb-admin-mt-10<?php echo esc_attr($dacar_fb_corp_enabled ? '' : ' dacar-fb-is-hidden'); ?>" data-fb-corporate-bg>
                                        <input type="hidden" id="fb-corp-bg-id" name="dacar_fb_settings[corporate_bg_image][id]" value="<?php echo esc_attr($dacar_fb_corp_image_id); ?>">
                                        <input type="hidden" id="fb-corp-bg-url" name="dacar_fb_settings[corporate_bg_image][url]" value="<?php echo esc_attr($dacar_fb_corp_image_url); ?>">
                                        <div class="fb-logo-actions fb-watermark-actions dacar-fb-admin-mt-6">
                                            <button type="button" class="button fb-upload-corp-bg fb-bonitas-action-button fb-bonitas-action-button--primary"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php echo esc_html_x('Select image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                            <button type="button" class="button fb-remove-corp-bg fb-bonitas-action-button fb-bonitas-action-button--secondary"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span><?php echo esc_html_x('Remove image', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                            <img id="fb-corp-bg-preview" class="dacar-fb-admin-image-preview<?php echo esc_attr($dacar_fb_corp_image_url ? '' : ' dacar-fb-is-hidden'); ?>" src="<?php echo esc_url($dacar_fb_corp_image_url); ?>">
                                        </div>
                                        <?php $dacar_fb_render_asset_status('corporate_background', $dacar_fb_corp_image, $dacar_fb_corp_enabled); ?>
                                        <div class="dacar-fb-admin-mt-12">
                                            <span class="dacar-fb-admin-block-mb-6"><?php echo esc_html_x('Reading mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <div class="fb-corp-radio-grid">
                                                <label class="fb-corp-radio-option">
                                                    <input type="radio" name="dacar_fb_settings[corporate_bg_mode]" value="safe" <?php checked($dacar_fb_corp_mode, 'safe'); ?>>
                                                    <span><?php echo esc_html_x('Safe mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                </label>
                                                <label class="fb-corp-radio-option">
                                                    <input type="radio" name="dacar_fb_settings[corporate_bg_mode]" value="impact" <?php checked($dacar_fb_corp_mode, 'impact'); ?>>
                                                    <span><?php echo esc_html_x('Impact mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                </label>
                                            </div>
                                        </div>
                                        <div class="dacar-fb-admin-mt-12">
                                            <span class="dacar-fb-admin-block-mb-6"><?php echo esc_html_x('Text color in Impact mode', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            <div class="fb-corp-radio-grid">
                                                <label class="fb-corp-radio-option">
                                                    <input type="radio" name="dacar_fb_settings[corporate_bg_text_color]" value="white" <?php checked($dacar_fb_corp_text_color, 'white'); ?>>
                                                    <span><?php echo esc_html_x('White text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                </label>
                                                <label class="fb-corp-radio-option">
                                                    <input type="radio" name="dacar_fb_settings[corporate_bg_text_color]" value="black" <?php checked($dacar_fb_corp_text_color, 'black'); ?>>
                                                    <span><?php echo esc_html_x('Black text', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                </label>
                                            </div>
                                        </div>
                                        <div class="dacar-fb-admin-mt-12">
                                            <label class="fb-opacity-control">
                                                <span class="fb-opacity-control__head">
                                                    <span><?php echo esc_html_x('Opacity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                                    <strong><span data-fb-opacity-value><?php echo esc_html($dacar_fb_corp_opacity); ?></span>%</strong>
                                                </span>
                                                <input class="fb-opacity-control__range" type="range" name="dacar_fb_settings[corporate_bg_opacity]" min="0" max="100" step="1" value="<?php echo esc_attr($dacar_fb_corp_opacity); ?>" data-fb-corp-opacity data-fb-opacity-range>
                                                <span class="fb-opacity-control__scale" aria-hidden="true">
                                                    <span>0</span>
                                                    <span>100</span>
                                                </span>
                                                <span class="fb-note fb-opacity-control__note"><?php echo esc_html_x('Low values (5-15) are recommended.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </details>
                    <?php endif; ?>

                </div>

                <div class="fb-col">
                    <?php if (!empty($preview_error)) : ?>
                        <div class="notice notice-error dacar-fb-admin-mt-0"><p><?php echo esc_html($preview_error); ?></p></div>
                    <?php endif; ?>

                    <div class="fb-form dacar-fb-admin-mt-0">
	                        <div class="fb-card">
	                            <h2><?php echo esc_html_x('Design', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
	                            <?php
	                            $dacar_fb_sync_status = isset($fb_visual_bootstrap['status']) ? sanitize_key((string) $fb_visual_bootstrap['status']) : 'unknown_offline';
	                            $dacar_fb_preview_document_type = !empty($dacar_fb_settings['document']['courtesy_enabled']) ? 'courtesy' : 'simplified';
	                            ?>
	                            <div class="fb-design-toolbar">
	                                <div class="fb-design-actions-card">
                                    <div class="fb-design-actions-card__row">
                                        <button type="button" class="button button-secondary fb-design-actions-card__preview" data-fb-visual-preview-all-trigger data-fb-preview-document-type-default="<?php echo esc_attr($dacar_fb_preview_document_type); ?>"><?php echo esc_html_x('Update preview', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                        <span class="fb-visual-sync__actions fb-design-actions-card__secondary">
                                            <button type="button" class="button button-secondary button-small" data-fb-visual-local-save hidden><?php echo esc_html_x('Save draft', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                            <button type="button" class="button button-secondary button-small" data-fb-visual-adopt-remote hidden><?php echo esc_html_x('Discard draft', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                                        </span>
                                        <button type="submit" class="button button-primary fb-dacar-primary-button fb-design-toolbar__save" form="fb-settings-form" data-fb-visual-save-trigger>
                                            <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                                            <span><?php echo esc_html_x('Save design', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                        </button>
                                    </div>
	                                    <div class="fb-visual-sync fb-visual-sync--inline"
	                                         data-fb-visual-sync-status
	                                         data-fb-visual-sync-state="<?php echo esc_attr($dacar_fb_sync_status); ?>"
	                                         data-fb-visual-config-hash="<?php echo esc_attr((string) ($fb_visual_bootstrap['config_hash'] ?? '')); ?>"
	                                         data-fb-visual-config-ref="<?php echo esc_attr((string) ($fb_visual_bootstrap['visual_config_ref'] ?? '')); ?>"
	                                         data-fb-visual-draft-base="<?php echo esc_attr((string) ($dacar_fb_visual_draft['base_config_hash'] ?? '')); ?>"
	                                         data-fb-visual-has-draft="<?php echo $dacar_fb_visual_draft !== [] ? '1' : '0'; ?>"
	                                         data-fb-visual-draft-origin="<?php echo esc_attr((string) ($dacar_fb_visual_draft['origin'] ?? '')); ?>"
	                                         data-fb-visual-sync-tier="<?php echo esc_attr($dacar_fb_tier); ?>"
	                                         <?php echo $dacar_fb_is_free ? 'hidden' : ''; ?>>
	                                        <span class="fb-visual-sync__message" data-fb-visual-sync-message aria-live="polite"></span>
	                                    </div>
	                                </div>
                            </div>
                            <?php if ($preview_is_free && !empty($preview_html)) : ?>
                                <?php
                                $dacar_fb_preview_paper_class = 'fb-preview-paper';
                                if (
                                    is_string($preview_html)
                                    && (
                                        strpos($preview_html, 'fb-bonitas-free-dompdf-preview-geometry') !== false
                                        || strpos($preview_html, 'data-fb-template="minimal-free-v3"') !== false
                                        || strpos($preview_html, "data-fb-template='minimal-free-v3'") !== false
                                    )
                                ) {
                                    $dacar_fb_preview_paper_class .= ' fb-preview-paper--free-dompdf';
                                }
                                ?>
                                <div class="fb-iframe-wrap">
                                    <div class="fb-preview-paper-wrap">
                                        <div class="<?php echo esc_attr($dacar_fb_preview_paper_class); ?>">
                                            <iframe sandbox="allow-same-origin" srcdoc="<?php echo esc_attr($preview_html); ?>"></iframe>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php if (!$preview_is_free) : ?>
                                <div class="fb-remote-preview" data-fb-preview-remote>
                                    <div class="fb-remote-preview__status" data-fb-preview-remote-status>
                                        <?php echo esc_html_x('Update the preview to see the selected design.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                                    </div>
                                    <div class="fb-remote-preview__paper" data-fb-preview-remote-paper hidden>
                                        <img class="fb-remote-preview__image" data-fb-preview-remote-image alt="<?php echo esc_attr_x('Design preview', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
                                    </div>
                                </div>
                            <?php endif; ?>
                            <p class="fb-note fb-invoice-legibility-note"><?php echo esc_html_x('Invoices must be legible. Check that colours, images and watermarks allow all information to be read clearly. Consult your tax adviser about the requirements applicable in your country.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p class="fb-note fb-invoice-data-fit-note"><?php echo esc_html_x('Check that the issuer and recipient details are fully visible. Use abbreviations if necessary to fit the available space.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </form>
        <form method="post" id="fb-preview-form" class="dacar-fb-is-hidden">
            <?php wp_nonce_field('dacar_fb_preview_action', 'dacar_fb_preview_nonce'); ?>
        </form>
    </div>
    <?php endif; ?>

    <div id="fb-template-modal" class="fb-template-modal" aria-hidden="true">
        <div class="fb-template-modal__overlay" data-fb-template-close></div>
        <div class="fb-template-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="fb-template-modal-title">
            <button type="button" class="fb-template-modal__close" data-fb-template-close aria-label="<?php echo esc_attr_x('Close', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">X</button>
            <div class="fb-template-modal__header">
                <h2 id="fb-template-modal-title"></h2>
                <div class="fb-template-modal__badges">
                        <span class="fb-template-badge fb-template-badge--active" data-fb-template-active><?php echo esc_html($dacar_fb_visual_is_free ? _x('ACTIVE', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('SELECTED', 'plugin interface', 'dacar-digital-facturas-bonitas')); ?></span>
                    <span class="fb-template-badge fb-template-badge--locked" data-fb-template-locked><?php echo esc_html_x('LOCKED', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                </div>
            </div>
            <div class="fb-template-modal__body">
                <div class="fb-template-modal__preview-card">
                    <img src="" alt="" class="fb-template-modal__image" data-fb-template-image>
                </div>
            </div>
            <div class="fb-template-modal__footer">
                <button type="button" class="button button-primary" data-fb-template-activate><?php echo esc_html_x('Activate', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                <span class="fb-template-modal__locked-msg" data-fb-template-locked-msg></span>
            </div>
        </div>
    </div>
</div>
