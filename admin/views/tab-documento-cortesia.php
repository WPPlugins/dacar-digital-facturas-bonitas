<?php
if (!defined('ABSPATH')) {
    exit;
}

$dacar_fb_courtesy_settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : get_option('dacar_fb_settings', []);
$dacar_fb_courtesy_settings = is_array($dacar_fb_courtesy_settings) ? $dacar_fb_courtesy_settings : [];
$dacar_fb_courtesy_document = isset($dacar_fb_courtesy_settings['document']) && is_array($dacar_fb_courtesy_settings['document'])
    ? $dacar_fb_courtesy_settings['document']
    : [];
$dacar_fb_courtesy_enabled = !empty($dacar_fb_courtesy_document['courtesy_enabled']);
$dacar_fb_courtesy_required = \DacarDigital\FacturasBonitas\FB_Store_Territory::resolve()['country'] !== 'ES';
$dacar_fb_courtesy_authority = class_exists(\DacarDigital\FacturasBonitas\FB_Document_Mode_State::class)
    ? \DacarDigital\FacturasBonitas\FB_Document_Mode_State::authority()
    : 'unavailable';
$dacar_fb_courtesy_numbering = isset($dacar_fb_courtesy_settings['numbering']['courtesy']) && is_array($dacar_fb_courtesy_settings['numbering']['courtesy'])
    ? $dacar_fb_courtesy_settings['numbering']['courtesy']
    : ['prefix' => 'DC/', 'padding' => 6];
$dacar_fb_free_padding = isset($dacar_fb_courtesy_settings['numbering']['simplificada']['padding'])
    ? max(6, min(12, (int) $dacar_fb_courtesy_settings['numbering']['simplificada']['padding']))
    : 6;
