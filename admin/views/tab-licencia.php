<?php
/**
 * Activacion y estado de la conexion Premium.
 */
if (!defined('ABSPATH')) {
    exit;
}

$dacar_fb_connected = class_exists(\DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::class)
    && \DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::has_credentials();
$dacar_fb_display_status = class_exists(\DacarDigital\FacturasBonitas\FB_Entitlement_Provider::class)
    ? \DacarDigital\FacturasBonitas\FB_Entitlement_Provider::display_connection_status()
    : ['code' => 'free', 'severity' => 'info'];
$dacar_fb_display_code = isset($dacar_fb_display_status['code']) && is_string($dacar_fb_display_status['code'])
    ? $dacar_fb_display_status['code']
    : 'state_unavailable';
$status = isset($_GET['dacar_fb_license_status'])
    ? sanitize_key(wp_unslash($_GET['dacar_fb_license_status']))
    : '';
$dacar_fb_commercial_connection = \DacarDigital\FacturasBonitas\FB_Commercial_UI::snapshot();
$dacar_fb_labels = [
    'free' => _x('Free active', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'premium_connected' => _x('Service connected', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'premium_grace' => _x('Connection temporarily unavailable. New cloud PDFs are paused.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'payment_past_due' => _x('Payment pending for the previous licence.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_cancelled' => _x('License canceled', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_expired' => _x('License expired', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_suspended' => _x('License suspended', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_quarantined' => _x('License under review', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_revoked' => _x('License revoked', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'state_unavailable' => _x('Status unavailable; check the connection', 'plugin interface', 'dacar-digital-facturas-bonitas'),
];
$dacar_fb_notices = [
    'license_connected' => _x('License connected successfully.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_activation_failed' => _x('The license could not be activated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'entitlement_synced' => _x('Permissions synchronized.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'entitlement_sync_failed' => _x('Synchronization failed. The last valid state is kept.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'cerebro_base_url_missing' => _x('The connection to Facturas Bonitas is not configured.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_credentials_missing' => _x('No license is connected.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_deactivated' => _x('License disconnected from this website.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'license_deactivation_failed' => _x('Disconnection could not be confirmed. Credentials are kept so you can try again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
];
if (!$dacar_fb_connected && class_exists(\DacarDigital\FacturasBonitas\FB_Free_License_UI::class)) { \DacarDigital\FacturasBonitas\FB_Free_License_UI::form(); }
if ($dacar_fb_commercial_connection['visual'] && $dacar_fb_display_code === 'premium_connected') {
    $dacar_fb_labels['premium_connected'] = _x('Free visual access connected', 'plugin interface', 'dacar-digital-facturas-bonitas');
}
?>
<?php if (!$dacar_fb_connected) : ?><details class="dacar-fb-legacy-activation"><summary><?php echo esc_html__('Activar una licencia anterior', 'dacar-digital-facturas-bonitas'); ?></summary><?php endif; ?>

<div class="fb-layout">
    <div class="fb-card">
        <h2><?php echo esc_html_x('License', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>

        <?php if ($status !== '' && isset($dacar_fb_notices[$status])) : ?>
            <div class="notice <?php echo strpos($status, 'failed') !== false || strpos($status, 'missing') !== false ? 'notice-error' : 'notice-success'; ?> inline">
                <p><?php echo esc_html($dacar_fb_notices[$status]); ?></p>
            </div>
        <?php endif; ?>

        <table class="widefat striped dacar-fb-admin-max-760">
            <tbody>
                <tr>
                    <th scope="row"><?php echo esc_html_x('Status', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                    <td><strong><?php echo esc_html($dacar_fb_labels[$dacar_fb_display_code] ?? $dacar_fb_labels['state_unavailable']); ?></strong></td>
                </tr>
                <?php if ($dacar_fb_connected) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html_x('License', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                        <td><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::license_id()); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html_x('Website', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                        <td><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::domain()); ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php $dacar_fb_numbering_notice = \DacarDigital\FacturasBonitas\FB_Commercial_UI::numbering_notice(); ?>
        <?php if ($dacar_fb_numbering_notice !== '') : ?>
            <p class="fb-note"><?php echo esc_html($dacar_fb_numbering_notice); ?></p>
        <?php endif; ?>

        <?php if (!$dacar_fb_connected) : ?>
            <div class="notice notice-info inline dacar-fb-admin-license-block">
                <p><strong><?php echo esc_html_x('Before connecting to the cloud', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></strong></p>
                <p><?php echo esc_html_x('Minimal can create PDFs without a DACAR Digital account when numbering is local.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                <p><?php echo esc_html_x('Activating a previous licence sends its code, your store domain and technical identifiers. Once connected, optional cloud actions send the design assets and document data they require.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                <p>
                    <?php
                    printf(
                        /* translators: 1: terms URL, 2: privacy URL. */
                        wp_kses_post(_x('By clicking Activate license, you start this connection and accept the <a href="%1$s" target="_blank" rel="noopener noreferrer">terms of service</a>. See also the <a href="%2$s" target="_blank" rel="noopener noreferrer">privacy policy</a>.', 'plugin interface', 'dacar-digital-facturas-bonitas')),
                        esc_url('https://dacardigital.com/condiciones-generales-contratacion/'),
                        esc_url('https://dacardigital.com/politica-privacidad/')
                    );
                    ?>
                </p>
            </div>
            <form class="dacar-fb-admin-license-block" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="dacar_fb_license_activate">
                <?php wp_nonce_field('dacar_fb_license_activate'); ?>
                <label for="dacar_fb_activation_token"><strong><?php echo esc_html_x('Activation code', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></strong></label>
                <input id="dacar_fb_activation_token" name="dacar_fb_activation_token" type="password" class="regular-text" autocomplete="off" required>
                <?php submit_button(_x('Activate license', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'primary', 'submit', false); ?>
            </form>
        <?php else : ?>
            <form class="dacar-fb-admin-license-block" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="dacar_fb_license_activate">
                <?php wp_nonce_field('dacar_fb_license_activate'); ?>
                <label for="dacar_fb_activation_token"><strong><?php echo esc_html_x('Activation code', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></strong></label>
                <input id="dacar_fb_activation_token" name="dacar_fb_activation_token" type="password" class="regular-text" autocomplete="off" required pattern="fbman1:[A-Za-z0-9_-]+">
                <?php submit_button(_x('Activate license', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'secondary', 'submit', false); ?>
            </form>
            <p class="dacar-fb-admin-license-block">
                <?php echo esc_html_x('Disconnecting removes local credentials and permissions when the service confirms the operation. Your documents, numbering and local settings are kept.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
            </p>
            <div class="dacar-fb-admin-license-actions">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="dacar_fb_license_sync_entitlement">
                    <?php wp_nonce_field('dacar_fb_license_sync_entitlement'); ?>
                    <?php submit_button(_x('Synchronize', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'secondary', 'submit', false); ?>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="dacar_fb_license_deactivate">
                    <?php wp_nonce_field('dacar_fb_license_deactivate'); ?>
                    <?php submit_button(_x('Disconnect from this website', 'plugin interface', 'dacar-digital-facturas-bonitas'), 'delete', 'submit', false); ?>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!$dacar_fb_connected) : ?></details><?php endif; ?>
