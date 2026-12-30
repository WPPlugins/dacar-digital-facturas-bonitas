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

        $document = self::current_document($order);
        if ($document === []) {
            return $actions;
        }
        if ($document['type'] === 'courtesy') {
            $key = $document['key'];
            $actions['dacar_fb_view_courtesy_document'] = [
                'url' => self::get_courtesy_pdf_url($order, $key, 'inline'),
                'name' => _x('View receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ];
            $actions['dacar_fb_download_courtesy_document'] = [
                'url' => self::get_courtesy_pdf_url($order, $key, 'attachment'),
                'name' => _x('Download receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ];
            if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
                $actions['dacar_fb_print_courtesy_document'] = [
                    'url' => FB_PDF_Print::get_courtesy_print_url($order, $key),
                    'name' => _x('Print receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'),
                ];
            }
            return $actions;
        }

        $actions['dacar_fb_view_invoice'] = [
            'url' => self::get_pdf_url($order, 'inline'),
            'name' => _x('View invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        ];

        $actions['dacar_fb_download_invoice'] = [
            'url' => self::get_pdf_url($order, 'attachment'),
            'name' => _x('Download', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        ];

        if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
            $actions['dacar_fb_print_invoice'] = [
                'url' => FB_PDF_Print::get_print_url($order),
                'name' => _x('Print', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            ];
        }

        return $actions;
    }

    public static function render_order_download($order): void
    {
        if (!$order instanceof \WC_Order) {
            return;
        }

        $document = self::current_document($order);
        if ($document === []) {
            return;
        }
        if ($document['type'] === 'courtesy') {
            $key = $document['key'];
            $view_url = self::get_courtesy_pdf_url($order, $key, 'inline');
            $download_url = self::get_courtesy_pdf_url($order, $key, 'attachment');
            echo '<p class="fb-my-account-invoice-download">';
            echo '<a class="button" href="' . esc_url($view_url) . '" target="_blank" rel="noopener">';
            echo esc_html_x('View receipt', 'plugin interface', 'dacar-digital-facturas-bonitas');
            echo '</a> ';
            echo '<a class="button" href="' . esc_url($download_url) . '">';
            echo esc_html_x('Download receipt PDF', 'plugin interface', 'dacar-digital-facturas-bonitas');
            echo '</a>';
            if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
                $print_url = FB_PDF_Print::get_courtesy_print_url($order, $key);
                if ($print_url !== '') {
                    echo ' <a class="button" href="' . esc_url($print_url) . '" target="_blank" rel="noopener">';
                    echo esc_html_x('Print receipt', 'plugin interface', 'dacar-digital-facturas-bonitas');
                    echo '</a>';
                }
            }
            echo '</p>';
            return;
        }

        $view_url = self::get_pdf_url($order, 'inline');
        $download_url = self::get_pdf_url($order, 'attachment');
        if ($view_url === '' || $download_url === '') {
            return;
        }

        echo '<p class="fb-my-account-invoice-download">';
        echo '<a class="button" href="' . esc_url($view_url) . '" target="_blank" rel="noopener">';
        echo esc_html_x('View invoice', 'plugin interface', 'dacar-digital-facturas-bonitas');
        echo '</a>';
        echo ' ';
        echo '<a class="button" href="' . esc_url($download_url) . '">';
        echo esc_html_x('Download invoice PDF', 'plugin interface', 'dacar-digital-facturas-bonitas');
        echo '</a>';
        if (class_exists(__NAMESPACE__ . '\\FB_PDF_Print')) {
            $print_url = FB_PDF_Print::get_print_url($order);
            if ($print_url !== '') {
                echo ' ';
                echo '<a class="button" href="' . esc_url($print_url) . '" target="_blank" rel="noopener">';
                echo esc_html_x('Print invoice', 'plugin interface', 'dacar-digital-facturas-bonitas');
                echo '</a>';
            }
        }
        echo '</p>';
    }

    private static function current_document(\WC_Order $order): array
    {
        if (!is_user_logged_in()) {
            return [];
        }

        $order_id = absint($order->get_id());
        if (!$order_id) {
            return [];
        }

        $order = FB_Local_Emission_Store::order($order_id);
        $current_user_id = get_current_user_id();
        if (!$current_user_id || absint($order->get_user_id()) !== $current_user_id) {
            return [];
        }

        $invoice_path = class_exists(__NAMESPACE__ . '\\FB_PDF_Output_Locator')
            ? FB_PDF_Output_Locator::get_current_invoice_path($order)
            : '';
        $courtesy_path = class_exists(__NAMESPACE__ . '\\FB_Courtesy_Output_Locator')
            ? FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order)
            : '';
        if ($invoice_path !== '' && $courtesy_path !== '') {
            return [];
        }
        if ($invoice_path !== '') {
            return ['type' => 'invoice', 'key' => ''];
        }
        if ($courtesy_path === '' || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return [];
        }
        $reference = FB_Order_Meta::get($order, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        $key = is_array($reference) ? (string) ($reference['logical_key'] ?? '') : '';
        if ($key === '' && is_array($reference)) {
            $key = (string) ($reference['document_id'] ?? '');
        }
        return $key !== '' ? ['type' => 'courtesy', 'key' => $key] : [];
    }

    private static function get_courtesy_pdf_url(\WC_Order $order, string $document_key, string $disposition = 'inline'): string
    {
        $order_id = absint($order->get_id());
        if (!$order_id || $document_key === '') {
            return '';
        }
        return add_query_arg(
            [
                'action' => 'dacar_fb_download_courtesy_document',
                'order_id' => $order_id,
                'document_key' => $document_key,
                'disposition' => $disposition === 'attachment' ? 'attachment' : 'inline',
                '_wpnonce' => wp_create_nonce('dacar_fb_download_courtesy_document_' . $order_id),
            ],
            admin_url('admin-post.php')
        );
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
}
