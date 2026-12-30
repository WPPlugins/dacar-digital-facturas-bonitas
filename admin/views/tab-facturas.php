<?php
if (!defined('ABSPATH')) {
    exit;
}

$dacar_fb_settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : get_option('dacar_fb_settings', []);
$dacar_fb_settings = is_array($dacar_fb_settings) ? $dacar_fb_settings : [];
$dacar_fb_current_tier = class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)
    ? \DacarDigital\FacturasBonitas\FB_Plan::resolve_tier()
    : (class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get_plan_tier() : 'free');
$dacar_fb_is_free_tier = sanitize_key((string) $dacar_fb_current_tier) === 'free';
$dacar_fb_free_simplificada_series = 'FSFR/';
$dacar_fb_outside_spain = \DacarDigital\FacturasBonitas\FB_Store_Territory::resolve()['country'] !== 'ES';

$dacar_fb_numbering_defaults = [
    'simplificada' => [
        'prefix' => 'FS/',
        'padding' => 6,
    ],
];

$numbering = isset($dacar_fb_settings['numbering']) && is_array($dacar_fb_settings['numbering'])
    ? array_replace_recursive($dacar_fb_numbering_defaults, $dacar_fb_settings['numbering'])
    : $dacar_fb_numbering_defaults;

$dacar_fb_fiscal_defaults = [
    'country' => 'ES',
    'simplified_limit_mode' => 'general',
];
$dacar_fb_fiscal = isset($dacar_fb_settings['fiscal']) && is_array($dacar_fb_settings['fiscal'])
    ? array_replace_recursive($dacar_fb_fiscal_defaults, $dacar_fb_settings['fiscal'])
    : $dacar_fb_fiscal_defaults;
$dacar_fb_fiscal_country = strtoupper(sanitize_text_field((string) ($dacar_fb_fiscal['country'] ?? 'ES')));
if (preg_match('/^[A-Z]{2}$/', $dacar_fb_fiscal_country) !== 1) {
    $dacar_fb_fiscal_country = 'ES';
}
$dacar_fb_numbering_simple = $numbering['simplificada'];
$dacar_fb_normalize_numbering_length = static function ($value, int $min_digits = 1, int $max_digits = 12): int {
    return max($min_digits, min($max_digits, absint($value)));
};

$normalize_numbering_series = static function ($value, string $fallback = ''): string {
    $normalized = \DacarDigital\FacturasBonitas\FB_Numbering_Series::canonicalize($value, false);
    if (empty($normalized['ok'])) {
        $normalized = \DacarDigital\FacturasBonitas\FB_Numbering_Series::canonicalize($fallback, false);
    }
    return !empty($normalized['ok']) ? $normalized['prefix'] : '';
};

$build_numbering_preview = static function (array $numbering_line, int $min_digits = 1, bool $force_series = false) use ($dacar_fb_normalize_numbering_length, $normalize_numbering_series): string {
    $digit_length = $dacar_fb_normalize_numbering_length($numbering_line['padding'] ?? 4, $min_digits);
    $series = $force_series
        ? $normalize_numbering_series($numbering_line['prefix'] ?? '')
        : trim((string) ($numbering_line['prefix'] ?? ''));
    $year = (int) current_time('Y');
    $number = str_pad('1', $digit_length, '0', STR_PAD_LEFT);

    return $series . $number . '/' . $year;
};

$dacar_fb_simple_padding = $dacar_fb_normalize_numbering_length($dacar_fb_numbering_simple['padding'] ?? 6, 6);
$dacar_fb_numbering_simple['prefix'] = $dacar_fb_is_free_tier
    ? $dacar_fb_free_simplificada_series
    : $normalize_numbering_series($dacar_fb_numbering_simple['prefix'] ?? '', 'FS');
$dacar_fb_simple_preview = $build_numbering_preview(array_merge($dacar_fb_numbering_simple, ['padding' => $dacar_fb_simple_padding]), 6, true);
$dacar_fb_billing_ready = \DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready();
$dacar_fb_connected = \DacarDigital\FacturasBonitas\FB_Connection_Credentials_Store::has_credentials();
$dacar_fb_numbering_notice = \DacarDigital\FacturasBonitas\FB_Commercial_UI::numbering_notice();
?>