$dacar_fb_courtesy_prefix = $dacar_fb_courtesy_authority === 'free' ? 'DCFR/' : (string) ($dacar_fb_courtesy_numbering['prefix'] ?? 'DC/');
$dacar_fb_courtesy_padding = $dacar_fb_courtesy_authority === 'free' ? $dacar_fb_free_padding : (int) ($dacar_fb_courtesy_numbering['padding'] ?? 6);
$dacar_fb_courtesy_padding = max(6, min(12, $dacar_fb_courtesy_padding));
$dacar_fb_courtesy_year = (int) current_time('Y');
$dacar_fb_courtesy_preview = $dacar_fb_courtesy_prefix . str_pad('1', $dacar_fb_courtesy_padding, '0', STR_PAD_LEFT) . '/' . $dacar_fb_courtesy_year;
$dacar_fb_courtesy_sync = class_exists(\DacarDigital\FacturasBonitas\FB_Billing_Settings_Sync::class) ? \DacarDigital\FacturasBonitas\FB_Billing_Settings_Sync::state() : [];
$dacar_fb_courtesy_remote_hash = isset($dacar_fb_courtesy_sync['remote_config_hash']) ? (string) $dacar_fb_courtesy_sync['remote_config_hash'] : '';
$dacar_fb_courtesy_fields_disabled = !$dacar_fb_courtesy_enabled || $dacar_fb_courtesy_authority !== 'premium';
$dacar_fb_courtesy_active_badge = $dacar_fb_courtesy_authority === 'free'
    ? _x('Included in Free', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : ($dacar_fb_courtesy_authority === 'premium'
        ? _x('Configurable', 'plugin interface', 'dacar-digital-facturas-bonitas')
        : _x('Authority unavailable', 'plugin interface', 'dacar-digital-facturas-bonitas'));
$dacar_fb_courtesy_status_label = $dacar_fb_courtesy_enabled
    ? _x('Enabled', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Disabled', 'plugin interface', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php echo esc_html_x('Non-fiscal document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php echo esc_html_x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php echo esc_html_x('Enable a visual receipt of the purchase for cases where this configuration should not issue an invoice.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php echo esc_html_x('Status', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($dacar_fb_courtesy_status_label); ?></strong>
            </div>
        </div>
    </div>

    <form method="post" class="fb-form fb-general-form dacar-fb-admin-margin-zero">
        <?php wp_nonce_field('dacar_fb_save_general_settings', 'dacar_fb_general_nonce'); ?>

        <div class="fb-card fb-general-wide-card fb-document-mode-card">
            <div class="fb-document-mode-card__head">
                <span class="fb-document-mode-card__eyebrow"><?php echo esc_html_x('Activation', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                <h2><?php echo esc_html_x('Use a courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
                <p class="fb-note"><?php echo esc_html_x('Enabling this option saves your preference. Saving these settings does not generate documents or change numbering.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            </div>

            <?php if (!empty($general_notice)) : ?>
                <?php
                $dacar_fb_notice_class = 'notice-info';
                if ($general_notice_type === 'success') {
                    $dacar_fb_notice_class = 'notice-success';
                } elseif ($general_notice_type === 'error') {
                    $dacar_fb_notice_class = 'notice-error';
                } elseif ($general_notice_type === 'warning') {
                    $dacar_fb_notice_class = 'notice-warning';
                }
                ?>
                <div class="notice <?php echo esc_attr($dacar_fb_notice_class); ?> fb-general-notice">
                    <p><?php echo esc_html($general_notice); ?></p>
                </div>
            <?php endif; ?>

            <div class="fb-document-mode-options fb-courtesy-activation-options">
                <?php if ($dacar_fb_courtesy_required) : ?>
                    <p><?php echo esc_html_x('Stores outside Spain issue courtesy receipts.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                <?php else : ?>
                <input type="hidden" name="dacar_fb_settings[document][courtesy_enabled]" value="0">
                <label class="fb-document-mode-option <?php echo $dacar_fb_courtesy_enabled ? 'is-selected' : ''; ?>" for="fb-courtesy-enabled">
                    <input
                        id="fb-courtesy-enabled"
                        type="checkbox"
                        name="dacar_fb_settings[document][courtesy_enabled]"
                        value="1"
                        <?php checked($dacar_fb_courtesy_enabled); ?>
                    >
                    <span class="fb-document-mode-option__body">
                        <span class="fb-document-mode-option__title"><?php echo esc_html_x('Enable courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <span class="fb-document-mode-option__text"><?php echo esc_html_x('Prepare this installation to use courtesy mode when its document type is connected.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                    </span>
                </label>
                <?php endif; ?>
            </div>

            <div class="fb-phase-grid fb-courtesy-config-grid" data-fb-courtesy-config data-authority="<?php echo esc_attr($dacar_fb_courtesy_authority); ?>" data-year="<?php echo esc_attr($dacar_fb_courtesy_year); ?>">
                <div class="fb-phase-card fb-phase-card--active">
                    <span
                        class="fb-phase-badge <?php echo $dacar_fb_courtesy_enabled ? 'fb-phase-badge--active' : 'fb-phase-badge--future'; ?>"
                        data-fb-courtesy-badge
                        data-active-label="<?php echo esc_attr($dacar_fb_courtesy_active_badge); ?>"
                        data-inactive-label="<?php echo esc_attr_x('Inactive', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>"
                    >
                        <?php
                        if (!$dacar_fb_courtesy_enabled) {
                            echo esc_html_x('Inactive', 'plugin interface', 'dacar-digital-facturas-bonitas');
                        } elseif ($dacar_fb_courtesy_authority === 'free') {
                            echo esc_html($dacar_fb_courtesy_active_badge);
                        } elseif ($dacar_fb_courtesy_authority === 'premium') {
                            echo esc_html($dacar_fb_courtesy_active_badge);
                        } else {
                            echo esc_html($dacar_fb_courtesy_active_badge);
                        }
                        ?>
                    </span>
                    <h3><?php echo esc_html_x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <p><?php echo esc_html_x('Configure its own series. This document type is non-fiscal and separate from the legal series.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>

                    <div class="fb-numbering-preview dacar-fb-admin-mb-12">
                        <span class="fb-numbering-preview__label"><?php echo esc_html_x('Recommended series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note dacar-fb-admin-margin-zero">
                            <?php
                            echo esc_html($dacar_fb_courtesy_authority === 'free'
                                ? _x('The Free DCFR/ series is reserved and cannot be edited.', 'plugin interface', 'dacar-digital-facturas-bonitas')
                                : _x('Use A-Z and 0-9. You can add an optional second segment; the final slash is added automatically.', 'plugin interface', 'dacar-digital-facturas-bonitas'));
                            ?>
                        </p>
                    </div>

                    <fieldset class="dacar-fb-admin-fieldset-reset" <?php disabled($dacar_fb_courtesy_fields_disabled); ?> data-fb-courtesy-fields>
                        <div class="fb-field-grid">
                            <label class="dacar-fb-admin-field-stack">
                                <span><?php echo esc_html_x('Series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input
                                    type="text"
                                    name="dacar_fb_settings[numbering][courtesy][prefix]"
                                    value="<?php echo esc_attr($dacar_fb_courtesy_prefix); ?>"
                                    class="fb-input"
                                    maxlength="16"
                                    autocomplete="off"
                                    spellcheck="false"
                                    data-fb-courtesy-series
                                >
                            </label>
                            <label class="dacar-fb-admin-field-stack">
                                <span><?php echo esc_html_x('Number of digits', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input
                                    type="number"
                                    min="6"
                                    max="12"
                                    name="dacar_fb_settings[numbering][courtesy][padding]"
                                    value="<?php echo esc_attr($dacar_fb_courtesy_padding); ?>"
                                    class="fb-input"
                                    data-fb-courtesy-padding
                                >
                            </label>
                        </div>
                    </fieldset>

                    <div class="fb-numbering-preview">
                        <span class="fb-numbering-preview__label"><?php echo esc_html_x('Current preview', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-numbering-preview__value" data-fb-courtesy-preview><?php echo esc_html($dacar_fb_courtesy_preview); ?></div>
                    </div>

                    <?php if ($dacar_fb_courtesy_authority === 'premium' && !empty($dacar_fb_courtesy_sync['status'])) : ?>
                        <p class="fb-note dacar-fb-admin-note-tail">
                            <?php
                            $dacar_fb_sync_labels = [
                                'synced' => _x('Settings synchronized.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                'pending' => _x('The local draft is awaiting synchronization.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                'conflict' => _x('Newer remote settings are available.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                'remote_available' => _x('The remote settings differ from the local draft.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                                'error' => _x('The settings could not be validated for synchronization.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                            ];
                            echo esc_html($dacar_fb_sync_labels[$dacar_fb_courtesy_sync['status']] ?? _x('Synchronization pending.', 'plugin interface', 'dacar-digital-facturas-bonitas'));
                            ?>
                        </p>
                    <?php elseif ($dacar_fb_courtesy_authority === 'unavailable') : ?>
                        <p class="fb-note dacar-fb-admin-note-tail"><?php echo esc_html_x('The plan could not be determined. Premium settings remain locked.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                    <?php endif; ?>

                    <div class="fb-document-mode-card__notice" role="note">
                        <?php echo esc_html_x('A courtesy receipt has no fiscal validity and does not replace an invoice. It is a receipt of the purchase.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                    </div>
                </div>
            </div>

        <input type="hidden" name="dacar_fb_billing_expected_config_hash" value="<?php echo esc_attr($dacar_fb_courtesy_remote_hash); ?>">

            <div class="fb-document-mode-card__actions">
                <button type="submit" class="button button-primary"><?php echo esc_html_x('Save changes', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
            </div>
        </div>
    </form>
</div>
