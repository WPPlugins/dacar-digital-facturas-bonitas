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
        $document_type = (string) ($resolved['document_type'] ?? '');
        $status = (string) ($resolved['status'] ?? 'none');
        if ($path === '') {
            $missing_event = $status === 'ambiguous'
                ? 'email_document_identity_ambiguous'
                : 'email_document_attachment_missing';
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
     * @return array{path:string,document_type:string,status:string}
     */
    private static function resolve_current_document_attachment(\WC_Order $order): array
    {
        // Generation may have persisted the PDF through another order instance.
        // Read persisted metadata without changing the shared email order object.
        $persisted_order = clone $order;
        $persisted_order->read_meta_data(true);

        $document = class_exists(__NAMESPACE__ . '\\FB_Persisted_Document_Identity')
            ? FB_Persisted_Document_Identity::resolve($persisted_order)
            : [];
        $status = sanitize_key((string) ($document['status'] ?? 'none'));
        if ($status !== 'resolved') {
            return [
                'path' => '',
                'document_type' => '',
                'status' => $status === 'ambiguous' ? 'ambiguous' : 'none',
            ];
        }

        $type = sanitize_key((string) ($document['type'] ?? ''));
        $path = is_string($document['path'] ?? null) ? (string) $document['path'] : '';
        if (!in_array($type, ['invoice', 'courtesy'], true) || $path === '') {
            return [
                'path' => '',
                'document_type' => '',
                'status' => 'none',
            ];
        }

        return [
            'path' => $path,
            'document_type' => $type,
            'status' => 'resolved',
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
