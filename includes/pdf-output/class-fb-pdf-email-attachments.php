<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds the current order PDF to selected WooCommerce customer emails.
 */
class FB_PDF_Email_Attachments {

    public static function init(): void
    {
        add_filter('woocommerce_email_attachments', [__CLASS__, 'attach_invoice_pdf'], 10, 4);
    }

    public static function attach_invoice_pdf($attachments, $email_id = '', $order = null, $email = null)
    {
        if (!is_array($attachments)) {
            $attachments = [];
        }

        if (!self::should_attach_to_email((string) $email_id)) {
            return $attachments;
        }

        if (!$order instanceof \WC_Order) {
            return $attachments;
        }

        $invoice_path = class_exists(__NAMESPACE__ . '\\FB_PDF_Output_Locator')
            ? FB_PDF_Output_Locator::get_current_invoice_path($order)
            : '';
        $courtesy_path = class_exists(__NAMESPACE__ . '\\FB_Courtesy_Output_Locator')
            ? FB_Courtesy_Output_Locator::get_current_courtesy_document_path($order)
            : '';
        // Never guess which document is current if both output roots contain a PDF.
        if ($invoice_path !== '' && $courtesy_path !== '') {
            self::log('warning', 'email_document_output_ambiguous', [
                'order_id' => absint($order->get_id()),
                'email_id' => (string) $email_id,
            ]);
            return $attachments;
        }
        $is_courtesy = $courtesy_path !== '';
        $path = $is_courtesy ? $courtesy_path : $invoice_path;
        if ($path === '') {
            self::log('warning', 'email_document_attachment_missing', [
                'order_id' => absint($order->get_id()),
                'email_id' => (string) $email_id,
            ]);
            return $attachments;
        }

        if (!in_array($path, $attachments, true)) {
            $attachments[] = $path;
        }

        self::log('info', $is_courtesy ? 'email_courtesy_attachment_added' : 'email_invoice_attachment_added', [
            'order_id' => absint($order->get_id()),
            'email_id' => (string) $email_id,
        ]);

        return $attachments;
    }

    private static function should_attach_to_email(string $email_id): bool
    {
        $allowed = apply_filters('dacar_fb_pdf_email_attachment_email_ids', [
            'customer_completed_order',
        ]);

        if (!is_array($allowed)) {
            $allowed = ['customer_completed_order'];
        }

        $allowed = array_map('strval', $allowed);
        return in_array($email_id, $allowed, true);
    }

    private static function log(string $level, string $event, array $context = []): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            return;
        }

        FB_Logger::log($level, $event, $context);
    }
}
