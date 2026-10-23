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
$courtesy_active_badge = __('Included in Free', 'dacar-digital-facturas-bonitas');
$courtesy_status_label = $courtesy_enabled
    ? __('Active', 'dacar-digital-facturas-bonitas')
    : __('Inactive', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php esc_html_e('Non-fiscal document', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php esc_html_e('Courtesy receipt', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php esc_html_e('Enable a visual receipt of the purchase for cases where this configuration should not issue an invoice.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Status', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($courtesy_status_label); ?></strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Local Free activation', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
        </div>
    </div>

    <form method="post" class="fb-form fb-general-form dacar-fb-admin-margin-zero">
        <?php wp_nonce_field('dacar_fb_save_general_settings', 'dacar_fb_general_nonce'); ?>

        <div class="fb-card fb-general-wide-card fb-document-mode-card">
            <div class="fb-document-mode-card__head">
                <span class="fb-document-mode-card__eyebrow"><?php esc_html_e('Activation', 'dacar-digital-facturas-bonitas'); ?></span>
                <h2><?php esc_html_e('Use a courtesy receipt', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php esc_html_e('Enabling this option saves your preference. Saving these settings does not generate documents or change numbering.', 'dacar-digital-facturas-bonitas'); ?></p>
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
                <input type="hidden" name="dacar_fb_settings[document][country_choice_version]" value="1">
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
                        <span class="fb-document-mode-option__title"><?php esc_html_e('Enable courtesy receipt', 'dacar-digital-facturas-bonitas'); ?></span>
                        <span class="fb-document-mode-option__text"><?php esc_html_e('Checked: courtesy receipt. Unchecked: invoice. This choice applies to new documents in any country; it does not change existing documents.', 'dacar-digital-facturas-bonitas'); ?></span>
                    </span>
                </label>
            </div>

            <div class="fb-document-mode-card__notice" role="note"><p><?php esc_html_e('Facturas Bonitas Free creates documents from WooCommerce data and settings. Before using them as invoices, check that their content and tax presentation meet the requirements for your activity and country. If in doubt, consult your tax adviser. You can also use a courtesy receipt as an informational record: it has no fiscal validity and does not replace an invoice when one is required.', 'dacar-digital-facturas-bonitas'); ?></p></div>

            <div class="fb-phase-grid fb-courtesy-config-grid" data-fb-courtesy-config>
                <div class="fb-phase-card fb-phase-card--active">
                    <span
                        class="fb-phase-badge <?php echo $courtesy_enabled ? 'fb-phase-badge--active' : 'fb-phase-badge--future'; ?>"
                        data-fb-courtesy-badge
                        data-active-label="<?php echo esc_attr($courtesy_active_badge); ?>"
                        data-inactive-label="<?php echo esc_attr_x('Inactive', 'Courtesy option badge', 'dacar-digital-facturas-bonitas'); ?>"
                    >
                        <?php
                        echo esc_html($courtesy_enabled ? $courtesy_active_badge : _x('Inactive', 'Courtesy option badge', 'dacar-digital-facturas-bonitas'));
                        ?>
                    </span>
                    <h3><?php esc_html_e('Courtesy receipt', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <p><?php esc_html_e('Uses its own fixed series. This document type is non-fiscal and remains separate from invoice series.', 'dacar-digital-facturas-bonitas'); ?></p>

                    <div class="fb-numbering-preview dacar-fb-admin-mb-12">
                        <span class="fb-numbering-preview__label"><?php esc_html_e('Recommended series', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note dacar-fb-admin-margin-zero">
                            <?php
                            esc_html_e('The Free DCFR/ series is reserved and cannot be edited.', 'dacar-digital-facturas-bonitas');
                            ?>
                        </p>
                    </div>

                    <div class="fb-numbering-preview">
                        <span class="fb-numbering-preview__label"><?php esc_html_e('Current preview', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-numbering-preview__value" data-fb-courtesy-preview><?php echo esc_html($courtesy_preview); ?></div>
                        <p class="fb-note dacar-fb-admin-margin-zero"><?php esc_html_e('Fixed four-digit Free numbering, with a maximum of 9,999 documents per series and year.', 'dacar-digital-facturas-bonitas'); ?></p>
                    </div>

                </div>
            </div>

            <div class="fb-document-mode-card__notice" role="note">
                <?php esc_html_e('A courtesy receipt has no fiscal validity and does not replace an invoice. It is a receipt of the purchase.', 'dacar-digital-facturas-bonitas'); ?>
            </div>

            <div class="fb-document-mode-card__actions">
                <button type="submit" class="button button-primary"><?php esc_html_e('Save changes', 'dacar-digital-facturas-bonitas'); ?></button>
            </div>
        </div>
    </form>
</div>
