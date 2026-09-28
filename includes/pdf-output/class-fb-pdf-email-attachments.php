<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds the current order document PDF to selected WooCommerce customer emails.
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

        $resolved = self::resolve_current_document_attachment($order);
        $path = (string) ($resolved['path'] ?? '');
        $document_type = (string) ($resolved['document_type'] ?? 'invoice');
        if ($path === '') {
            $missing_event = $document_type === 'courtesy'
                ? 'email_courtesy_attachment_missing'
                : 'email_invoice_attachment_missing';
            self::log('warning', $missing_event, [
                'order_id' => absint($order->get_id()),
                'email_id' => (string) $email_id,
                'document_type' => $document_type,
            ]);
            return $attachments;
        }

        if (!in_array($path, $attachments, true)) {
            $attachments[] = $path;
        }

        $added_event = $document_type === 'courtesy'
            ? 'email_courtesy_attachment_added'
            : 'email_invoice_attachment_added';
        self::log('info', $added_event, [
            'order_id' => absint($order->get_id()),
            'email_id' => (string) $email_id,
            'document_type' => $document_type,
        ]);

        return $attachments;
    }

    /**
     * @return array{path:string,document_type:string}
     */
    private static function resolve_current_document_attachment(\WC_Order $order): array
    {
        $path = class_exists(__NAMESPACE__ . '\\FB_Document_Output_Facade')
            ? FB_Document_Output_Facade::attach($order)
            : '';

        $decision = class_exists(__NAMESPACE__ . '\\FB_Document_Policy')
            ? FB_Document_Policy::resolve_for_woocommerce(absint($order->get_id()))
            : [];
        $line = sanitize_key((string) ($decision['numbering_line'] ?? ''));
        $type = sanitize_key((string) ($decision['document_type'] ?? ''));
        $is_courtesy = in_array($line, ['free_cortesia', 'documento_cortesia', 'courtesy'], true)
            || $type === 'courtesy_document';

        if ($is_courtesy) {
            return [
                'path' => $path,
                'document_type' => 'courtesy',
            ];
        }

        return [
            'path' => $path,
            'document_type' => 'invoice',
        ];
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
