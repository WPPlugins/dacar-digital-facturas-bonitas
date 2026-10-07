<?php
if ( ! defined('ABSPATH') ) exit;

?>
<div class="wrap fb-wrap">

    <h1 class="fb-title"><?php esc_html_e('Facturas Bonitas - Settings', 'dacar-digital-facturas-bonitas'); ?></h1>
    <p class="fb-subtitle"><?php esc_html_e('Configure the appearance and Free document types integrated with WooCommerce.', 'dacar-digital-facturas-bonitas'); ?></p>

    <?php
    $tab_general            = 'general';
    $tab_facturas           = 'facturas';
    $tab_documento_cortesia = 'documento-cortesia';
    $tab_plantillas         = 'plantillas';
    $tab_bonitas            = 'bonitas';
    $dacar_demo_url         = 'https://dacardigital.com/demo-facturas-bonitas/';
    $active_tab   = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : $tab_general;
    ?>

    <h2 class="nav-tab-wrapper dacar-fb-admin-mt-16">
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_general)); ?>" class="nav-tab <?php echo ($active_tab === $tab_general || $active_tab === '') ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('General', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_facturas)); ?>" class="nav-tab <?php echo ($active_tab === $tab_facturas) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Invoices', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_documento_cortesia)); ?>" class="nav-tab <?php echo ($active_tab === $tab_documento_cortesia) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Courtesy receipt', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_plantillas)); ?>" class="nav-tab <?php echo ($active_tab === $tab_plantillas) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Templates', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_bonitas)); ?>" class="nav-tab <?php echo ($active_tab === $tab_bonitas) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Bonitas', 'dacar-digital-facturas-bonitas'); ?></a>
        <?php if (is_array($support_admin_tab)) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $support_admin_tab['slug'])); ?>" class="nav-tab <?php echo ($active_tab === $support_admin_tab['slug']) ? 'nav-tab-active' : ''; ?>"><?php echo esc_html($support_admin_tab['title']); ?></a>
        <?php endif; ?>
    </h2>

    <?php if ($active_tab === $tab_general || $active_tab === '') : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-general.php'; ?>
    <?php elseif ($active_tab === $tab_facturas) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-facturas.php'; ?>
    <?php elseif ($active_tab === $tab_documento_cortesia) : ?>
        <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/tab-documento-cortesia.php'; ?>
