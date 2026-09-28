<?php
if ( ! defined('ABSPATH') ) exit;

?>
<div class="wrap fb-wrap">

    <h1 class="fb-title"><?php esc_html_e('Facturas Bonitas - Ajustes', 'dacar-digital-facturas-bonitas'); ?></h1>
    <p class="fb-subtitle"><?php esc_html_e('Configura la apariencia y las líneas documentales Free integradas con WooCommerce.', 'dacar-digital-facturas-bonitas'); ?></p>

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
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_general)); ?>" class="nav-tab <?php echo ($active_tab === $tab_general || $active_tab === '') ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Generales', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_facturas)); ?>" class="nav-tab <?php echo ($active_tab === $tab_facturas) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Facturas', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_documento_cortesia)); ?>" class="nav-tab <?php echo ($active_tab === $tab_documento_cortesia) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Documento de cortesía', 'dacar-digital-facturas-bonitas'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=' . $tab_plantillas)); ?>" class="nav-tab <?php echo ($active_tab === $tab_plantillas) ? 'nav-tab-active' : ''; ?>"><?php esc_html_e('Plantillas', 'dacar-digital-facturas-bonitas'); ?></a>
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
                <h2><?php esc_html_e('Plantilla Free', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('Esta edición utiliza exclusivamente la plantilla Minimal Free.', 'dacar-digital-facturas-bonitas'); ?></p>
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
                <h2><?php esc_html_e('Conoce Facturas Bonitas Premium', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('Accede a la demo y descubre cómo podrían quedar tus facturas con las opciones de diseño Premium.', 'dacar-digital-facturas-bonitas'); ?></p>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_demo_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Acceder a la demo', 'dacar-digital-facturas-bonitas'); ?></a>
            </div>
        </div>
    <?php elseif (is_array($support_admin_tab) && $active_tab === $support_admin_tab['slug']) : ?>
        <?php if ('' !== $support_admin_html) : ?>
            <?php echo $support_admin_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted provider fragment. ?>
        <?php else : ?>
            <div class="notice notice-error"><p><?php esc_html_e('No se pudo cargar el estado de la licencia.', 'dacar-digital-facturas-bonitas'); ?></p></div>
        <?php endif; ?>
    <?php else : ?>
        <?php if (!empty($visual_selection['hard_block'])) : ?>
            <div class="fb-layout" data-fb-visual-hard-block="1">
                <div class="fb-card">
                    <h2><?php esc_html_e('Diseño no disponible temporalmente', 'dacar-digital-facturas-bonitas'); ?></h2>
                    <p class="fb-note"><?php esc_html_e('La validación de seguridad no permite editar ni previsualizar el diseño en esta petición. Los ajustes guardados permanecen intactos.', 'dacar-digital-facturas-bonitas'); ?></p>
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
                            <p class="fb-note"><?php esc_html_e('El logo de esta edición es texto y puede alinearse a la izquierda o al centro.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p>
                                <label for="fb-brand-text"><?php esc_html_e('Texto del logo', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <input id="fb-brand-text" type="text" class="regular-text fb-bonitas-text-input" name="dacar_fb_settings[branding][text]" value="<?php echo esc_attr($brand_text); ?>">
                            </p>
                            <p>
                                <label for="fb-brand-align"><?php esc_html_e('Alineación', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <span class="fb-bonitas-select-wrap">
                                    <select id="fb-brand-align" class="fb-bonitas-select-control" name="dacar_fb_settings[branding][align]">
                                        <option value="left" <?php selected($brand_align, 'left'); ?>><?php esc_html_e('Izquierda', 'dacar-digital-facturas-bonitas'); ?></option>
                                        <option value="center" <?php selected($brand_align, 'center'); ?>><?php esc_html_e('Centro', 'dacar-digital-facturas-bonitas'); ?></option>
                                    </select>
                                </span>
                            </p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Tipografías', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p><strong>DejaVu Sans</strong></p>
                            <p class="fb-note"><?php esc_html_e('La edición Free utiliza DejaVu Sans como tipografía fija y predeterminada.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Colores', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p class="fb-note"><?php esc_html_e('Elige un estilo de fondo.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <div class="fb-bonitas-radio-stack">
                                <label class="fb-bonitas-radio-line">
                                    <input type="radio" name="dacar_fb_settings[colors][background_preset]" value="paper_white" <?php checked($background_preset, 'paper_white'); ?>>
                                    <?php esc_html_e('Blanco', 'dacar-digital-facturas-bonitas'); ?>
                                </label>
                                <label class="fb-bonitas-radio-line">
                                    <input type="radio" name="dacar_fb_settings[colors][background_preset]" value="sky_blue" <?php checked($background_preset, 'sky_blue'); ?>>
                                    <?php esc_html_e('Azul cielo', 'dacar-digital-facturas-bonitas'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Pie de página', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <p><?php esc_html_e('Factura creada con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p class="fb-note"><?php esc_html_e('El pie de la edición Free es fijo.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <details class="fb-acc">
                    <summary><?php esc_html_e('Marca de agua', 'dacar-digital-facturas-bonitas'); ?></summary>
                    <div class="fb-acc-body">
                        <div class="fb-card dacar-fb-admin-card-reset">
                            <input type="hidden" name="dacar_fb_settings[watermark][enabled]" value="0">
                            <label class="fb-bonitas-radio-line">
                                <input type="checkbox" name="dacar_fb_settings[watermark][enabled]" value="1" <?php checked(!empty($watermark['enabled'])); ?>>
                                <?php esc_html_e('Mostrar marca de agua', 'dacar-digital-facturas-bonitas'); ?>
                            </label>
                            <input type="hidden" name="dacar_fb_settings[watermark][type]" value="text">
                            <p>
                                <label for="fb-watermark-text"><?php esc_html_e('Texto', 'dacar-digital-facturas-bonitas'); ?></label><br>
                                <input id="fb-watermark-text" type="text" class="regular-text fb-bonitas-text-input" maxlength="20" name="dacar_fb_settings[watermark][text]" value="<?php echo esc_attr($watermark_text); ?>">
                            </p>
                            <p class="fb-note"><?php esc_html_e('Máximo 20 caracteres, incluidos los espacios. Se convierten siempre a mayúsculas.', 'dacar-digital-facturas-bonitas'); ?></p>
                            <p class="fb-note"><?php esc_html_e('El modo, tamaño y ángulo son fijos.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                    </div>
                </details>

                <div class="fb-card fb-premium-demo-card">
                    <h3><?php esc_html_e('Prueba el diseño Premium', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <p class="fb-note"><?php esc_html_e('Descubre más opciones de diseño en la demo Premium.', 'dacar-digital-facturas-bonitas'); ?></p>
                    <a class="button button-secondary" href="<?php echo esc_url($dacar_demo_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Acceder a la demo', 'dacar-digital-facturas-bonitas'); ?></a>
                </div>
            </form>

            <div class="fb-col">
                <div class="fb-card">
                    <div class="fb-design-toolbar">
                        <h2><?php esc_html_e('Diseña tu factura', 'dacar-digital-facturas-bonitas'); ?></h2>
                        <button type="submit" class="button fb-dacar-primary-button" form="fb-settings-form">
                            <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                            <?php esc_html_e('Guardar ajustes', 'dacar-digital-facturas-bonitas'); ?>
                        </button>
                        <span class="fb-template-name"><?php esc_html_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>

                    <div class="fb-preview-control-card">
                        <span class="fb-preview-control-card__title"><?php esc_html_e('Empieza por lo esencial', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note"><?php esc_html_e('Ajusta las opciones disponibles y comprueba el resultado en la vista previa local.', 'dacar-digital-facturas-bonitas'); ?></p>
                    </div>

                    <?php if (!empty($preview_error)) : ?>
                        <div class="notice notice-error dacar-fb-admin-mt-0"><p><?php echo esc_html($preview_error); ?></p></div>
                    <?php endif; ?>

                    <div class="fb-preview-control-card">
                        <span class="fb-preview-control-card__title"><?php esc_html_e('Vista previa local', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-preview-control-card__row">
                            <span class="fb-preview-control-card__select-wrap fb-preview-control-card__select-wrap--static">
                                <span class="fb-preview-control-card__value"><?php esc_html_e('Minimal Free', 'dacar-digital-facturas-bonitas'); ?></span>
                            </span>
                            <button type="submit" class="button button-secondary fb-preview-control-card__button" form="fb-settings-form" name="dacar_fb_visual_action" value="preview" formaction="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=bonitas')); ?>" formmethod="post"><?php esc_html_e('Actualizar vista previa', 'dacar-digital-facturas-bonitas'); ?></button>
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
