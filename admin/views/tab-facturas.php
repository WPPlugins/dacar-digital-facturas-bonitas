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
            <span class="fb-general-badge"><?php esc_html_e('Invoices', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php esc_html_e('Free simplified invoice', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php esc_html_e('For stores based in Spain, WooCommerce automatically generates a local simplified invoice when the order is completed and courtesy receipts are not enabled.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Invoice document type', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value">FSFR</strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Active by default in Spain', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Annual capacity', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value">9.999</strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Per series and year', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
        </div>
    </div>

    <div class="fb-card fb-general-wide-card">
        <h2><?php esc_html_e('Free numbering', 'dacar-digital-facturas-bonitas'); ?></h2>
        <p class="fb-note"><?php esc_html_e('The FSFR series and its four digits are reserved to prevent collisions. No configuration is required.', 'dacar-digital-facturas-bonitas'); ?></p>

        <div class="fb-phase-grid">
            <div class="fb-phase-card fb-phase-card--active">
                <span class="fb-phase-badge fb-phase-badge--active"><?php esc_html_e('Active by default in Spain', 'dacar-digital-facturas-bonitas'); ?></span>
                <h3><?php esc_html_e('Simplified invoice', 'dacar-digital-facturas-bonitas'); ?></h3>
                <p><?php esc_html_e('Uses the order details and the taxes calculated by WooCommerce. The PDF is generated and stored locally.', 'dacar-digital-facturas-bonitas'); ?></p>
                <div class="fb-numbering-preview">
                    <span class="fb-numbering-preview__label"><?php esc_html_e('Numbering preview', 'dacar-digital-facturas-bonitas'); ?></span>
                    <div class="fb-numbering-preview__value"><?php echo esc_html($simplified_preview); ?></div>
                    <p class="fb-numbering-preview__note"><?php esc_html_e('Fixed FSFR series, four digits and year.', 'dacar-digital-facturas-bonitas'); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>