<div class="fb-layout fb-general-layout">
    <div class="fb-card fb-general-hero">
        <div class="fb-general-hero__copy">
            <span class="fb-general-badge"><?php echo esc_html_x('Invoices', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2 class="fb-general-hero__title"><?php echo esc_html_x('Invoices and numbering', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note fb-general-hero__note"><?php echo esc_html_x('Choose how Facturas Bonitas generates PDFs for your WooCommerce orders.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
        <?php if (!$dacar_fb_outside_spain) : ?>
        <div class="fb-general-hero__stats">
            <div class="fb-general-stat">
                <span class="fb-general-stat__label"><?php echo esc_html_x('Base series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                <strong class="fb-general-stat__value"><?php echo esc_html($dacar_fb_numbering_simple['prefix']); ?></strong>
                <span class="fb-general-stat__meta"><?php echo esc_html($dacar_fb_outside_spain ? _x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Simplified invoice', 'plugin interface', 'dacar-digital-facturas-bonitas')); ?></span>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <form method="post" class="fb-form fb-general-form dacar-fb-admin-margin-zero">
        <?php wp_nonce_field('dacar_fb_save_general_settings', 'dacar_fb_general_nonce'); ?>
        <?php if ($dacar_fb_numbering_notice !== '') : ?>
            <p class="fb-note"><?php echo esc_html($dacar_fb_numbering_notice); ?></p>
        <?php endif; ?>
        <?php if ($dacar_fb_connected) : ?>
            <?php
            $dacar_fb_numbering_state = \DacarDigital\FacturasBonitas\FB_Document_State_Coordinator::state();
            $dacar_fb_numbering_error = (string) ($dacar_fb_numbering_state['last_error_code'] ?? '');
            ?>
            <?php if ($dacar_fb_numbering_error === 'fb_numbering_transfer_issuer_required') : ?>
                <p class="notice notice-warning"><?php echo esc_html_x('Complete the issuer tax ID to transfer the invoice numbering.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php elseif ($dacar_fb_numbering_error === 'fb_numbering_transfer_reconciliation_required') : ?>
                <p class="notice notice-warning"><?php echo esc_html_x('Review the numbering history before issuing new documents from this series.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php endif; ?>
            <p>
                <label for="fb-pdf-output"><?php echo esc_html_x('PDF output for simplified invoices and courtesy receipts', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></label>
                <select id="fb-pdf-output" name="dacar_fb_settings[document][pdf_output]">
                    <option value="cloud" <?php selected($dacar_fb_settings['document']['pdf_output'] ?? 'cloud', 'cloud'); ?>><?php echo esc_html_x('Bonitas cloud', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                    <option value="minimal" <?php selected($dacar_fb_settings['document']['pdf_output'] ?? 'cloud', 'minimal'); ?>><?php echo esc_html_x('Minimal local PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></option>
                </select>
            </p>
        <?php endif; ?>

        <input type="hidden" name="dacar_fb_settings[fiscal][country]" value="<?php echo esc_attr($dacar_fb_fiscal_country); ?>">
        <input type="hidden" name="dacar_fb_settings[fiscal][simplified_limit_mode]" value="general">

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

        <div class="fb-card fb-general-wide-card fb-numbering-types-card">
            <h2><?php echo esc_html_x('Numbering and invoice types', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
            <p class="fb-note"><?php echo esc_html_x('Configure numbering for the document types available to this store.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>

            <div class="fb-phase-grid">
                <?php if ($dacar_fb_outside_spain) : ?>
                    <p class="fb-note"><a href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas&tab=documento-cortesia')); ?>"><?php echo esc_html_x('Configure courtesy receipts for this store', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a></p>
                <?php else : ?>
                <div class="fb-phase-card fb-phase-card--active">
                    <span class="fb-phase-badge fb-phase-badge--active"><?php echo esc_html_x('Current series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                    <h3><?php echo esc_html(_x('Simplified invoice', 'plugin interface', 'dacar-digital-facturas-bonitas')); ?></h3>
                    <p><?php echo esc_html_x('The store country determines the documents available for new orders.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                    <div class="fb-numbering-preview dacar-fb-admin-mb-12">
                        <span class="fb-numbering-preview__label"><?php echo esc_html_x('Recommended series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <p class="fb-note dacar-fb-admin-margin-zero"><?php echo esc_html($dacar_fb_is_free_tier ? _x('Use a short, distinct series. Letters only; the final slash is added automatically. Recommended example: FS/000001/2026.', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Use a short, distinct series. Letters only; the final slash is added automatically. Recommended example: FS/000001/2026.', 'plugin interface', 'dacar-digital-facturas-bonitas')); ?></p>
                    </div>
                    <div class="fb-field-grid">
                        <label class="dacar-fb-admin-field-stack">
                            <span><?php echo esc_html_x('Series', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <input type="text" name="dacar_fb_settings[numbering][simplificada][prefix]" value="<?php echo esc_attr($dacar_fb_numbering_simple['prefix']); ?>" class="fb-input" maxlength="16" autocomplete="off" spellcheck="false" <?php disabled($dacar_fb_is_free_tier); ?>>
                            <span class="description"><?php echo esc_html_x('A-Z, 0-9; you can add an optional second segment, for example FS/BYP/.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <?php if ($dacar_fb_is_free_tier) : ?>
                                <span class="fb-note"><?php echo esc_html_x('The local series is reserved to protect your numbering.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <?php endif; ?>
                        </label>
                        <label class="dacar-fb-admin-field-stack">
                            <span><?php echo esc_html_x('Number of digits', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <input type="number" min="6" max="12" name="dacar_fb_settings[numbering][simplificada][padding]" value="<?php echo esc_attr($dacar_fb_simple_padding); ?>" class="fb-input">
                        </label>
                    </div>
                    <div class="fb-numbering-preview">
                        <span class="fb-numbering-preview__label"><?php echo esc_html_x('Current preview', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <div class="fb-numbering-preview__value"><?php echo esc_html($dacar_fb_simple_preview); ?></div>
                        <p class="fb-numbering-preview__note"><?php
                        /* translators: %d: maximum total number of characters. */
                        echo esc_html(sprintf(_x('Maximum %d characters in total.', 'plugin interface', 'dacar-digital-facturas-bonitas'), $dacar_fb_simple_padding));
                        ?></p>
                    </div>
                    <p class="fb-note dacar-fb-admin-mt-12-mb-0"><?php echo esc_html_x('Minimal uses the numbering assigned to the document.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
                </div>

                <?php if ($dacar_fb_billing_ready) {
                    include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/numbering.php';
                } ?>
                <?php endif; ?>
            </div>
            <div class="dacar-fb-admin-actions-end fb-numbering-types-card__actions">
                <button type="submit" class="button button-primary"><?php echo esc_html_x('Save changes', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
            </div>
        </div>

    </form>
</div>
