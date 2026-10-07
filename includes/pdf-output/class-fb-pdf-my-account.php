<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Exposes safe invoice downloads in WooCommerce customer account screens.
 */
class FB_PDF_My_Account {

    public static function init(): void
    {
        add_filter('woocommerce_my_account_my_orders_actions', [__CLASS__, 'add_order_action'], 10, 2);
        add_action('woocommerce_order_details_after_order_table', [__CLASS__, 'render_order_download'], 20, 1);
    }

    public static function add_order_action($actions, $order)
    {
        if (!is_array($actions)) {
            $actions = [];
        }

        if (!$order instanceof \WC_Order) {
            return $actions;
        }

        $document = self::resolve_current_document($order);
        if (empty($document)) {
            return $actions;
        }

        if ($document['type'] === 'courtesy') {
            $document_key = $document['document_key'];
            $actions['dacar_fb_view_courtesy_document'] = [
                'url' => self::get_courtesy_pdf_url($order, $document_key, 'inline'),
                'name' => __('View', 'dacar-digital-facturas-bonitas'),
            ];

            $actions['dacar_fb_download_courtesy_document'] = [
                'url' => self::get_courtesy_pdf_url($order, $document_key, 'attachment'),
                'name' => __('Download', 'dacar-digital-facturas-bonitas'),
            ];

            if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
                $print_url = FB_PDF_Print::get_courtesy_print_url($order, $document_key);
                if ($print_url !== '') {
                    $actions['dacar_fb_print_courtesy_document'] = [
                        'url' => $print_url,
                        'name' => __('Print', 'dacar-digital-facturas-bonitas'),
                    ];
                }
            }

            return $actions;
        }

        $actions['dacar_fb_view_invoice'] = [
            'url' => self::get_pdf_url($order, 'inline'),
            'name' => __('View invoice', 'dacar-digital-facturas-bonitas'),
        ];

        $actions['dacar_fb_download_invoice'] = [
            'url' => self::get_pdf_url($order, 'attachment'),
            'name' => __('Download', 'dacar-digital-facturas-bonitas'),
        ];

        if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
            $actions['dacar_fb_print_invoice'] = [
                'url' => FB_PDF_Print::get_print_url($order),
                'name' => __('Print', 'dacar-digital-facturas-bonitas'),
            ];
        }

        return $actions;
    }

    public static function render_order_download($order): void
    {
        if (!$order instanceof \WC_Order) {
            return;
        }

        $document = self::resolve_current_document($order);
        if (empty($document)) {
            return;
        }

        $is_courtesy = $document['type'] === 'courtesy';
        $document_key = $document['document_key'];
        $view_url = $is_courtesy
            ? self::get_courtesy_pdf_url($order, $document_key, 'inline')
            : self::get_pdf_url($order, 'inline');
        $download_url = $is_courtesy
            ? self::get_courtesy_pdf_url($order, $document_key, 'attachment')
            : self::get_pdf_url($order, 'attachment');
        if ($view_url === '' || $download_url === '') {
            return;
        }

        echo '<p class="fb-my-account-invoice-download">';
        echo '<a class="button" href="' . esc_url($view_url) . '" target="_blank" rel="noopener">';
        echo $is_courtesy
            ? esc_html__('View PDF', 'dacar-digital-facturas-bonitas')
            : esc_html__('View invoice', 'dacar-digital-facturas-bonitas');
        echo '</a>';
        echo ' ';
        echo '<a class="button" href="' . esc_url($download_url) . '">';
        echo $is_courtesy
            ? esc_html__('Download PDF', 'dacar-digital-facturas-bonitas')
            : esc_html__('Download invoice PDF', 'dacar-digital-facturas-bonitas');
        echo '</a>';
        if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
            $print_url = $is_courtesy
                ? FB_PDF_Print::get_courtesy_print_url($order, $document_key)
                : FB_PDF_Print::get_print_url($order);
            if ($print_url !== '') {
                echo ' ';
                echo '<a class="button" href="' . esc_url($print_url) . '" target="_blank" rel="noopener">';
                echo $is_courtesy
                    ? esc_html__('Print courtesy receipt', 'dacar-digital-facturas-bonitas')
                    : esc_html__('Print invoice', 'dacar-digital-facturas-bonitas');
                echo '</a>';
            }
        }
        echo '</p>';
    }

    /**
     * @return array{type:string,document_key:string}
     */
    private static function resolve_current_document(\WC_Order $order): array
    {
        if (!self::can_current_user_access_order($order)) {
            return [];
        }

        $document = class_exists(__NAMESPACE__ . '\\FB_Persisted_Document_Identity')
            ? FB_Persisted_Document_Identity::resolve($order)
            : [];
        $status = (string) ($document['status'] ?? 'none');
        if ($status !== 'resolved') {
            if ($status === 'ambiguous') {
                self::log('warning', 'my_account_document_identity_ambiguous', [
                    'order_id' => absint($order->get_id()),
                ]);
            }
            return [];
        }

        $type = sanitize_key((string) ($document['type'] ?? ''));
        if ($type === 'invoice') {
            return [
                'type' => 'invoice',
                'document_key' => '',
            ];
        }
        if ($type !== 'courtesy') {
            return [];
        }

        $document_key = trim(sanitize_text_field((string) ($document['document_key'] ?? '')));
        if ($document_key === '') {
            return [];
        }

        return [
            'type' => 'courtesy',
            'document_key' => $document_key,
        ];
    }

    private static function can_current_user_access_order(\WC_Order $order): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $order_id = absint($order->get_id());
        $current_user_id = get_current_user_id();
        return $order_id > 0
            && $current_user_id > 0
            && absint($order->get_user_id()) === $current_user_id;
    }

    private static function log(string $level, string $event, array $context = []): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log($level, $event, $context);
        }
    }

    private static function get_pdf_url(\WC_Order $order, string $disposition = 'inline'): string
    {
        $order_id = absint($order->get_id());
        if (!$order_id) {
            return '';
        }

        $disposition = $disposition === 'attachment' ? 'attachment' : 'inline';

        return add_query_arg(
            [
                'action' => 'dacar_fb_download_invoice',
                'order_id' => $order_id,
                'disposition' => $disposition,
                '_wpnonce' => wp_create_nonce('dacar_fb_download_invoice_' . $order_id),
            ],
            admin_url('admin-post.php')
        );
    }

    private static function get_courtesy_pdf_url(\WC_Order $order, string $document_key, string $disposition = 'inline'): string
    {
        $order_id = absint($order->get_id());
        $document_key = trim(sanitize_text_field($document_key));
        if (!$order_id || $document_key === '') {
            return '';
        }

        $disposition = $disposition === 'attachment' ? 'attachment' : 'inline';

        return add_query_arg(
            [
                'action' => 'dacar_fb_download_courtesy_document',
                'order_id' => $order_id,
                'document_key' => $document_key,
                'disposition' => $disposition,
                '_wpnonce' => wp_create_nonce('dacar_fb_download_courtesy_document_' . $order_id),
            ],
            admin_url('admin-post.php')
        );
    }
}
