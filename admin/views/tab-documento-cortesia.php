<?php
if (!defined('ABSPATH')) {
    exit;
}

$courtesy_settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : get_option('dacar_fb_settings', []);
$courtesy_settings = is_array($courtesy_settings) ? $courtesy_settings : [];
$courtesy_document = isset($courtesy_settings['document']) && is_array($courtesy_settings['document'])
    ? $courtesy_settings['document']
    : [];
$courtesy_enabled = !empty($courtesy_document['courtesy_enabled']);
$courtesy_prefix = 'DCFR/';
$courtesy_padding = 4;
$courtesy_year = (int) current_time('Y');
$courtesy_preview = $courtesy_prefix . str_pad('1', $courtesy_padding, '0', STR_PAD_LEFT) . '/' . $courtesy_year;
$courtesy_active_badge = __('Incluida en Free', 'dacar-digital-facturas-bonitas');
$courtesy_status_label = $courtesy_enabled
    ? __('Activo', 'dacar-digital-facturas-bonitas')
    : __('Inactivo', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php esc_html_e('Documento no fiscal', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php esc_html_e('Documento de cortesía', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php esc_html_e('Activa un comprobante visual de la compra para los casos en los que no deba emitirse una factura desde esta configuración.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Estado', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($courtesy_status_label); ?></strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Activación local Free', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
        </div>
    </div>

    <form method="post" class="fb-form fb-general-form dacar-fb-admin-margin-zero">
        <?php wp_nonce_field('dacar_fb_save_general_settings', 'dacar_fb_general_nonce'); ?>

        <div class="fb-card fb-general-wide-card fb-document-mode-card">
            <div class="fb-document-mode-card__head">
                <span class="fb-document-mode-card__eyebrow"><?php esc_html_e('Activación', 'dacar-digital-facturas-bonitas'); ?></span>
                <h2><?php esc_html_e('Usar documento de cortesía', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('La activación guarda tu preferencia. No genera documentos ni cambia la numeración al guardar estos ajustes.', 'dacar-digital-facturas-bonitas'); ?></p>
            </div>

            <?php if (!empty($general_notice)) : ?>
                <?php
                $notice_class = 'notice-info';
                if ($general_notice_type === 'success') {
                    $notice_class = 'notice-success';
                } elseif ($general_notice_type === 'error') {
                    $notice_class = 'notice-error';
                } elseif ($general_notice_type === 'warning') {
                    $notice_class = 'notice-warning';
                }
                ?>
                <div class="notice <?php echo esc_attr($notice_class); ?> fb-general-notice">
                    <p><?php echo esc_html($general_notice); ?></p>
                </div>
            <?php endif; ?>

            <div class="fb-document-mode-options fb-courtesy-activation-options">
                <input type="hidden" name="dacar_fb_settings[document][courtesy_enabled]" value="0">
                <label class="fb-document-mode-option <?php echo $courtesy_enabled ? 'is-selected' : ''; ?>" for="fb-courtesy-enabled">
                    <input
                        id="fb-courtesy-enabled"
                        type="checkbox"
                        name="dacar_fb_settings[document][courtesy_enabled]"
                        value="1"
                        <?php checked($courtesy_enabled); ?>
                    >
                    <span class="fb-document-mode-option__body">
                        <span class="fb-document-mode-option__title"><?php esc_html_e('Activar documento de cortesía', 'dacar-digital-facturas-bonitas'); ?></span>
                        <span class="fb-document-mode-option__text"><?php esc_html_e('Activa localmente el documento de cortesía para los nuevos pedidos.', 'dacar-digital-facturas-bonitas'); ?></span>
                    </span>
                </label>
            </div>

            <div class="fb-phase-grid fb-courtesy-config-grid" data-fb-courtesy-config>
                <div class="fb-phase-card fb-phase-card--active">
                    <span
                        class="fb-phase-badge <?php echo $courtesy_enabled ? 'fb-phase-badge--active' : 'fb-phase-badge--future'; ?>"
                        data-fb-courtesy-badge
                        data-active-label="<?php echo esc_attr($courtesy_active_badge); ?>"
                        data-inactive-label="<?php echo esc_attr__('Inactiva', 'dacar-digital-facturas-bonitas'); ?>"
                    >
                        <?php
                        echo esc_html($courtesy_enabled ? $courtesy_active_badge : __('Inactiva', 'dacar-digital-facturas-bonitas'));
                        ?>
                    </span>
                    <h3><?php esc_html_e('Documento de cortesía', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <p><?php esc_html_e('Utiliza una serie propia fija. Esta línea es no fiscal y permanece separada de las series legales.', 'dacar-digital-facturas-bonitas'); ?></p>

                    <div class="fb-numbering-preview dacar-fb-admin-mb-12">
                        <span class="fb-numbering-preview__label"><?php esc_html_e('Serie recomendada', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note dacar-fb-admin-margin-zero">
                            <?php
                            esc_html_e('La serie Free DCFR/ está reservada y no se puede editar.', 'dacar-digital-facturas-bonitas');
                            ?>
                        </p>
                    </div>

                    <div class="fb-numbering-preview">
                        <span class="fb-numbering-preview__label"><?php esc_html_e('Vista previa actual', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-numbering-preview__value" data-fb-courtesy-preview><?php echo esc_html($courtesy_preview); ?></div>
                        <p class="fb-note dacar-fb-admin-margin-zero"><?php esc_html_e('Numeración Free fija de cuatro dígitos, con un máximo de 9.999 documentos por serie y ejercicio.', 'dacar-digital-facturas-bonitas'); ?></p>
                    </div>

                </div>
            </div>

            <div class="fb-document-mode-card__notice" role="note">
                <?php esc_html_e('El documento de cortesía no tiene validez fiscal y no sustituye a una factura. Es un comprobante de la compra.', 'dacar-digital-facturas-bonitas'); ?>
            </div>

            <div class="fb-document-mode-card__actions">
                <button type="submit" class="button button-primary"><?php esc_html_e('Guardar cambios', 'dacar-digital-facturas-bonitas'); ?></button>
            </div>
        </div>
    </form>
</div>
