<?php
if ( ! defined('ABSPATH') ) {
    exit;
}

\DacarDigital\FacturasBonitas\FB_Commercial_UI::refresh();

$fb_pdf_can = static function ($canonical, $legacy = '') {
    if (!class_exists(\DacarDigital\FacturasBonitas\FB_Plan::class)) {
        return false;
    }

    if (\DacarDigital\FacturasBonitas\FB_Plan::can($canonical, true)) {
        return true;
    }

    return $legacy !== '' && \DacarDigital\FacturasBonitas\FB_Plan::can($legacy, true);
};
$can_bulk_regenerate = $can_zip_selected = $can_zip_filtered = $can_logs_export = false;
$can_version_download = $can_version_restore = false;
$can_invoice_filters = false;
if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) {
    include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/listing-context.php';
}
$dacar_fb_can_global_listing = \DacarDigital\FacturasBonitas\FB_Module_Access::billing('pdf.global_listing');
$dacar_fb_facturas_view = $dacar_fb_can_global_listing && ($dacar_fb_facturas_view ?? '') === 'emitidas' ? 'emitidas' : 'cabina';

$status_labels = [
    'generated' => _x('Generated', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'pending'   => _x('Pending', 'plugin interface', 'dacar-digital-facturas-bonitas'),
    'error'     => _x('Issue', 'plugin interface', 'dacar-digital-facturas-bonitas'),
];

$month_options = ['all' => _x('All', 'plugin interface', 'dacar-digital-facturas-bonitas')];
for ($dacar_fb_i = 0; $dacar_fb_i < 6; $dacar_fb_i++) {
    $dacar_fb_value = gmdate('Y-m', strtotime("-{$dacar_fb_i} months"));
    $month_options[$dacar_fb_value] = $dacar_fb_value;
}

$status = $filters['status'] ?? 'all';
$month = $filters['month'] ?? gmdate('Y-m');
$dacar_fb_order_id = $filters['order_id'] ?? 0;
$invoice_reference = $filters['invoice_reference'] ?? '';
$display_date_time_format = 'd/m/Y H:i';

$dacar_fb_commercial = \DacarDigital\FacturasBonitas\FB_Commercial_UI::snapshot();
$dacar_fb_current_plan = $dacar_fb_commercial['billing'] === 'unavailable' ? '—' : ucfirst($dacar_fb_commercial['billing']);
$dacar_fb_month_label = $month_options[$month] ?? $month;
$dacar_fb_zip_status_label = _x('Inactive', 'plugin interface', 'dacar-digital-facturas-bonitas');
if ($can_zip_selected && $can_zip_filtered) {
    $dacar_fb_zip_status_label = _x('Complete', 'plugin interface', 'dacar-digital-facturas-bonitas');
} elseif ($can_zip_selected || $can_zip_filtered) {
    $dacar_fb_zip_status_label = _x('Partial', 'plugin interface', 'dacar-digital-facturas-bonitas');
}
$log_export_url = $can_logs_export
    ? wp_nonce_url(
        add_query_arg('action', 'dacar_fb_export_pdf_log', admin_url('admin-post.php')),
        'dacar_fb_export_pdf_log'
    )
    : '';
$dacar_fb_page_count = is_array($rows) ? count($rows) : 0;
$dacar_fb_range_start = $total_rows > 0 ? (($current_page - 1) * $limit) + 1 : 0;
$dacar_fb_range_end = $total_rows > 0 ? min($total_rows, $dacar_fb_range_start + $dacar_fb_page_count - 1) : 0;

$dacar_fb_status_counts = [
    'generated' => 0,
    'pending' => 0,
    'error' => 0,
];
foreach ((array) $rows as $dacar_fb_metric_row) {
    $dacar_fb_metric_status = $dacar_fb_metric_row['status'] ?? '';
    if (isset($dacar_fb_status_counts[$dacar_fb_metric_status])) {
        $dacar_fb_status_counts[$dacar_fb_metric_status]++;
    }
}

$dacar_fb_invoice_number_for_row = static function (array $dacar_fb_row) {
    $row_order_id = absint($dacar_fb_row['order_id'] ?? 0);
    if (($dacar_fb_row['output_kind'] ?? '') === 'courtesy') {
        $reference = trim((string) ($dacar_fb_row['document_reference'] ?? ''));
        return $reference !== '' ? $reference : '#' . $row_order_id;
    }
    if (!$row_order_id || !class_exists('\\DacarDigital\\FacturasBonitas\\FB_Order_Meta')) {
        return $row_order_id ? '#' . $row_order_id : '-';
    }

    $reference = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($row_order_id, '_dacar_fb_document_output_reference_v1', true, []);
    if (is_array($reference) && !empty($reference['document_id'])) {
        return (string) $reference['document_id'];
    }

    $legacy = \DacarDigital\FacturasBonitas\FB_Order_Meta::get($row_order_id, '_dacar_fb_invoice_number', true, '');
    if (is_string($legacy) && $legacy !== '') {
        return $legacy;
    }

    return '#' . $row_order_id;
};

$dacar_fb_customer_name_for_order = static function ($row_order_id) {
    $row_order_id = absint($row_order_id);
    if (!$row_order_id || !function_exists('wc_get_order')) {
        return '-';
    }

    $order = wc_get_order($row_order_id);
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
            <span class="fb-pdf-block-kicker"><?php
            /* translators: %s: current plan name. */
            echo esc_html(sprintf(_x('Current plan: %s', 'plugin interface', 'dacar-digital-facturas-bonitas'), $dacar_fb_current_plan));
            ?></span>
            <h1><?php echo esc_html_x('Documents', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h1>
            <p><?php echo esc_html_x('Browse issued documents and use the A4 workspace without leaving this screen.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></p>
        </div>
    </header>

    <h2 class="nav-tab-wrapper fb-issued-tabs" aria-label="<?php echo esc_attr_x('Document views', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
        <a class="nav-tab <?php echo $dacar_fb_facturas_view === 'cabina' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=cabina')); ?>">
            <?php echo esc_html_x('A4 workspace', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
        </a>
        <?php if ($dacar_fb_can_global_listing) : ?>
            <a class="nav-tab <?php echo $dacar_fb_facturas_view === 'emitidas' ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=facturas-bonitas-pdfs&facturas_view=emitidas')); ?>">
                <?php echo esc_html_x('Issued documents', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
            </a>
        <?php endif; ?>
    </h2>

    <section class="fb-issued-shell">

        <?php if ($dacar_fb_facturas_view === 'cabina') : ?>
            <?php include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/partials/factura-cabina.php'; ?>
        <?php else : ?>

        <div class="fb-issued-metrics" aria-label="<?php echo esc_attr_x('Issued document summary', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
            <article class="fb-issued-metric">
                <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html((string) $total_rows); ?></strong>
                    <em><?php echo $can_invoice_filters ? esc_html_x('Documents in view', 'plugin interface', 'dacar-digital-facturas-bonitas') : esc_html_x('Documents in view', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></em>
                </div>
            </article>
            <article class="fb-issued-metric">
                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html((string) $dacar_fb_status_counts['generated']); ?></strong>
                    <em><?php echo esc_html_x('Generated in this view', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></em>
                </div>
            </article>
            <article class="fb-issued-metric">
                <span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html($dacar_fb_month_label); ?></strong>
                    <em><?php echo esc_html_x('Active period', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></em>
                </div>
            </article>
            <article class="fb-issued-metric">
                <span class="dashicons dashicons-archive" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html($dacar_fb_zip_status_label); ?></strong>
                    <em><?php echo esc_html_x('ZIP and manifest', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></em>
                </div>
            </article>
        </div>

        <?php if (!empty($bulk_notice)) : ?>
            <?php $dacar_fb_bulk_class = $bulk_notice_type === 'error' ? 'notice-error' : 'notice-success'; ?>
            <div class="notice <?php echo esc_attr($dacar_fb_bulk_class); ?>">
                <p><?php echo esc_html($bulk_notice); ?></p>
            </div>
        <?php endif; ?>

        <?php if (!empty($restore_notice)) : ?>
            <?php $dacar_fb_restore_class = $restore_notice_type === 'error' ? 'notice-error' : 'notice-success'; ?>
            <div class="notice <?php echo esc_attr($dacar_fb_restore_class); ?>">
                <p><?php echo esc_html($restore_notice); ?></p>
            </div>
        <?php endif; ?>

<?php if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) { include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/filters.php'; } ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="fb-issued-workspace">
<?php if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) { include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/listing.php'; } ?>
            <section class="fb-issued-table-card">
                <div class="fb-issued-table-card__head">
                    <div>
                        <span class="fb-pdf-block-kicker"><?php echo esc_html_x('List', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <h2 id="fb-issued-documents-title"><?php echo esc_html_x('Located documents', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></h2>
                    </div>
                    <span class="fb-issued-count"><?php
                    /* translators: %d: number of invoices displayed on the current page. */
                    echo esc_html(sprintf(_x('%d on screen', 'plugin interface', 'dacar-digital-facturas-bonitas'), $dacar_fb_page_count));
                    ?></span>
                </div>

                <div class="fb-issued-table-scroll" role="region" aria-labelledby="fb-issued-documents-title" tabindex="0">
                <table class="fb-issued-table">
                    <thead>
                        <tr>
                            <th class="fb-issued-table__check"><?php if ($can_bulk_regenerate || $can_zip_selected) : ?><input type="checkbox" data-fb-pdf-select-all><?php endif; ?></th>
                            <th class="fb-issued-table__document"><?php echo esc_html_x('Document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th class="fb-issued-table__order"><?php echo esc_html_x('Order', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th class="fb-issued-table__date"><?php echo esc_html_x('Date', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th class="fb-issued-table__customer"><?php echo esc_html_x('Customer', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th class="fb-issued-table__status"><?php echo esc_html_x('Status', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                            <th class="fb-issued-table__actions"><?php echo esc_html_x('Actions', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr>
                            <td colspan="7" class="fb-issued-empty"><?php echo esc_html_x('No results for the current filters.', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($rows as $dacar_fb_row) : ?>
                            <?php
                            $row_order_id = absint($dacar_fb_row['order_id'] ?? 0);
                            $dacar_fb_timestamp = !empty($dacar_fb_row['timestamp'])
                                ? date_i18n($display_date_time_format, (int) $dacar_fb_row['timestamp'])
                                : '-';
                            $status_key = $dacar_fb_row['status'];
                            $dacar_fb_status_label = $status_labels[$status_key] ?? $status_key;
                            $dacar_fb_invoice_number = $dacar_fb_invoice_number_for_row($dacar_fb_row);
                            $dacar_fb_customer_name = $dacar_fb_customer_name_for_order($row_order_id);
                            $is_courtesy = ($dacar_fb_row['output_kind'] ?? '') === 'courtesy';
                            $dacar_fb_document_key = trim((string) ($dacar_fb_row['document_key'] ?? ''));
                            $dacar_fb_download_url = '';
                            if (!$is_courtesy || $dacar_fb_document_key !== '') {
                                $dacar_fb_download_args = [
                                    'action' => $is_courtesy ? 'dacar_fb_download_courtesy_document' : 'dacar_fb_download_invoice',
                                    'order_id' => $row_order_id,
                                    'disposition' => 'attachment',
                                    '_wpnonce' => wp_create_nonce(($is_courtesy ? 'dacar_fb_download_courtesy_document_' : 'dacar_fb_download_invoice_') . $row_order_id),
                                ];
                                if ($is_courtesy) {
                                    $dacar_fb_download_args['document_key'] = $dacar_fb_document_key;
                                }
                                $dacar_fb_download_url = add_query_arg($dacar_fb_download_args, admin_url('admin-post.php'));
                            }
                            $dacar_fb_view_url = $dacar_fb_download_url !== '' ? add_query_arg('disposition', 'inline', $dacar_fb_download_url) : '';
                            $dacar_fb_regen_url = wp_nonce_url(
                                add_query_arg(
                                    [
                                        'action' => 'dacar_fb_regenerate_invoice',
                                        'order_id' => $row_order_id,
                                        'redirect_to' => admin_url('admin.php?page=facturas-bonitas-pdfs'),
                                    ],
                                    admin_url('admin-post.php')
                                ),
                                'dacar_fb_regenerate_invoice'
                            );
                            $resend_url = '';
                            if (!$is_courtesy && class_exists('DacarDigital\\FacturasBonitas\\FB_PDF_Admin_Resend')) {
                                $resend_url = \DacarDigital\FacturasBonitas\FB_PDF_Admin_Resend::get_resend_url($row_order_id);
                            }
                            ?>
                            <tr>
                                <td class="fb-issued-table__check"><?php if (!$is_courtesy && ($can_bulk_regenerate || $can_zip_selected)) : ?><input type="checkbox" class="fb-pdf-row" name="dacar_fb_bulk_order_ids[]" value="<?php echo esc_attr($row_order_id); ?>"><?php endif; ?></td>
                                <td class="fb-issued-table__invoice"><?php echo esc_html($dacar_fb_invoice_number); ?><?php if ($is_courtesy) : ?> <span class="fb-issued-document-type fb-issued-document-type--courtesy"><?php echo esc_html_x('Courtesy', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span><?php endif; ?></td>
                                <td><?php echo esc_html((string) $row_order_id); ?></td>
                                <td class="fb-issued-table__date"><?php echo esc_html($dacar_fb_timestamp); ?></td>
                                <td class="fb-issued-table__customer"><span class="fb-issued-customer-name" title="<?php echo esc_attr($dacar_fb_customer_name); ?>"><?php echo esc_html($dacar_fb_customer_name); ?></span></td>
                                <td><span class="fb-issued-status fb-issued-status--<?php echo esc_attr($status_key); ?>"><?php echo esc_html($dacar_fb_status_label); ?></span></td>
                                <td>
                                    <div class="fb-issued-row-actions">
                                        <?php if ($dacar_fb_view_url !== '' && $status_key === 'generated') : ?>
                                        <a class="fb-issued-icon-button" href="<?php echo esc_url($dacar_fb_view_url); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr_x('View document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>" aria-label="<?php echo esc_attr_x('View document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
                                            <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                                        </a>
                                        <a class="fb-issued-icon-button" href="<?php echo esc_url($dacar_fb_download_url); ?>" title="<?php echo esc_attr_x('Download document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>" aria-label="<?php echo esc_attr_x('Download document', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
                                            <span class="dashicons dashicons-download" aria-hidden="true"></span>
                                        </a>
                                        <?php endif; ?>
                                        <?php if (!$is_courtesy && \DacarDigital\FacturasBonitas\FB_Orchestrator::can_regenerate_invoice($row_order_id)) : ?>
                                            <a class="fb-issued-icon-button" href="<?php echo esc_url($dacar_fb_regen_url); ?>" data-fb-confirm-navigation data-fb-confirm-message="<?php echo esc_attr(\DacarDigital\FacturasBonitas\FB_Commercial_UI::regeneration_notice()); ?>" title="<?php echo esc_attr_x('Regenerate invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>" aria-label="<?php echo esc_attr_x('Regenerate invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
                                                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                            </a>
                                        <?php endif; ?>
<?php if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) { include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/row-actions.php'; } ?>

                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </section>

            <p class="fb-note"><?php echo esc_html(\DacarDigital\FacturasBonitas\FB_Commercial_UI::regeneration_notice()); ?></p>
<?php if (\DacarDigital\FacturasBonitas\FB_Module_Access::billing_ready()) { include \DacarDigital\FacturasBonitas\FB_Billing_Module::root() . 'admin/billing/views/tools.php'; } ?>
        </form>

        <?php if (empty($filters['invoice_reference_active']) && empty($filters['order_id']) && $total_pages > 1) : ?>
            <?php
            $dacar_fb_base_args = [
                'page' => 'facturas-bonitas-pdfs',
                'facturas_view' => 'emitidas',
                'month' => $month,
                'status' => $status,
                'limit' => $filters['limit'],
            ];
            $dacar_fb_first_url = add_query_arg(array_merge($dacar_fb_base_args, ['paged' => 1]), admin_url('admin.php'));
            $dacar_fb_last_url = add_query_arg(array_merge($dacar_fb_base_args, ['paged' => $total_pages]), admin_url('admin.php'));
            $dacar_fb_prev_page = max(1, $current_page - 1);
            $dacar_fb_next_page = min($total_pages, $current_page + 1);
            $dacar_fb_prev_url = add_query_arg(array_merge($dacar_fb_base_args, ['paged' => $dacar_fb_prev_page]), admin_url('admin.php'));
            $dacar_fb_next_url = add_query_arg(array_merge($dacar_fb_base_args, ['paged' => $dacar_fb_next_page]), admin_url('admin.php'));
            ?>
            <nav class="fb-issued-pagination" aria-label="<?php echo esc_attr_x('Issued invoice pagination', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>">
                <span><?php
                /* translators: 1: first invoice shown, 2: last invoice shown, 3: total invoices. */
                echo esc_html(sprintf(_x('Showing %1$d-%2$d of %3$d invoices', 'plugin interface', 'dacar-digital-facturas-bonitas'), $dacar_fb_range_start, $dacar_fb_range_end, $total_rows));
                ?></span>
                <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="fb-issued-page-jump">
                    <input type="hidden" name="page" value="facturas-bonitas-pdfs">
                    <input type="hidden" name="facturas_view" value="emitidas">
                    <input type="hidden" name="month" value="<?php echo esc_attr($month); ?>">
                    <input type="hidden" name="status" value="<?php echo esc_attr($status); ?>">
                    <input type="hidden" name="limit" value="<?php echo esc_attr($filters['limit']); ?>">
                    <label>
                        <span><?php echo esc_html_x('Go to page', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></span>
                        <input type="number" name="paged" min="1" max="<?php echo esc_attr($total_pages); ?>" value="<?php echo esc_attr($current_page); ?>">
                    </label>
                    <button type="submit" class="button button-secondary"><?php echo esc_html_x('Go', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                </form>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_fb_first_url); ?>" <?php echo $current_page <= 1 ? 'aria-disabled="true"' : ''; ?>>
                    <?php echo esc_html_x('First', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                </a>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_fb_prev_url); ?>" <?php echo $current_page <= 1 ? 'aria-disabled="true"' : ''; ?>>
                    <?php echo esc_html_x('Previous', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                </a>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_fb_next_url); ?>" <?php echo $current_page >= $total_pages ? 'aria-disabled="true"' : ''; ?>>
                    <?php echo esc_html_x('Next', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                </a>
                <a class="button button-secondary" href="<?php echo esc_url($dacar_fb_last_url); ?>" <?php echo $current_page >= $total_pages ? 'aria-disabled="true"' : ''; ?>>
                    <?php echo esc_html_x('Last', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?>
                </a>
            </nav>
        <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
