<?php
if (!defined('ABSPATH')) {
    exit;
}

$can_simple_listing = isset($can_simple_listing)
    ? (bool) $can_simple_listing
    : (
        class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)
        && \DacarDigital\FacturasBonitas\FB_Plan::can('pdf.simple_listing', true)
    );
$facturas_view = isset($facturas_view) && in_array($facturas_view, ['emitidas', 'cabina'], true)
    ? $facturas_view
    : 'cabina';
if ($facturas_view === 'emitidas' && !$can_simple_listing) {
    $facturas_view = 'cabina';
}

$page_count = is_array($rows) ? count($rows) : 0;
$range_start = $total_rows > 0 ? (($current_page - 1) * $limit) + 1 : 0;
$range_end = $total_rows > 0 ? min($total_rows, $range_start + $page_count - 1) : 0;

$fb_customer_name = static function ($order): string {
    if (!$order) {
        return '-';
    }

    $name = trim((string) $order->get_formatted_billing_full_name());
    if ($name !== '') {
        return $name;
    }

    $company = trim((string) $order->get_billing_company());
    return $company !== '' ? $company : '-';
};
?>

<div class="wrap fb-wrap fb-issued-page">
    <header class="fb-issued-hero">
        <div>
            <span class="fb-pdf-block-kicker"><?php esc_html_e('Gestión documental Free', 'dacar-digital-facturas-bonitas'); ?></span>
            <h1><?php esc_html_e('Documentos', 'dacar-digital-facturas-bonitas'); ?></h1>
            <p><?php esc_html_e('Consulta documentos emitidos y trabaja con la cabina A4 sin salir de WordPress.', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
    </header>

    <h2 class="nav-tab-wrapper fb-issued-tabs" aria-label="<?php esc_attr_e('Vistas de documentos', 'dacar-digital-facturas-bonitas'); ?>">
        <a class="nav-tab <?php echo $facturas_view === 'cabina' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina')); ?>">
            <?php esc_html_e('Cabina A4', 'dacar-digital-facturas-bonitas'); ?>
        </a>
        <?php if ($can_simple_listing) : ?>
            <a class="nav-tab <?php echo $facturas_view === 'emitidas' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=emitidas')); ?>">
                <?php esc_html_e('Documentos emitidos', 'dacar-digital-facturas-bonitas'); ?>
            </a>
        <?php endif; ?>
    </h2>

    <section class="fb-issued-shell">
        <?php if ($facturas_view === 'cabina') : ?>
            <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/partials/factura-cabina.php'; ?>
        <?php else : ?>
            <section class="fb-issued-table-card">
                <div class="fb-issued-table-card__head">
                    <div>
                        <span class="fb-pdf-block-kicker"><?php esc_html_e('Listado simple', 'dacar-digital-facturas-bonitas'); ?></span>
                        <h2><?php esc_html_e('Documentos localizados', 'dacar-digital-facturas-bonitas'); ?></h2>
                    </div>
                    <span class="fb-issued-count">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: first visible document, 2: last visible document, 3: total documents. */
                            __('%1$d–%2$d de %3$d', 'dacar-digital-facturas-bonitas'),
                            $range_start,
                            $range_end,
                            $total_rows
                        ));
                        ?>
                    </span>
                </div>

                <table class="widefat striped fb-issued-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Documento', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th><?php esc_html_e('Pedido', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th><?php esc_html_e('Fecha', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th><?php esc_html_e('Cliente', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th><?php esc_html_e('Acciones', 'dacar-digital-facturas-bonitas'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr>
                            <td colspan="5" class="fb-issued-empty"><?php esc_html_e('Todavía no hay documentos emitidos con PDF disponible.', 'dacar-digital-facturas-bonitas'); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $row_order_id = absint($row['order_id'] ?? 0);
                            $order = function_exists('wc_get_order') ? wc_get_order($row_order_id) : null;
                            $dacar_fb_output_kind = ($row['output_kind'] ?? '') === 'courtesy' ? 'courtesy' : 'fiscal';
                            $dacar_fb_document_reference = trim((string) ($row['document_reference'] ?? ''));
                            $dacar_fb_document_reference = $dacar_fb_document_reference !== '' ? $dacar_fb_document_reference : '#' . $row_order_id;
                            $dacar_fb_document_key = trim((string) ($row['document_key'] ?? ''));
                            $dacar_fb_base_url = '';
                            if ($dacar_fb_output_kind === 'courtesy' && $dacar_fb_document_key !== '') {
                                $dacar_fb_base_url = add_query_arg(
                                    [
                                        'action' => 'dacar_fb_download_courtesy_document',
                                        'order_id' => $row_order_id,
                                        'document_key' => $dacar_fb_document_key,
                                        '_wpnonce' => wp_create_nonce('dacar_fb_download_courtesy_document_' . $row_order_id),
                                    ],
                                    admin_url('admin-post.php')
                                );
                            } elseif ($dacar_fb_output_kind === 'fiscal') {
                                $dacar_fb_base_url = add_query_arg(
                                    [
                                        'action' => 'dacar_fb_download_invoice',
                                        'order_id' => $row_order_id,
                                        '_wpnonce' => wp_create_nonce('dacar_fb_download_invoice_' . $row_order_id),
                                    ],
                                    admin_url('admin-post.php')
                                );
                            }
                            $view_url = $dacar_fb_base_url !== '' ? add_query_arg('disposition', 'inline', $dacar_fb_base_url) : '';
                            $download_url = $dacar_fb_base_url !== '' ? add_query_arg('disposition', 'attachment', $dacar_fb_base_url) : '';
                            $timestamp = absint($row['timestamp'] ?? 0);
                            $date_label = $timestamp > 0
                                ? wp_date(get_option('date_format'), $timestamp)
                                : '-';
                            $order_label = $order && method_exists($order, 'get_order_number')
                                ? '#' . $order->get_order_number()
                                : '#' . $row_order_id;
                            $order_edit_url = $order && method_exists($order, 'get_edit_order_url')
                                ? $order->get_edit_order_url()
                                : '';
                            ?>
                            <tr>
                                <td>
                                    <strong class="fb-issued-table__invoice"><?php echo esc_html($dacar_fb_document_reference); ?></strong>
                                    <span class="fb-issued-document-type fb-issued-document-type--<?php echo esc_attr($dacar_fb_output_kind); ?>">
                                        <?php echo esc_html($dacar_fb_output_kind === 'courtesy' ? __('Cortesía', 'dacar-digital-facturas-bonitas') : __('Factura', 'dacar-digital-facturas-bonitas')); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($order_edit_url !== '') : ?>
                                        <a href="<?php echo esc_url($order_edit_url); ?>"><?php echo esc_html($order_label); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($order_label); ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($date_label); ?></td>
                                <td><?php echo esc_html($fb_customer_name($order)); ?></td>
                                <td>
                                    <div class="fb-issued-row-actions">
                                        <?php if ($dacar_fb_base_url !== '') : ?>
                                            <a class="button button-secondary fb-issued-icon-button" href="<?php echo esc_url($view_url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Ver', 'dacar-digital-facturas-bonitas'); ?></a>
                                            <a class="button button-secondary fb-issued-icon-button" href="<?php echo esc_url($download_url); ?>"><?php esc_html_e('Descargar', 'dacar-digital-facturas-bonitas'); ?></a>
                                        <?php else : ?>
                                            <span class="fb-issued-action-unavailable"><?php esc_html_e('Descarga no disponible', 'dacar-digital-facturas-bonitas'); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </section>

            <?php if ($total_pages > 1) : ?>
                <nav class="fb-issued-pagination" aria-label="<?php esc_attr_e('Paginación de documentos', 'dacar-digital-facturas-bonitas'); ?>">
                    <?php
                    $previous_url = add_query_arg(
                        [
                            'page' => 'facturas-bonitas-pdfs',
                            'facturas_view' => 'emitidas',
                            'paged' => max(1, $current_page - 1),
                        ],
                        admin_url('admin.php')
                    );
                    $next_url = add_query_arg(
                        [
                            'page' => 'facturas-bonitas-pdfs',
                            'facturas_view' => 'emitidas',
                            'paged' => min($total_pages, $current_page + 1),
                        ],
                        admin_url('admin.php')
                    );
                    ?>
                    <a class="button button-secondary" href="<?php echo esc_url($previous_url); ?>" <?php echo $current_page <= 1 ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php esc_html_e('Anterior', 'dacar-digital-facturas-bonitas'); ?></a>
                    <span><?php echo esc_html(sprintf(
                        /* translators: 1: current page, 2: total pages. */
                        __('Página %1$d de %2$d', 'dacar-digital-facturas-bonitas'),
                        $current_page,
                        $total_pages
                    )); ?></span>
                    <a class="button button-secondary" href="<?php echo esc_url($next_url); ?>" <?php echo $current_page >= $total_pages ? 'aria-disabled="true" tabindex="-1"' : ''; ?>><?php esc_html_e('Siguiente', 'dacar-digital-facturas-bonitas'); ?></a>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
