<?php
if (!defined('ABSPATH')) { exit; }
if (!isset($commercial)) { return; }
$dacar_fb_balance = $commercial['balance'];
?>
<section class="fb-commercial-status" aria-label="<?php echo esc_attr_x('Bonitas cloud renders', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
    <dl class="fb-commercial-status__values">
        <div><dt>Bonitas</dt><dd><?php echo $commercial['visual']
            ? esc_html_x('Free visual access connected', 'plugin interface', 'dacar-digital-facturas-bonitas')
            : esc_html_x('See connection status', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dd></div>
        <?php if (is_array($dacar_fb_balance)) : ?>
        <div><dt><?php echo esc_html_x('Free renders available — this store', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dt><dd><?php echo esc_html((string) $dacar_fb_balance['included_remaining']); ?> / 10</dd></div>
        <div><dt><?php echo esc_html_x('Bonus renders available — shared account', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dt><dd><?php echo esc_html((string) $dacar_fb_balance['bonus_remaining']); ?></dd></div>
        <div><dt><?php echo esc_html_x('Free renders reserved — this store', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dt><dd><?php echo esc_html((string) $dacar_fb_balance['included_reserved']); ?></dd></div>
        <div><dt><?php echo esc_html_x('Monthly renewal', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dt><dd><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Commercial_UI::date_utc($dacar_fb_balance['period_end'])); ?></dd></div>
        <?php if (!empty($dacar_fb_balance['next_bonus_expires_at'])) : ?>
        <div><dt><?php echo esc_html_x('Next bonus lot expires (not all credits)', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></dt><dd><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Commercial_UI::date_utc($dacar_fb_balance['next_bonus_expires_at'])); ?></dd></div>
        <?php endif; ?>
        <?php endif; ?>
    </dl>
    <?php if (is_array($dacar_fb_balance)) : ?>
    <p><?php echo esc_html_x('Observed balance; reservations are excluded. The service checks availability for each operation.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?> <time><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Commercial_UI::date_utc($commercial['observed_at'])); ?></time></p>
    <?php if ($dacar_fb_balance['included_remaining'] === 0 && $dacar_fb_balance['bonus_remaining'] === 0) : ?>
    <p><?php echo esc_html_x('Your render balance is zero. You can choose Minimal in Invoices, wait for the monthly renewal or buy a render pack through your DACAR Digital account. Previews and downloads of existing PDFs do not use renders.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
    <?php endif; ?>
    <?php else : ?>
    <p><?php echo esc_html_x('Current render balance unavailable. This does not mean that your balance is zero.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
    <?php endif; ?>
    <a href="<?php echo esc_url('https://dacardigital.com/my-account/'); ?>"><?php echo esc_html_x('Manage render packs in your DACAR Digital account', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
    <?php if ($commercial['new_model'] && !$commercial['final_enabled']) : ?>
    <p><?php echo esc_html_x('New cloud PDFs are currently unavailable; check the connection status. This is separate from your balance.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
    <?php endif; ?>
</section>
