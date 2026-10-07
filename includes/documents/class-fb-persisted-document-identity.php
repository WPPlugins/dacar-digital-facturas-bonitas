<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolves the immutable identity of an already persisted order document.
 */
final class FB_Persisted_Document_Identity
{
    /**
     * @param mixed $order_or_id
     * @return array{status:string,type:string,path:string,document_key:string,evidence_source:string,reason:string}
     */
    public static function resolve($order_or_id): array
    {
        $order = self::resolve_order($order_or_id);
        if (!$order instanceof \WC_Order) {
            return self::empty_result('order_not_found');
        }
        if (!class_exists(__NAMESPACE__ . '\\FB_Storage')) {
            return self::empty_result('storage_unavailable');
        }

        $invoice = self::inspect_branch($order, 'invoice');
        $courtesy = self::inspect_branch($order, 'courtesy');

        if ($invoice['deliverable'] && $courtesy['deliverable']) {
            return [
                'status' => 'ambiguous',
                'type' => '',
                'path' => '',
                'document_key' => '',
                'evidence_source' => 'competing_persisted_branches',
                'reason' => 'multiple_deliverable_branches',
            ];
        }

        if ($invoice['deliverable']) {
            return self::resolved_result($invoice, 'single_deliverable_branch');
        }
        if ($courtesy['deliverable']) {
            return self::resolved_result($courtesy, 'single_deliverable_branch');
        }

        return self::empty_result('no_deliverable_persisted_branch');
    }

    /**
     * @param mixed $order_or_id
     */
    private static function resolve_order($order_or_id)
    {
        if ($order_or_id instanceof \WC_Order) {
            return absint($order_or_id->get_id()) > 0 ? $order_or_id : null;
        }

        $order_id = absint($order_or_id);
        return $order_id > 0 && function_exists('wc_get_order')
            ? wc_get_order($order_id)
            : null;
    }

    /**
     * @return array{type:string,path:string,document_key:string,evidence_source:string,deliverable:bool}
     */
    private static function inspect_branch(\WC_Order $order, string $type): array
    {
        $is_invoice = $type === 'invoice';
        $path_key = $is_invoice
            ? '_dacar_fb_invoice_path'
            : '_dacar_fb_courtesy_document_path';
        $reference_key = $is_invoice
            ? '_dacar_fb_document_output_reference_v1'
            : '_dacar_fb_courtesy_document_output_reference_v1';
        $number_key = $is_invoice
            ? '_dacar_fb_invoice_number'
            : '_dacar_fb_courtesy_document_number';

        $reference = $order->get_meta($reference_key, true);
        $reference = is_array($reference) ? $reference : [];
        $reference_path = self::reference_path($reference);
        $legacy_path = self::scalar_text($order->get_meta($path_key, true));

        $path = self::resolve_branch_path($type, $reference_path);
        $source = $path !== '' ? $type . '_output_reference' : '';
        if ($path === '') {
            $path = self::resolve_branch_path($type, $legacy_path);
            $source = $path !== '' ? $type . '_legacy_path_meta' : '';
        }

        $number = self::scalar_text($order->get_meta($number_key, true));
        if ($number === '') {
            $number = self::scalar_text($reference['document_id'] ?? '');
        }

        $document_key = '';
        if (!$is_invoice) {
            $document_key = self::reference_document_key($reference);
        }

        $identity_complete = $number !== '' && ($is_invoice || $document_key !== '');

        return [
            'type' => $type,
            'path' => $path,
            'document_key' => $document_key,
            'evidence_source' => $source,
            'deliverable' => $path !== '' && $identity_complete,
        ];
    }

    private static function resolve_branch_path(string $type, string $path): string
    {
        if ($path === '') {
            return '';
        }

        $resolved = $type === 'invoice'
            ? FB_Storage::resolve_invoice_path($path)
            : FB_Storage::resolve_courtesy_document_path($path);
        if (!is_string($resolved) || $resolved === '' || !is_file($resolved) || !is_readable($resolved)) {
            return '';
        }
        if (!preg_match('/\.pdf$/i', basename($resolved))) {
            return '';
        }

        return function_exists('wp_normalize_path') ? wp_normalize_path($resolved) : $resolved;
    }

    private static function reference_path(array $reference): string
    {
        foreach (['storage_path', 'output_reference', 'path'] as $key) {
            $path = self::scalar_text($reference[$key] ?? '');
            if ($path !== '') {
                return $path;
            }
        }

        return '';
    }

    private static function reference_document_key(array $reference): string
    {
        foreach (['logical_key', 'document_id'] as $key) {
            $document_key = self::scalar_text($reference[$key] ?? '');
            if ($document_key !== '') {
                return $document_key;
            }
        }

        return '';
    }

    /**
     * @param mixed $value
     */
    private static function scalar_text($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return trim(sanitize_text_field((string) $value));
    }

    /**
     * @param array{type:string,path:string,document_key:string,evidence_source:string,deliverable:bool} $branch
     * @return array{status:string,type:string,path:string,document_key:string,evidence_source:string,reason:string}
     */
    private static function resolved_result(array $branch, string $reason): array
    {
        return [
            'status' => 'resolved',
            'type' => $branch['type'],
            'path' => $branch['path'],
            'document_key' => $branch['document_key'],
            'evidence_source' => $branch['evidence_source'],
            'reason' => $reason,
        ];
    }

    /**
     * @return array{status:string,type:string,path:string,document_key:string,evidence_source:string,reason:string}
     */
    private static function empty_result(string $reason): array
    {
        return [
            'status' => 'none',
            'type' => '',
            'path' => '',
            'document_key' => '',
            'evidence_source' => 'none',
            'reason' => $reason,
        ];
    }
}
