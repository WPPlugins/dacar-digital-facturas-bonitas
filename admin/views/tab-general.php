<?php
if (!defined('ABSPATH')) {
    exit;
}

$dacar_fb_settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : get_option('dacar_fb_settings', []);
$dacar_fb_settings = is_array($dacar_fb_settings) ? $dacar_fb_settings : [];
$dacar_fb_seller = (isset($dacar_fb_settings['seller']) && is_array($dacar_fb_settings['seller']))
    ? $dacar_fb_settings['seller']
    : [];

$dacar_fb_defaults = [
    'name'     => '',
    'vat'      => '',
    'address'  => '',
    'city'     => '',
    'state'    => '',
    'postcode' => '',
    'country'  => '',
    'phone'    => '',
    'email'    => '',
];

$dacar_fb_seller = array_merge($dacar_fb_defaults, $general_seller_attempt ?? $dacar_fb_seller);
$dacar_fb_seller = array_map(static function ($value) {
    return is_string($value) ? $value : '';
}, $dacar_fb_seller);

$dacar_fb_required_fields = [
    'name'     => _x('Business name', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'vat'      => _x('Tax ID (NIF/CIF in Spain)', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'address'  => _x('Address', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'city'     => _x('City', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'state'    => _x('State / province', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'postcode' => _x('Postal code', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'country'  => _x('Country', 'plugin interface', 'dacar-digital-facturas-bonitas'),
];

$dacar_fb_missing_required = array_intersect_key(
    $dacar_fb_required_fields,
    array_flip(\DacarDigital\FacturasBonitas\FB_Settings::missing_issuer_fields($dacar_fb_seller))
);
$dacar_fb_completed_required = count($dacar_fb_required_fields) - count($dacar_fb_missing_required);

$dacar_fb_required_total = count($dacar_fb_required_fields);
$dacar_fb_profile_progress = $dacar_fb_required_total > 0 ? (int) round(($dacar_fb_completed_required / $dacar_fb_required_total) * 100) : 0;
$dacar_fb_profile_status_label = $dacar_fb_profile_progress === 100
    ? _x('Profile ready', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Setup pending', 'plugin interface', 'dacar-digital-facturas-bonitas');

$dacar_fb_active_document_lines = 1;
if (!empty($numbering_normal['enable_on_request'])) {
    $dacar_fb_active_document_lines++;
}
if (!empty($numbering_rect['manual_enabled'])) {
    $dacar_fb_active_document_lines++;
}

$dacar_fb_numbering_status_label = $dacar_fb_active_document_lines >= 3
    ? _x('Advanced document settings', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Document setup in progress', 'plugin interface', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php echo esc_html_x('General', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php echo esc_html_x('Issuer details', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php echo esc_html_x('Set the issuer\'s tax identity and contact details that will appear on your documents here.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php echo esc_html_x('Issuer profile', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($dacar_fb_profile_progress); ?>%</strong>
                <span class="fb-general-stat__meta"><?php echo esc_html($dacar_fb_profile_status_label); ?></span>
            </div>
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php echo esc_html_x('Required details', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($dacar_fb_completed_required); ?>/<?php echo esc_html($dacar_fb_required_total); ?></strong>
                <span class="fb-general-stat__meta"><?php echo esc_html_x('Tax identity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
            </div>
        </div>
    </div>

    <form method="post" class="fb-form fb-general-form dacar-fb-admin-margin-zero">
        <?php wp_nonce_field('dacar_fb_save_general_settings', 'dacar_fb_general_nonce'); ?>

        <div class="fb-general-shell">
            <div class="fb-general-main">
                <div class="fb-card fb-general-card">
                    <div class="fb-general-card__header">
                        <div>
                            <h2><?php echo esc_html_x('Issuer information', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
                            <p class="fb-note"><strong><?php echo esc_html_x('We want to help you invoice correctly.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></strong><br>
                                <?php echo esc_html_x('Complete your business details to avoid errors and have everything you need to issue documents and full invoices when needed.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?><br>
                                <?php echo esc_html_x('Fields marked with * are required to finish setting up Facturas Bonitas.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                            </p>
                        </div>
                        <div class="fb-general-progress">
                            <span class="fb-general-progress__label"><?php
                            /* translators: 1: completed required fields, 2: total required fields. */
                            echo esc_html(sprintf(_x('%1$d of %2$d required fields', 'plugin interface', 'dacar-digital-facturas-bonitas'), $dacar_fb_completed_required, $dacar_fb_required_total));
                            ?></span>
                            <div class="fb-general-progress__track" aria-hidden="true">
                                <span class="fb-general-progress__bar fb-general-progress__bar--<?php echo esc_attr($dacar_fb_profile_progress); ?>"></span>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($general_notice)) : ?>
                        <?php
                        $dacar_fb_notice_class = 'notice-info';
                        if ($general_notice_type === 'success') {
                            $dacar_fb_notice_class = 'notice-success';
                        } elseif ($general_notice_type === 'error') {
                            $dacar_fb_notice_class = 'notice-error';
                        }
                        ?>
                        <div class="notice <?php echo esc_attr($dacar_fb_notice_class); ?> fb-general-notice">
                            <p><?php echo esc_html($general_notice); ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php echo esc_html_x('Tax identity', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php echo esc_html_x('The main details that will appear in the document header.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Business name / Full name *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][name]" value="<?php echo esc_attr($dacar_fb_seller['name']); ?>" class="fb-input">
                            </label>

                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Tax ID (NIF/CIF in Spain) *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][vat]" value="<?php echo esc_attr($dacar_fb_seller['vat']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php echo esc_html_x('Tax address', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php echo esc_html_x('This address appears in the issuer\'s legal header. Complete it before issuing real documents.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field fb-general-field--wide">
                                <span><?php echo esc_html_x('Full address *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][address]" value="<?php echo esc_attr($dacar_fb_seller['address']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('City *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][city]" value="<?php echo esc_attr($dacar_fb_seller['city']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('State / province *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][state]" value="<?php echo esc_attr($dacar_fb_seller['state']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Postal code *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][postcode]" value="<?php echo esc_attr($dacar_fb_seller['postcode']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Country *', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][country]" value="<?php echo esc_attr($dacar_fb_seller['country']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php echo esc_html_x('Contact', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php echo esc_html_x('Optional fields to complete the issuer\'s details.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Phone', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][phone]" value="<?php echo esc_attr($dacar_fb_seller['phone']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php echo esc_html_x('Email', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="email" name="dacar_fb_settings[seller][email]" value="<?php echo esc_attr($dacar_fb_seller['email']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-actions">
                        <button type="submit" class="button button-primary"><?php echo esc_html_x('Save changes', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                        <span class="fb-note"><?php echo esc_html_x('Tip: complete the issuer\'s required details first so design checks use complete document information.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>
                </div>
            </div>

            <div class="fb-general-side">
                <div class="fb-card fb-general-aside-card">
                    <h3><?php echo esc_html_x('Setup status', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <div class="fb-general-status-row">
                        <span class="fb-general-status-chip <?php echo $dacar_fb_profile_progress === 100 ? 'is-complete' : 'is-pending'; ?>">
                            <?php echo esc_html($dacar_fb_profile_status_label); ?>
                        </span>
                        <span class="fb-general-status-chip is-info"><?php echo esc_html_x('Issuer', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>

                    <?php if (!empty($dacar_fb_missing_required)) : ?>
                        <p class="fb-note"><?php echo esc_html_x('Required fields still missing:', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                        <ul class="fb-general-checklist">
                            <?php foreach ($dacar_fb_missing_required as $dacar_fb_missing_label) : ?>
                                <li><?php echo esc_html($dacar_fb_missing_label); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <p class="fb-note"><?php echo esc_html_x('All required issuer details are complete. You can now check the design with complete document information.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </form>
</div>
