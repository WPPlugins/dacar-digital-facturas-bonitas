<?php
if (!defined('ABSPATH')) {
    exit;
}

$year = (int) current_time('Y');
$simplified_preview = 'FSFR/0001/' . $year;
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php esc_html_e('Facturas', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php esc_html_e('Factura simplificada Free', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php esc_html_e('WooCommerce genera automáticamente una factura simplificada local cuando se completa el pedido y el documento de cortesía no está activo.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Línea fiscal', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value">FSFR</strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Activa por defecto', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Capacidad anual', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value">9.999</strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Por serie y ejercicio', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
        </div>
    </div>

    <div class="fb-card fb-general-wide-card">
        <h2><?php esc_html_e('Numeración Free', 'dacar-digital-facturas-bonitas'); ?></h2>
        <p class="fb-note"><?php esc_html_e('La serie FSFR y sus cuatro dígitos están reservados para evitar colisiones. No requieren configuración.', 'dacar-digital-facturas-bonitas'); ?></p>

        <div class="fb-phase-grid">
            <div class="fb-phase-card fb-phase-card--active">
                <span class="fb-phase-badge fb-phase-badge--active"><?php esc_html_e('Activa por defecto', 'dacar-digital-facturas-bonitas'); ?></span>
                <h3><?php esc_html_e('Factura simplificada', 'dacar-digital-facturas-bonitas'); ?></h3>
                <p><?php esc_html_e('Utiliza los datos del pedido y los impuestos calculados por WooCommerce. El PDF se genera y se conserva localmente.', 'dacar-digital-facturas-bonitas'); ?></p>
                <div class="fb-numbering-preview">
                    <span class="fb-numbering-preview__label"><?php esc_html_e('Vista previa de numeración', 'dacar-digital-facturas-bonitas'); ?></span>
                    <div class="fb-numbering-preview__value"><?php echo esc_html($simplified_preview); ?></div>
                    <p class="fb-numbering-preview__note"><?php esc_html_e('Serie fija FSFR, cuatro dígitos y ejercicio.', 'dacar-digital-facturas-bonitas'); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>
