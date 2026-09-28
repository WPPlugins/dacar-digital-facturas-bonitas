<?php
if (!defined('ABSPATH')) {
    exit;
}

$settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : get_option('dacar_fb_settings', []);
$settings = is_array($settings) ? $settings : [];
$seller = (isset($settings['seller']) && is_array($settings['seller']))
    ? $settings['seller']
    : [];

$defaults = [
    'name'     => '',
    'vat'      => '',
    'address'  => '',
    'city'     => '',
    'state'    => '',
    'postcode' => '',
    'country'  => 'ES',
    'phone'    => '',
    'email'    => '',
];

$seller = array_merge($defaults, $seller);

$required_fields = [
    'name'     => __('Razón social', 'dacar-digital-facturas-bonitas'),
    'vat'      => __('NIF/CIF', 'dacar-digital-facturas-bonitas'),
    'address'  => __('Dirección', 'dacar-digital-facturas-bonitas'),
    'city'     => __('Ciudad', 'dacar-digital-facturas-bonitas'),
    'state'    => __('Provincia', 'dacar-digital-facturas-bonitas'),
    'postcode' => __('Código postal', 'dacar-digital-facturas-bonitas'),
    'country'  => __('País', 'dacar-digital-facturas-bonitas'),
];

$completed_required = 0;
$missing_required = [];

foreach ($required_fields as $field_key => $field_label) {
    if (!empty($seller[$field_key])) {
        $completed_required++;
        continue;
    }

    $missing_required[] = $field_label;
}

$required_total = count($required_fields);
$profile_progress = $required_total > 0 ? (int) round(($completed_required / $required_total) * 100) : 0;
$profile_status_label = $profile_progress === 100
    ? __('Perfil listo', 'dacar-digital-facturas-bonitas')
    : __('Configuración pendiente', 'dacar-digital-facturas-bonitas');

?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php esc_html_e('Generales', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php esc_html_e('Datos generales del emisor', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php esc_html_e('Aquí defines la identidad fiscal y los datos de contacto del emisor que aparecerán en tus documentos.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Perfil del emisor', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($profile_progress); ?>%</strong>
                <span class="fb-general-stat__meta"><?php echo esc_html($profile_status_label); ?></span>
            </div>
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php esc_html_e('Datos obligatorios', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($completed_required); ?>/<?php echo esc_html($required_total); ?></strong>
                <span class="fb-general-stat__meta"><?php esc_html_e('Identidad fiscal', 'dacar-digital-facturas-bonitas'); ?></span>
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
                            <h2><?php esc_html_e('Datos del emisor', 'dacar-digital-facturas-bonitas'); ?></h2>
                            <p class="fb-note"><?php esc_html_e('Estos datos se usarán como emisor en los documentos y en sus salidas PDF; conviene dejarlos cerrados antes de validar diseño o lanzar documentos reales.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-progress">
                            <span class="fb-general-progress__label"><?php
                            /* translators: 1: completed required fields, 2: total required fields. */
                            echo esc_html(sprintf(__('%1$d de %2$d campos obligatorios', 'dacar-digital-facturas-bonitas'), $completed_required, $required_total));
                            ?></span>
                            <div class="fb-general-progress__track" aria-hidden="true">
                                <span class="fb-general-progress__bar fb-general-progress__bar--<?php echo esc_attr($profile_progress); ?>"></span>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($general_notice)) : ?>
                        <?php
                        $notice_class = 'notice-info';
                        if ($general_notice_type === 'success') {
                            $notice_class = 'notice-success';
                        } elseif ($general_notice_type === 'error') {
                            $notice_class = 'notice-error';
                        }
                        ?>
                        <div class="notice <?php echo esc_attr($notice_class); ?> fb-general-notice">
                            <p><?php echo esc_html($general_notice); ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php esc_html_e('Identidad fiscal', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php esc_html_e('Los datos principales que aparecerán en la cabecera del documento.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Razón social / Nombre y apellidos *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][name]" value="<?php echo esc_attr($seller['name']); ?>" class="fb-input">
                            </label>

                            <label class="fb-general-field">
                                <span><?php esc_html_e('NIF/CIF *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][vat]" value="<?php echo esc_attr($seller['vat']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php esc_html_e('Dirección fiscal', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php esc_html_e('Se usa en la cabecera legal del emisor y conviene dejarla completa antes de generar documentos reales.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field fb-general-field--wide">
                                <span><?php esc_html_e('Dirección completa *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][address]" value="<?php echo esc_attr($seller['address']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Ciudad *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][city]" value="<?php echo esc_attr($seller['city']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Provincia *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][state]" value="<?php echo esc_attr($seller['state']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Código postal *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][postcode]" value="<?php echo esc_attr($seller['postcode']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php esc_html_e('País *', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][country]" value="<?php echo esc_attr($seller['country']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-section">
                        <div class="fb-general-section__head">
                            <h3><?php esc_html_e('Contacto', 'dacar-digital-facturas-bonitas'); ?></h3>
                            <p><?php esc_html_e('Campos opcionales para completar los datos del emisor.', 'dacar-digital-facturas-bonitas'); ?></p>
                        </div>
                        <div class="fb-general-fields">
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Teléfono', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="text" name="dacar_fb_settings[seller][phone]" value="<?php echo esc_attr($seller['phone']); ?>" class="fb-input">
                            </label>
                            <label class="fb-general-field">
                                <span><?php esc_html_e('Email', 'dacar-digital-facturas-bonitas'); ?></span>
                                <input type="email" name="dacar_fb_settings[seller][email]" value="<?php echo esc_attr($seller['email']); ?>" class="fb-input">
                            </label>
                        </div>
                    </div>

                    <div class="fb-general-actions">
                        <button type="submit" class="button button-primary"><?php esc_html_e('Guardar cambios', 'dacar-digital-facturas-bonitas'); ?></button>
                        <span class="fb-note"><?php esc_html_e('Consejo: cierra primero los datos obligatorios del emisor para evitar pruebas visuales con base documental incompleta.', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>
                </div>
            </div>

            <div class="fb-general-side">
                <div class="fb-card fb-general-aside-card">
                    <h3><?php esc_html_e('Estado de la configuración', 'dacar-digital-facturas-bonitas'); ?></h3>
                    <div class="fb-general-status-row">
                        <span class="fb-general-status-chip <?php echo $profile_progress === 100 ? 'is-complete' : 'is-pending'; ?>">
                            <?php echo esc_html($profile_status_label); ?>
                        </span>
                        <span class="fb-general-status-chip is-info"><?php esc_html_e('Emisor', 'dacar-digital-facturas-bonitas'); ?></span>
                    </div>

                    <?php if (!empty($missing_required)) : ?>
                        <p class="fb-note"><?php esc_html_e('Campos obligatorios pendientes:', 'dacar-digital-facturas-bonitas'); ?></p>
                        <ul class="fb-general-checklist">
                            <?php foreach ($missing_required as $missing_label) : ?>
                                <li><?php echo esc_html($missing_label); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else : ?>
                        <p class="fb-note"><?php esc_html_e('Todo lo necesario para el emisor está completo. Puedes pasar a diseño con una base documental sólida.', 'dacar-digital-facturas-bonitas'); ?></p>
                    <?php endif; ?>
                </div>

            </div>
        </div>

    </form>
    <p class="fb-note">
        <?php esc_html_e('Plugin desarrollado por', 'dacar-digital-facturas-bonitas'); ?>
        <a href="<?php echo esc_url('https://dacardigital.com/'); ?>" target="_blank" rel="noopener noreferrer">DACAR Digital</a>
    </p>
</div>