<?php elseif ($active_tab === $tab_plantillas) : ?>
        <?php
        $templates = \DacarDigital\FacturasBonitas\FB_Templates::get_templates('plantillas', 'free');
        $template = $templates['minimal-free-v3'] ?? [];
        ?>
        <div class="fb-layout">
            <div class="fb-card fb-templates-card">
                <h2><?php esc_html_e('Free template', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('This edition uses only the Minimal Free template.', 'dacar-digital-facturas-bonitas'); ?></p>
                <div class="fb-template-stage">
                    <div class="fb-template-grid">
                        <div class="fb-template-card selected">
                            <?php if (!empty($template['preview'])) : ?>
                                <img src="<?php echo esc_url($template['preview']); ?>" class="fb-template-img" alt="<?php esc_attr_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?>">
                            <?php endif; ?>
                            <span class="fb-template-name"><?php esc_html_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="fb-card">
                <h2><?php esc_html_e('Discover Facturas Bonitas Premium', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('Visit the demo to see how your invoices could look with the Premium design options.', 'dacar-digital-facturas-bonitas'); ?></p>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_demo_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open the demo', 'dacar-digital-facturas-bonitas'); ?></a>
            </div>
        </div>
    <?php elseif (is_array($support_admin_tab) && $active_tab === $support_admin_tab['slug']) : ?>
        <?php if ('' !== $support_admin_html) : ?>
            <?php echo $support_admin_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted provider fragment. ?>
        <?php else : ?>
            <div class="notice notice-error"><p><?php esc_html_e('The license status could not be loaded.', 'dacar-digital-facturas-bonitas'); ?></p></div>
        <?php endif; ?>
    <?php else : ?>
        <?php if (!empty($visual_selection['hard_block'])) : ?>
            <div class="fb-layout" data-fb-visual-hard-block="1">
                <div class="fb-card">
                    <h2><?php esc_html_e('Design temporarily unavailable', 'dacar-digital-facturas-bonitas'); ?></h2>
                    <p class="fb-note"><?php esc_html_e('Security validation prevents editing or previewing the design in this request. Saved settings remain unchanged.', 'dacar-digital-facturas-bonitas'); ?></p>
                    <div class="fb-preview-paper-wrap" data-fb-preview-container aria-live="polite"></div>
                </div>
            </div>
        <?php elseif (is_array($visual_admin) && 'premium_visual' === ($visual_admin['provider_id'] ?? '') && isset($visual_admin['html'])) : ?>
            <?php echo $visual_admin['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted provider fragment. ?>
        <?php else : ?>
        <?php
        $branding = isset($settings['branding']) && is_array($settings['branding']) ? $settings['branding'] : [];
        $colors = isset($settings['colors']) && is_array($settings['colors']) ? $settings['colors'] : [];
        $watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : [];
        $brand_text = isset($branding['text']) ? (string) $branding['text'] : '';
        $brand_align = isset($branding['align']) ? (string) $branding['align'] : 'left';
        $background_preset = \DacarDigital\FacturasBonitas\FB_Settings::normalize_background_preset(
            $colors['background_preset'] ?? ''
        );
        $watermark_text = isset($watermark['text']) ? (string) $watermark['text'] : '';
        ?>
        <div class="fb-layout">
            <div class="fb-cols fb-bonitas-shell">
            <form method="post" action="options.php" class="fb-form fb-col" id="fb-settings-form">
                <?php settings_fields('dacar_fb_settings_group'); ?>
                <?php do_settings_sections('dacar_fb_settings_group'); ?>
                <?php wp_nonce_field('dacar_fb_preview_action', 'dacar_fb_preview_nonce'); ?>
                <input type="hidden" name="dacar_fb_settings[active_template]" value="minimal-free-v3">

                <details class="fb-acc" open>
                    <summary><?php esc_html_e('Logo', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p class="fb-note"><?php esc_html_e('This edition uses a text logo that can be aligned to the left or center.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p>
                                <label for="fb-brand-text"><?php esc_html_e('Logo text', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <input id="fb-brand-text" type="text" class="regular-text fb-bonitas-text-input" name="dacar_fb_settings[branding][text]" value="<?php echo esc_attr($brand_text); ?>">
                            </p>
                            <p>
                                <label for="fb-brand-align"><?php esc_html_e('Alignment', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <span class="fb-bonitas-select-wrap">
                                    <select id="fb-brand-align" class="fb-bonitas-select-control" name="dacar_fb_settings[branding][align]">
                                        <option value="left" <?php selected($brand_align, 'left'); ?>><?php esc_html_e('Left', 'dacar-digital-facturas-bonitas'); ?></option>
                                        <option value="center" <?php selected($brand_align, 'center'); ?>><?php esc_html_e('Center', 'dacar-digital-facturas-bonitas'); ?></option>
                                    </select>
                                </span>
                            </p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Fonts', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p><strong>DejaVu Sans</strong></p>
                            <p class="fb-note"><?php esc_html_e('The Free edition uses DejaVu Sans as its fixed default font.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Colors', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p class="fb-note"><?php esc_html_e('Choose a background style.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <div class="fb-bonitas-radio-stack">
                                <label class="fb-bonitas-radio-line">
                                    <input type="radio" name="dacar_fb_settings[colors][background_preset]" value="paper_white" <?php checked($background_preset, 'paper_white'); ?>>
                                    <?php esc_html_e('White', 'dacar-digital-facturas-bonitas'); ?>
                                </label>
                                <label class="fb-bonitas-radio-line">
                                    <input type="radio" name="dacar_fb_settings[colors][background_preset]" value="sky_blue" <?php checked($background_preset, 'sky_blue'); ?>>
                                    <?php esc_html_e('Sky blue', 'dacar-digital-facturas-bonitas'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Footer', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p><?php esc_html_e('Invoice created with Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p class="fb-note"><?php esc_html_e('The Free edition has a fixed footer.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Watermark', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="0">
                            <label class="fb-bonitas-radio-line">
                                <input type="checkbox" name="dacar_fb_settings[watermark][enabled]" value="1" <?php checked(!empty($watermark['enabled'])); ?>>
                                <?php esc_html_e('Show watermark', 'dacar-digital-facturas-bonitas'); ?>
                            </label>
                            <input type="hidden" name="dacar_fb_settings[watermark][type]" value="text">
                            <p>
                                <label for="fb-watermark-text"><?php esc_html_e('Text', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <input id="fb-watermark-text" type="text" class="regular-text fb-bonitas-text-input" maxlength="20" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($watermark_text); ?>">
                            </p>
                            <p class="fb-note"><?php esc_html_e('Maximum 20 characters, including spaces. They are always converted to uppercase.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p class="fb-note"><?php esc_html_e('The mode, size and angle are fixed.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <div class="fb-card fb-premium-demo-card">
                    <h3><?php esc_html_e('Try the Premium design', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <p class="fb-note"><?php esc_html_e('Explore more design options in the Premium demo.', 'dacar-digital-facturas-bonitas'); ?></p>
                    <a class="button button-secondary" href="<?php echo esc_url($dacar_demo_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Open the demo', 'dacar-digital-facturas-bonitas'); ?></a>
                </div>
            </form>

            <div class="fb-col">
                <div class="fb-card">
                    <div class="fb-design-toolbar">
                        <h2><?php esc_html_e('Design your invoice', 'dacar-digital-facturas-bonitas'); ?></h2>
                        <button type="submit" class="button fb-dacar-primary-button" form="fb-settings-form">
                            <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                            <?php esc_html_e('Save settings', 'dacar-digital-facturas-bonitas'); ?>
                        </button>
                        <span class="fb-template-name"><?php esc_html_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>

                    <div class="fb-preview-control-card">
                        <span class="fb-preview-control-card__title"><?php esc_html_e('Start with the essentials', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note"><?php esc_html_e('Adjust the available options and check the result in the local preview.', 'dacar-digital-facturas-bonitas'); ?></p>
                    </div>

                    <?php if (!empty($preview_error)) : ?>
                        <div class="notice notice-error dacar-fb-admin-mt-0"><p><?php echo esc_html($preview_error); ?></p></div>
                    <?php endif; ?>

                    <div class="fb-preview-control-card">
                        <span class="fb-preview-control-card__title"><?php esc_html_e('Local preview', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-preview-control-card__row">
                            <span class="fb-preview-control-card__select-wrap fb-preview-control-card__select-wrap--static">
                                <span class="fb-preview-control-card__value"><?php esc_html_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?></span>
                            </span>
                            <button type="submit" class="button button-secondary fb-preview-control-card__button" form="fb-settings-form" name="dacar_fb_visual_action" value="preview" formaction="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=bonitas')); ?>" formmethod="post"><?php esc_html_e('Update preview', 'dacar-digital-facturas-bonitas'); ?></button>
                        </div>
                    </div>

                    <?php if (!empty($preview_html)) : ?>
                        <?php
                        $preview_paper_class = 'fb-preview-paper';
                        if (is_string($preview_html) && strpos($preview_html, 'minimal-free-v3') !== false) {
                            $preview_paper_class .= ' fb-preview-paper--free-dompdf';
                        }
                        ?>
                        <div class="fb-preview-paper-wrap">
                            <div class="<?php echo esc_attr($preview_paper_class); ?>">
                                <iframe sandbox="allow-same-origin" srcdoc="<?php echo esc_attr($preview_html); ?>"></iframe>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
