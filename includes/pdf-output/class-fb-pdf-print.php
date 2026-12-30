<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lightweight print view for the current invoice PDF.
 */
class FB_PDF_Print {

    public static function init(): void
    {
        add_action('admin_post_dacar_fb_print_invoice', [__CLASS__, 'render_print_view']);
        add_action('admin_post_dacar_fb_print_courtesy_document', [__CLASS__, 'render_courtesy_print_view']);
    }

    public static function get_print_url($order_or_id): string
    {
        $order_id = $order_or_id instanceof \WC_Order ? absint($order_or_id->get_id()) : absint($order_or_id);
        if (!$order_id) {
            return '';
        }

        return add_query_arg(
            [
                'action' => 'dacar_fb_print_invoice',
                'order_id' => $order_id,
                '_wpnonce' => wp_create_nonce('dacar_fb_print_invoice_' . $order_id),
            ],
            admin_url('admin-post.php')
        );
    }

    public static function get_courtesy_print_url($order_or_id, string $document_key = ''): string
    {
        $order_id = $order_or_id instanceof \WC_Order ? absint($order_or_id->get_id()) : absint($order_or_id);
        if (!$order_id || $document_key === '') {
            return '';
        }

        return add_query_arg(
            [
                'action' => 'dacar_fb_print_courtesy_document',
                'order_id' => $order_id,
                'document_key' => $document_key,
                '_wpnonce' => wp_create_nonce('dacar_fb_print_courtesy_document_' . $order_id),
            ],
            admin_url('admin-post.php')
        );
    }

