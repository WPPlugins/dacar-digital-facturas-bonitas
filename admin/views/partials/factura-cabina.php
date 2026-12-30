<?php
if ( ! defined('ABSPATH') ) {
    exit;
}

$dacar_fb_can = static function ($canonical, $legacy = '') {
    if (!class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)) {
        return false;
    }

    if (\DacarDigital\FacturasBonitas\FB_Plan::can($canonical, true)) {
        return true;
    }

    return $legacy !== '' && \DacarDigital\FacturasBonitas\FB_Plan::can($legacy, true);
};
$dacar_fb_can_regenerate_single = isset($can_regenerate)
    ? (bool) $can_regenerate
    : $dacar_fb_can('pdf.regenerate_single', 'pdf_regenerate_single');

$dacar_fb_woo_pdf_available = function_exists('wc_get_order');
$dacar_fb_issued_reference = $lookup_issued_reference ?? '';
$dacar_fb_choose_kind = ($lookup_status ?? '') === 'choose_kind';
$dacar_fb_output_kind = isset($lookup_output_kind) && in_array((string) $lookup_output_kind, ['fiscal', 'courtesy'], true)
    ? (string) $lookup_output_kind
    : '';
$dacar_fb_is_courtesy_document = $dacar_fb_output_kind === 'courtesy';
$dacar_fb_courtesy_document_key = '';
if ($dacar_fb_is_courtesy_document && !empty($lookup_order_id) && class_exists('\\DacarDigital\\FacturasBonitas\\FB_Order_Meta')) {
    $dacar_fb_courtesy_reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($lookup_order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
    if (is_array($dacar_fb_courtesy_reference) && !empty($dacar_fb_courtesy_reference['logical_key'])) {
        $dacar_fb_courtesy_document_key = (string) $dacar_fb_courtesy_reference['logical_key'];
    }
}
if ($dacar_fb_courtesy_document_key === '' && $dacar_fb_is_courtesy_document && $dacar_fb_issued_reference !== '') {
    $dacar_fb_courtesy_document_key = $dacar_fb_issued_reference;
}
$dacar_fb_pdf_view_url = !empty($pdf_url) ? add_query_arg('disposition', 'inline', $pdf_url) : '';
$dacar_fb_pdf_embed_url = $dacar_fb_pdf_view_url !== '' ? $dacar_fb_pdf_view_url . '#toolbar=0&navpanes=0&scrollbar=0' : '';
$dacar_fb_pdf_download_url = !empty($pdf_url) ? add_query_arg('disposition', 'attachment', $pdf_url) : '';
$dacar_fb_pdf_print_url = '';
if (!empty($lookup_order_id) && $pdf_url !== '' && class_exists('\\DacarDigital\\FacturasBonitas\\FB_PDF_Print')) {
    $dacar_fb_pdf_print_url = $dacar_fb_is_courtesy_document
        ? \DacarDigital\FacturasBonitas\FB_PDF_Print::get_courtesy_print_url($lookup_order_id, $dacar_fb_courtesy_document_key)
        : \DacarDigital\FacturasBonitas\FB_PDF_Print::get_print_url($lookup_order_id);
    if ($dacar_fb_pdf_print_url !== '' && $dacar_fb_issued_reference !== '') {
        $dacar_fb_pdf_print_url = add_query_arg('dacar_fb_issued_reference', rawurlencode($dacar_fb_issued_reference), $dacar_fb_pdf_print_url);
    }
}
$pdf_resend_url = '';
if (!empty($lookup_order_id) && class_exists('\\DacarDigital\\FacturasBonitas\\FB_PDF_Admin_Resend')) {
    $pdf_resend_url = $dacar_fb_is_courtesy_document
        ? \DacarDigital\FacturasBonitas\FB_PDF_Admin_Resend::get_courtesy_resend_url($lookup_order_id, $dacar_fb_courtesy_document_key)
        : \DacarDigital\FacturasBonitas\FB_PDF_Admin_Resend::get_resend_url($lookup_order_id);
}
$dacar_fb_lookup_reference_value = isset($lookup_reference) && $lookup_reference !== ''
    ? (string) $lookup_reference
    : (!empty($lookup_order_id) ? (string) $lookup_order_id : '');
$dacar_fb_lookup_loaded_label = isset($lookup_display_reference) && $lookup_display_reference !== ''
    ? (string) $lookup_display_reference
    : $dacar_fb_lookup_reference_value;
$dacar_fb_left_title = $dacar_fb_is_courtesy_document ? _x('Invoice workspace', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Invoice workspace', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_left_note = $dacar_fb_is_courtesy_document
    ? _x('Load an issued courtesy receipt in the A4 viewer. You can download or print it without leaving this screen.', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Load an issued invoice in the A4 viewer. You can download or print it without leaving this screen.', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_field_label = _x('Document number or order ID', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_load_button = _x('Load document', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_viewer_kicker = $dacar_fb_is_courtesy_document ? _x('Document', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Invoice', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_viewer_title = $dacar_fb_is_courtesy_document ? _x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Issued invoice', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_viewer_loaded_note = $dacar_fb_is_courtesy_document
    ? sprintf(
        /* translators: %s: courtesy document reference. */
        _x('Courtesy receipt %s loaded in DIN A4 at 2/3 scale.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        $dacar_fb_lookup_loaded_label
    )
    : sprintf(
        /* translators: %s: invoice reference. */
        _x('Invoice %s loaded in DIN A4 at 2/3 scale.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        $dacar_fb_lookup_loaded_label
    );
$dacar_fb_viewer_empty_note = $dacar_fb_is_courtesy_document
    ? _x('Load a document to view it here without leaving this screen.', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Load an invoice to view it here without leaving this screen.', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_viewer_aria_label = $dacar_fb_is_courtesy_document
    ? _x('Courtesy receipt viewer at A4 scale', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('Invoice viewer at A4 scale', 'plugin interface', 'dacar-digital-facturas-bonitas');
$dacar_fb_iframe_title = $dacar_fb_is_courtesy_document
    ? sprintf(
        /* translators: %s: courtesy document reference. */
        _x('Courtesy receipt %s', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        $dacar_fb_lookup_loaded_label
    )
    : sprintf(
        /* translators: %s: invoice reference. */
        _x('Invoice %s', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        $dacar_fb_lookup_loaded_label
    );
$dacar_fb_actions_title = $dacar_fb_is_courtesy_document ? _x('Document actions', 'plugin interface', 'dacar-digital-facturas-bonitas') : _x('Invoice actions', 'plugin interface', 'dacar-digital-facturas-bonitas');
$email_confirm = $dacar_fb_is_courtesy_document
    ? _x('The courtesy receipt will be resent to the order billing email address. Continue?', 'plugin interface', 'dacar-digital-facturas-bonitas')
    : _x('The invoice will be resent to the order billing email address. Continue?', 'plugin interface', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-pdf-dashboard">
    <div class="fb-pdf-base-grid fb-pdf-base-grid--invoice">
        <section class="fb-card fb-pdf-card fb-pdf-card--primary">
            <span class="fb-pdf-block-kicker"><?php echo esc_html_x('Basic workflow', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2><?php echo esc_html($dacar_fb_left_title); ?></h2>
            <?php if (!$dacar_fb_woo_pdf_available) : ?>
                <p class="fb-note"><?php echo esc_html_x('WooCommerce is inactive. You can still use manual WordPress documents.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php else : ?>
                <form method="post" class="fb-form fb-pdf-order-form dacar-fb-admin-mt-0">
                    <?php wp_nonce_field('dacar_fb_lookup_action', 'dacar_fb_lookup_nonce'); ?>
                    <?php if ($dacar_fb_can_regenerate_single) { wp_nonce_field('dacar_fb_regenerate_invoice', 'dacar_fb_regen_nonce'); } ?>
                    <input type="hidden" name="facturas_view" value="cabina">
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina')); ?>">
                    <p class="fb-note"><?php echo esc_html($dacar_fb_left_note); ?></p>
                    <label>
                        <span><?php echo esc_html($dacar_fb_field_label); ?></span><br>
                        <input type="text" name="dacar_fb_lookup_invoice_reference" value="<?php echo esc_attr($dacar_fb_lookup_reference_value); ?>" placeholder="<?php echo esc_attr($dacar_fb_is_courtesy_document ? 'DCFR/0003/2026' : 'FN/000029/2026'); ?>" required>
                    </label>
                    <div class="fb-pdf-action-row">
                        <button type="submit" class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" data-fb-loading-label="<?php echo esc_attr_x('Loading...', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>"><?php echo esc_html($dacar_fb_load_button); ?></button>
                        <?php if ($dacar_fb_choose_kind) : ?>
                            <button type="submit" class="button button-secondary" name="dacar_fb_cabina_kind" value="fiscal"><?php echo esc_html_x('Invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                            <button type="submit" class="button button-secondary" name="dacar_fb_cabina_kind" value="courtesy"><?php echo esc_html_x('Courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                        <?php endif; ?>
                        <?php if (!$dacar_fb_is_courtesy_document && $dacar_fb_can_regenerate_single && !empty($lookup_success) && !empty($lookup_order_id)) : ?>
                            <button type="submit"
                                    class="button button-secondary fb-pdf-action-button fb-pdf-action-button--secondary"
                                    name="action"
                                    value="dacar_fb_regenerate_invoice"
                                    data-fb-confirm-message="<?php echo esc_attr(\DacarDigital\FacturasBonitas\FB_Commercial_UI::regeneration_notice()); ?>"
                                    formaction="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                                    formmethod="post"
                                    data-fb-loading-label="<?php echo esc_attr_x('Regenerating...', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>"><?php echo esc_html_x('Regenerate PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                        <?php endif; ?>
                    </div>
                    <?php if ($dacar_fb_can_regenerate_single) : ?>
                        <p class="fb-note"><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Commercial_UI::regeneration_notice()); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($pdf_notice)) : ?>
                        <?php
                        $dacar_fb_notice_class = 'notice-info';
                        if (!empty($pdf_notice_type) && $pdf_notice_type === 'success') {
                            $dacar_fb_notice_class = 'notice-success';
                        } elseif (!empty($pdf_notice_type) && $pdf_notice_type === 'error') {
                            $dacar_fb_notice_class = 'notice-error';
                        }
                        ?>
                        <div class="notice <?php echo esc_attr($dacar_fb_notice_class); ?> dacar-fb-admin-mt-12">
                            <p><?php echo esc_html($pdf_notice); ?></p>
                        </div>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>

        <aside class="fb-card fb-pdf-card fb-pdf-a4-card" aria-label="<?php echo esc_attr($dacar_fb_viewer_aria_label); ?>">
            <span class="fb-pdf-block-kicker"><?php echo esc_html($dacar_fb_viewer_kicker); ?></span>
            <h2><?php echo esc_html($dacar_fb_viewer_title); ?></h2>
            <?php if ($dacar_fb_pdf_embed_url !== '') : ?>
                <p class="fb-note"><?php echo esc_html($dacar_fb_viewer_loaded_note); ?></p>
            <?php else : ?>
                <p class="fb-note"><?php echo esc_html($dacar_fb_viewer_empty_note); ?></p>
            <?php endif; ?>
            <div class="fb-pdf-a4-stage <?php echo $dacar_fb_pdf_embed_url !== '' ? 'is-loaded' : ''; ?>">
                <div class="fb-pdf-a4-sheet <?php echo $dacar_fb_pdf_embed_url !== '' ? 'fb-pdf-a4-sheet--viewer' : ''; ?>">
                    <?php if ($dacar_fb_pdf_embed_url !== '') : ?>
                        <iframe class="fb-pdf-a4-frame" src="<?php echo esc_url($dacar_fb_pdf_embed_url); ?>" title="<?php echo esc_attr($dacar_fb_iframe_title); ?>"></iframe>
                    <?php else : ?>
                        <div class="fb-pdf-a4-header">
                            <strong><?php echo esc_html_x('Invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></strong>
                            <span><?php echo esc_html_x('FN/000001/2026', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                        <div class="fb-pdf-a4-meta">
                            <span><?php echo esc_html_x('Issuer', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <span><?php echo esc_html_x('Customer', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                        <div class="fb-pdf-a4-lines">
                            <span></span>
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                        <div class="fb-pdf-a4-total">
                            <span><?php echo esc_html_x('Invoice total', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                            <strong>30,00 €</strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="fb-pdf-a4-action-card">
                <strong><?php echo esc_html($dacar_fb_actions_title); ?></strong>
                <div class="fb-pdf-a4-actions">
                    <?php if ($dacar_fb_pdf_print_url !== '') : ?>
                        <a class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" href="<?php echo esc_url($dacar_fb_pdf_print_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html_x('Print', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
                    <?php else : ?>
                        <button type="button" class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" disabled><?php echo esc_html_x('Print', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                    <?php endif; ?>
                    <?php if ($dacar_fb_pdf_download_url !== '') : ?>
                        <a class="button button-secondary fb-pdf-action-button fb-pdf-action-button--secondary" href="<?php echo esc_url($dacar_fb_pdf_download_url); ?>"><?php echo esc_html_x('Download', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
                    <?php else : ?>
                        <button type="button" class="button button-secondary fb-pdf-action-button fb-pdf-action-button--secondary" disabled><?php echo esc_html_x('Download', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                    <?php endif; ?>
<?php if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) { include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/cabina-resend.php'; } ?>
                </div>
            </div>
        </aside>
    </div>
</div>
