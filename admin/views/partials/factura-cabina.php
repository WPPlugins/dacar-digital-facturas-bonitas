<?php
if ( ! defined('ABSPATH') ) {
    exit;
}

$woo_pdf_available = function_exists('wc_get_order');
$output_kind = isset($lookup_output_kind) && in_array((string) $lookup_output_kind, ['fiscal', 'courtesy'], true)
    ? (string) $lookup_output_kind
    : '';
$is_courtesy_document = $output_kind === 'courtesy';
$courtesy_document_key = '';
if ($is_courtesy_document && !empty($lookup_order_id) && class_exists('\\DacarDigital\\FacturasBonitas\\FB_Order_Meta')) {
    $courtesy_reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($lookup_order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
    if (is_array($courtesy_reference) && !empty($courtesy_reference['logical_key'])) {
        $courtesy_document_key = (string) $courtesy_reference['logical_key'];
    }
}
$pdf_view_url = !empty($pdf_url) ? add_query_arg('disposition', 'inline', $pdf_url) : '';
$pdf_embed_url = $pdf_view_url !== '' ? $pdf_view_url . '#toolbar=0&navpanes=0&scrollbar=0' : '';
$pdf_download_url = !empty($pdf_url) ? add_query_arg('disposition', 'attachment', $pdf_url) : '';
$pdf_print_url = '';
if (!empty($lookup_order_id) && class_exists('\\DacarDigital\\FacturasBonitas\\FB_PDF_Print')) {
    $pdf_print_url = $is_courtesy_document
        ? \DacarDigital\FacturasBonitas\FB_PDF_Print::get_courtesy_print_url($lookup_order_id, $courtesy_document_key)
        : \DacarDigital\FacturasBonitas\FB_PDF_Print::get_print_url($lookup_order_id);
}
$lookup_reference_value = isset($lookup_reference) && $lookup_reference !== ''
    ? (string) $lookup_reference
    : (!empty($lookup_order_id) ? (string) $lookup_order_id : '');
$lookup_loaded_label = isset($lookup_display_reference) && $lookup_display_reference !== ''
    ? (string) $lookup_display_reference
    : $lookup_reference_value;
$left_title = $is_courtesy_document ? __('Operativa documental', 'dacar-digital-facturas-bonitas') : __('Operativa por factura', 'dacar-digital-facturas-bonitas');
$left_note = $is_courtesy_document
    ? __('Carga un documento de cortesía emitido en el visor A4. Desde ahí puedes descargarlo o imprimirlo sin salir del panel.', 'dacar-digital-facturas-bonitas')
    : __('Carga una factura emitida en el visor A4. Desde ahí puedes descargarla o imprimirla sin salir del panel.', 'dacar-digital-facturas-bonitas');
$field_label = $is_courtesy_document ? __('Nº de documento', 'dacar-digital-facturas-bonitas') : __('Nº de factura', 'dacar-digital-facturas-bonitas');
$load_button = $is_courtesy_document ? __('Cargar documento', 'dacar-digital-facturas-bonitas') : __('Cargar factura', 'dacar-digital-facturas-bonitas');
$viewer_kicker = $is_courtesy_document ? __('Documento', 'dacar-digital-facturas-bonitas') : __('Factura', 'dacar-digital-facturas-bonitas');
$viewer_title = $is_courtesy_document ? __('Documento de cortesía', 'dacar-digital-facturas-bonitas') : __('Factura emitida', 'dacar-digital-facturas-bonitas');
$viewer_loaded_note = $is_courtesy_document
    ? sprintf(
        /* translators: %s: courtesy document reference. */
        __('Documento de cortesía %s cargado en DIN A4 a escala 2/3.', 'dacar-digital-facturas-bonitas'),
        $lookup_loaded_label
    )
    : sprintf(
        /* translators: %s: invoice reference. */
        __('Factura %s cargada en DIN A4 a escala 2/3.', 'dacar-digital-facturas-bonitas'),
        $lookup_loaded_label
    );
$viewer_empty_note = $is_courtesy_document
    ? __('Carga un documento para verlo aquí sin salir del panel.', 'dacar-digital-facturas-bonitas')
    : __('Carga una factura para verla aquí sin salir del panel.', 'dacar-digital-facturas-bonitas');
$viewer_aria_label = $is_courtesy_document
    ? __('Vista documental de documento de cortesía a escala A4', 'dacar-digital-facturas-bonitas')
    : __('Vista documental de factura a escala A4', 'dacar-digital-facturas-bonitas');
$iframe_title = $is_courtesy_document
    ? sprintf(
        /* translators: %s: courtesy document reference. */
        __('Documento de cortesía %s', 'dacar-digital-facturas-bonitas'),
        $lookup_loaded_label
    )
    : sprintf(
        /* translators: %s: invoice reference. */
        __('Factura %s', 'dacar-digital-facturas-bonitas'),
        $lookup_loaded_label
    );
$actions_title = $is_courtesy_document ? __('Acciones del documento', 'dacar-digital-facturas-bonitas') : __('Acciones de factura', 'dacar-digital-facturas-bonitas');
?>

<div class="fb-layout fb-pdf-dashboard">
    <div class="fb-pdf-base-grid fb-pdf-base-grid--invoice">
        <section class="fb-card fb-pdf-card fb-pdf-card--primary">
            <span class="fb-pdf-block-kicker"><?php esc_html_e('Ciclo base', 'dacar-digital-facturas-bonitas'); ?></span>
            <h2><?php echo esc_html($left_title); ?></h2>
            <?php if (!$woo_pdf_available) : ?>
                <p class="fb-note"><?php esc_html_e('WooCommerce no está activo. Puedes seguir usando documentos manuales de WordPress.', 'dacar-digital-facturas-bonitas'); ?></p>
            <?php else : ?>
                <form method="post" class="fb-form fb-pdf-order-form dacar-fb-admin-mt-0">
                    <?php wp_nonce_field('dacar_fb_lookup_action', 'dacar_fb_lookup_nonce'); ?>
                    <input type="hidden" name="facturas_view" value="cabina">
                    <input type="hidden" name="redirect_to" value="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina')); ?>">
                    <p class="fb-note"><?php echo esc_html($left_note); ?></p>
                    <label>
                        <span><?php echo esc_html($field_label); ?></span><br>
                        <input type="text" name="dacar_fb_lookup_invoice_reference" value="<?php echo esc_attr($lookup_reference_value); ?>" placeholder="<?php echo esc_attr($is_courtesy_document ? 'DCFR/0003/2026' : 'FN/000029/2026'); ?>" required>
                    </label>
                    <div class="fb-pdf-action-row">
                        <button type="submit" class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" data-fb-loading-label="<?php esc_attr_e('Cargando...', 'dacar-digital-facturas-bonitas'); ?>"><?php echo esc_html($load_button); ?></button>
                    </div>
                    <?php if (!empty($pdf_notice)) : ?>
                        <?php
                        $notice_class = 'notice-info';
                        if (!empty($pdf_notice_type) && $pdf_notice_type === 'success') {
                            $notice_class = 'notice-success';
                        } elseif (!empty($pdf_notice_type) && $pdf_notice_type === 'error') {
                            $notice_class = 'notice-error';
                        }
                        ?>
                        <div class="notice <?php echo esc_attr($notice_class); ?> dacar-fb-admin-mt-12">
                            <p><?php echo esc_html($pdf_notice); ?></p>
                        </div>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </section>

        <aside class="fb-card fb-pdf-card fb-pdf-a4-card" aria-label="<?php echo esc_attr($viewer_aria_label); ?>">
            <span class="fb-pdf-block-kicker"><?php echo esc_html($viewer_kicker); ?></span>
            <h2><?php echo esc_html($viewer_title); ?></h2>
            <?php if ($pdf_embed_url !== '') : ?>
                <p class="fb-note"><?php echo esc_html($viewer_loaded_note); ?></p>
            <?php else : ?>
                <p class="fb-note"><?php echo esc_html($viewer_empty_note); ?></p>
            <?php endif; ?>
            <div class="fb-pdf-a4-stage <?php echo $pdf_embed_url !== '' ? 'is-loaded' : ''; ?>">
                <div class="fb-pdf-a4-sheet <?php echo $pdf_embed_url !== '' ? 'fb-pdf-a4-sheet--viewer' : ''; ?>">
                    <?php if ($pdf_embed_url !== '') : ?>
                        <iframe class="fb-pdf-a4-frame" src="<?php echo esc_url($pdf_embed_url); ?>" title="<?php echo esc_attr($iframe_title); ?>"></iframe>
                    <?php else : ?>
                        <div class="fb-pdf-a4-header">
                            <strong><?php esc_html_e('FACTURA', 'dacar-digital-facturas-bonitas'); ?></strong>
                            <span><?php esc_html_e('FN/000001/2026', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                        <div class="fb-pdf-a4-meta">
                            <span><?php esc_html_e('Emisor', 'dacar-digital-facturas-bonitas'); ?></span>
                            <span><?php esc_html_e('Cliente', 'dacar-digital-facturas-bonitas'); ?></span>
                        </div>
                        <div class="fb-pdf-a4-lines">
                            <span></span>
                            <span></span>
                            <span></span>
                            <span></span>
                        </div>
                        <div class="fb-pdf-a4-total">
                            <span><?php esc_html_e('Total factura', 'dacar-digital-facturas-bonitas'); ?></span>
                            <strong>30,00 €</strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="fb-pdf-a4-action-card">
                <strong><?php echo esc_html($actions_title); ?></strong>
                <div class="fb-pdf-a4-actions">
                    <?php if ($pdf_print_url !== '') : ?>
                        <a class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" href="<?php echo esc_url($pdf_print_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Imprimir', 'dacar-digital-facturas-bonitas'); ?></a>
                    <?php else : ?>
                        <button type="button" class="button button-primary fb-dacar-primary-button fb-pdf-action-button fb-pdf-action-button--primary" disabled><?php esc_html_e('Imprimir', 'dacar-digital-facturas-bonitas'); ?></button>
                    <?php endif; ?>
                    <?php if ($pdf_download_url !== '') : ?>
                        <a class="button button-secondary fb-pdf-action-button fb-pdf-action-button--secondary" href="<?php echo esc_url($pdf_download_url); ?>"><?php esc_html_e('Descargar', 'dacar-digital-facturas-bonitas'); ?></a>
                    <?php else : ?>
                        <button type="button" class="button button-secondary fb-pdf-action-button fb-pdf-action-button--secondary" disabled><?php esc_html_e('Descargar', 'dacar-digital-facturas-bonitas'); ?></button>
                    <?php endif; ?>
                </div>
            </div>
        </aside>
    </div>
</div>