    public static function render_print_view(): void
    {
        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';

        if (!$order_id || !wp_verify_nonce($nonce, 'dacar_fb_print_invoice_' . $order_id)) {
            self::fail(403);
        }

        $order = class_exists(__NAMESPACE__ . '\\FB_Order_Meta') ? FB_Order_Meta::get_order($order_id) : null;
        if (!$order instanceof \WC_Order || !self::can_current_user_access_order($order)) {
            self::fail(404);
        }

        if (!class_exists(__NAMESPACE__ . '\\FB_PDF_Output_Locator')) {
            self::fail(404);
        }

        $issued_reference = FB_Admin::requested_issued_pdf_reference();
        $path = $issued_reference !== ''
            ? FB_Admin::get_issued_cabina_path($order_id, 'fiscal', $issued_reference)
            : FB_PDF_Output_Locator::get_current_invoice_path($order);
        if ($path === '') {
            self::fail(404);
        }

        $download_url = add_query_arg(
            [
                'action' => 'dacar_fb_download_invoice',
                'order_id' => $order_id,
                'disposition' => 'inline',
                '_wpnonce' => wp_create_nonce('dacar_fb_download_invoice_' . $order_id),
            ],
            admin_url('admin-post.php')
        );

        if ($issued_reference !== '') {
            $download_url = add_query_arg('dacar_fb_issued_reference', rawurlencode($issued_reference), $download_url);
        }
        $attachment_url = add_query_arg(
            [
                'disposition' => 'attachment',
            ],
            $download_url
        );

        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html_x('Print invoice', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></title>
            <?php self::print_assets(); ?>
        </head>
        <body>
            <div class="fb-print-toolbar">
                <button type="button" id="fb-print-button"><?php echo esc_html_x('Print', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                <a href="<?php echo esc_url($download_url); ?>" target="_blank" rel="noopener"><?php echo esc_html_x('View PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
                <a href="<?php echo esc_url($attachment_url); ?>"><?php echo esc_html_x('Download PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
            </div>
            <iframe id="fb-print-frame" class="fb-print-frame" src="<?php echo esc_url($download_url); ?>"></iframe>
        </body>
        </html>
        <?php
        exit;
    }

    public static function render_courtesy_print_view(): void
    {
        $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        $document_key = isset($_GET['document_key']) ? sanitize_text_field(wp_unslash($_GET['document_key'])) : '';

        if (!$order_id || !wp_verify_nonce($nonce, 'dacar_fb_print_courtesy_document_' . $order_id)) {
            self::fail(403);
        }

        $order = class_exists(__NAMESPACE__ . '\\FB_Order_Meta') ? FB_Order_Meta::get_order($order_id) : null;
        if (!$order instanceof \WC_Order || !self::can_current_user_access_order($order)) {
            self::fail(404);
        }

        $issued_reference = FB_Admin::requested_issued_pdf_reference();
        if (!class_exists(__NAMESPACE__ . '\\FB_Courtesy_Output_Locator')
            || ($issued_reference === '' && !self::courtesy_document_key_matches($order_id, $document_key))) {
            self::fail(404);
        }

        $path = $issued_reference !== ''
            ? FB_Admin::get_issued_cabina_path($order_id, 'courtesy', $issued_reference)
            : FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order);
        if ($path === '') {
            self::fail(404);
        }

        $download_url = add_query_arg(
            [
                'action' => 'dacar_fb_download_courtesy_document',
                'order_id' => $order_id,
                'document_key' => $document_key,
                'disposition' => 'inline',
                '_wpnonce' => wp_create_nonce('dacar_fb_download_courtesy_document_' . $order_id),
            ],
            admin_url('admin-post.php')
        );

        if ($issued_reference !== '') {
            $download_url = add_query_arg('dacar_fb_issued_reference', rawurlencode($issued_reference), $download_url);
        }
        $attachment_url = add_query_arg(
            [
                'disposition' => 'attachment',
            ],
            $download_url
        );

        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        ?>
        <!doctype html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title><?php echo esc_html_x('Print courtesy receipt', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></title>
            <?php self::print_assets(); ?>
        </head>
        <body>
            <div class="fb-print-toolbar">
                <button type="button" id="fb-print-button"><?php echo esc_html_x('Print', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></button>
                <a href="<?php echo esc_url($download_url); ?>" target="_blank" rel="noopener"><?php echo esc_html_x('View PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
                <a href="<?php echo esc_url($attachment_url); ?>"><?php echo esc_html_x('Download PDF', 'plugin interface', 'dacar-digital-facturas-bonitas'); ?></a>
            </div>
            <iframe id="fb-print-frame" class="fb-print-frame" src="<?php echo esc_url($download_url); ?>"></iframe>
        </body>
        </html>
        <?php
        exit;
    }

    private static function print_assets(): void
    {
        $style_relative = 'assets/css/pdf-print-window.css';
        $script_relative = 'assets/js/pdf-print-window.js';
        $style_path = DACAR_FACTURAS_BONITAS_PATH . $style_relative;
        $script_path = DACAR_FACTURAS_BONITAS_PATH . $script_relative;
        $fallback_version = defined('DACAR_FACTURAS_BONITAS_VERSION') ? DACAR_FACTURAS_BONITAS_VERSION : null;
        $style_version = is_file($style_path) ? filemtime($style_path) : $fallback_version;
        $script_version = is_file($script_path) ? filemtime($script_path) : $fallback_version;

        wp_register_style(
            'dacar-fb-pdf-print-window',
            DACAR_FACTURAS_BONITAS_URL . $style_relative,
            [],
            $style_version
        );
        wp_register_script(
            'dacar-fb-pdf-print-window',
            DACAR_FACTURAS_BONITAS_URL . $script_relative,
            [],
            $script_version,
            false
        );

        wp_enqueue_style('dacar-fb-pdf-print-window');
        wp_enqueue_script('dacar-fb-pdf-print-window');
        wp_print_styles('dacar-fb-pdf-print-window');
        wp_print_scripts('dacar-fb-pdf-print-window');
    }

    private static function can_current_user_access_order(\WC_Order $order): bool
    {
        if (current_user_can('manage_options') || current_user_can('manage_woocommerce') || current_user_can('edit_shop_orders')) {
            return true;
        }

        if (!is_user_logged_in()) {
            return false;
        }

        $current_user_id = get_current_user_id();
        return $current_user_id > 0 && absint($order->get_user_id()) === $current_user_id;
    }

    private static function courtesy_document_key_matches(int $order_id, string $document_key): bool
    {
        $document_key = trim(sanitize_text_field($document_key));
        if ($document_key === '' || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return false;
        }

        $reference = FB_Order_Meta::get($order_id, '_dacar_fb_courtesy_document_output_reference_v1', true, []);
        if (!is_array($reference) || empty($reference)) {
            return false;
        }

        foreach (['logical_key', 'document_id'] as $key) {
            if (!empty($reference[$key]) && (string) $reference[$key] === $document_key) {
                return true;
            }
        }

        return false;
    }

    private static function fail(int $status_code): void
    {
        status_header($status_code);
        nocache_headers();
        exit;
    }
}
