<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Free_Document_Output_Reference
{
    public const META_OUTPUT_REFERENCE = '_dacar_fb_document_output_reference_v1';
    public const META_INVOICE_NUMBER = '_dacar_fb_invoice_number';

    public static function persist(int $order_id, array $payload, string $pdf_path): bool
    {
        $order_id = absint($order_id);
        $pdf_path = self::sanitize_path($pdf_path);

        if ($order_id <= 0 || $pdf_path === '') {
            return false;
        }

        $document_id = self::resolve_document_id($payload);
        if ($document_id === '') {
            return false;
        }

        $logical_key = self::resolve_logical_key($payload, $document_id);
        $reference = [
            'output_id' => 'pdf-woocommerce-' . $order_id,
            'document_id' => $document_id,
            'logical_key' => $logical_key,
            'output_type' => 'pdf',
            'output_status' => 'output_generated',
            'storage_path' => $pdf_path,
            'generated_at' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'is_current' => true,
            'flow_type' => 'free_local',
        ];
        $reference = array_merge($reference, self::diagnostic_fields($payload));

        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return false;
        }

        $ok_reference = FB_Order_Meta::set($order_id, self::META_OUTPUT_REFERENCE, $reference);
        $ok_number = FB_Order_Meta::set($order_id, self::META_INVOICE_NUMBER, $document_id);

        return (bool) ($ok_reference && $ok_number);
    }

    /**
     * Redundancia diagnóstica. Nunca selecciona familia, plantilla o render.
     */
    public static function diagnostic_fields(array $payload): array
    {
        $snapshot = isset($payload['_fb_document_i18n_snapshot']) && is_array($payload['_fb_document_i18n_snapshot'])
            ? $payload['_fb_document_i18n_snapshot']
            : [];
        if ((int) ($snapshot['schema_version'] ?? 0) !== 2) {
            return [];
        }

        $identity = self::sanitize_text((string) ($snapshot['document_identity'] ?? ''));
        $type = self::sanitize_text((string) ($snapshot['document_type'] ?? ''));
        $visual_hash = strtolower(trim((string) ($snapshot['visual_identity_sha256'] ?? '')));
        $template_slug = self::sanitize_text((string) ($snapshot['template_slug'] ?? ''));
        $template_version = (int) ($snapshot['template_version'] ?? 0);
        if (
            $identity === ''
            || $type === ''
            || preg_match('/^[a-f0-9]{64}$/', $visual_hash) !== 1
            || $template_slug === ''
            || $template_version <= 0
        ) {
            return [];
        }

        return [
            'document_identity' => $identity,
            'document_type' => $type,
            'visual_snapshot_sha256' => $visual_hash,
            'template_slug' => $template_slug,
            'template_version' => $template_version,
        ];
    }

    private static function resolve_document_id(array $payload): string
    {
        $candidates = [
            $payload['meta']['numbering']['formatted_number'] ?? '',
            $payload['doc']['number'] ?? '',
            $payload['document']['number'] ?? '',
        ];

        foreach ($candidates as $candidate) {
            $candidate = self::sanitize_text((string) $candidate);
            if ($candidate !== '') {
                return $candidate;
            }
        }

        return '';
    }

    private static function resolve_logical_key(array $payload, string $document_id): string
    {
        $candidate = self::sanitize_text((string) ($payload['meta']['numbering']['logical_key'] ?? ''));
        if ($candidate !== '') {
            return $candidate;
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Document_Number_Normalizer')) {
            $normalized = FB_Document_Number_Normalizer::normalize($document_id);
            if (!empty($normalized['is_valid']) && !empty($normalized['logical_key'])) {
                return self::sanitize_text((string) $normalized['logical_key']);
            }
        }

        return self::fallback_logical_key($document_id);
    }

    private static function fallback_logical_key(string $document_id): string
    {
        $key = strtolower($document_id);
        $key = preg_replace('/[^a-z0-9]+/', '_', $key);
        $key = trim((string) $key, '_');

        return $key !== '' ? $key : '';
    }

    private static function sanitize_path(string $path): string
    {
        $path = trim(str_replace("\0", '', $path));
        if ($path === '') {
            return '';
        }

        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }

    private static function sanitize_text(string $value): string
    {
        $value = trim(str_replace("\0", '', $value));
        if ($value === '') {
            return '';
        }

        return function_exists('sanitize_text_field') ? sanitize_text_field($value) : $value;
    }
}
