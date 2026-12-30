<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FB_Payload
 *
 * Fachada del core documental para obtener el payload que usarán:
 * - FB_Builder
 * - FB_Renderer
 * - FB_PDF
 *
 * En el estado actual, la entrada real de datos sigue siendo WooCommerce.
 */
class FB_Payload {

    public const DOCUMENT_PAYLOAD_VERSION = 'fb_v1_document_payload_1';

    /**
     * Obtiene el payload documental desde la entrada WooCommerce actual.
     */
    public static function get_payload($order_id, array $context = [])
    {
        return FB_Payload_WC::build($order_id, $context);
    }

    /**
     * Normaliza el contrato documental comun del payload sin romper claves legacy.
     *
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public static function normalize_document_payload(array $payload, array $args = []): array
    {
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }
        $payload['meta']['payload_version'] = self::DOCUMENT_PAYLOAD_VERSION;

        $existing_document = isset($payload['document']) && is_array($payload['document'])
            ? $payload['document']
            : [];
        $doc = isset($payload['doc']) && is_array($payload['doc'])
            ? $payload['doc']
            : [];

        $document_type = self::resolve_document_type($payload, $args, $existing_document);
        $issue_date = self::first_non_empty([
            $existing_document['issue_date'] ?? '',
            $existing_document['issued_at'] ?? '',
            $doc['date'] ?? '',
            $payload['date'] ?? '',
        ]);
        $full_number = self::first_non_empty([
            $existing_document['full_number'] ?? '',
            $payload['meta']['numbering']['formatted_number'] ?? '',
            $doc['number'] ?? '',
            $payload['number'] ?? '',
        ]);
        $number = self::first_non_empty([
            $existing_document['number'] ?? '',
            $payload['meta']['numbering']['sequence_value'] ?? '',
            $doc['sequence_value'] ?? '',
            $payload['number'] ?? '',
        ]);
        $series = self::first_non_empty([
            $existing_document['series'] ?? '',
            $doc['series'] ?? '',
            self::derive_series_from_full_number((string) $full_number),
            $payload['meta']['numbering']['numbering_line'] ?? '',
            $doc['numbering_line'] ?? '',
        ]);
        $logical_key = self::first_non_empty([
            $existing_document['logical_key'] ?? '',
            $payload['meta']['numbering']['logical_key'] ?? '',
            $payload['numbering']['logical_key'] ?? '',
            $doc['logical_key'] ?? '',
            self::derive_logical_key_from_full_number((string) $full_number),
        ]);
        $operation_description = self::first_non_empty([
            $existing_document['operation_description'] ?? '',
            $args['operation_description'] ?? '',
            self::resolve_operation_description($payload),
        ]);

        $canonical = [
            'type' => $document_type,
            'series' => (string) $series,
            'number' => (string) $number,
            'full_number' => (string) $full_number,
            'logical_key' => (string) $logical_key,
            'issue_date' => (string) $issue_date,
            'operation_date' => (string) self::first_non_empty([
                $existing_document['operation_date'] ?? '',
                $args['operation_date'] ?? '',
                $issue_date,
            ]),
            'operation_description' => (string) $operation_description,
            'source' => (string) self::first_non_empty([
                $existing_document['source'] ?? '',
                $args['source'] ?? '',
                $payload['meta']['origin'] ?? '',
                $payload['meta']['flow']['origin'] ?? '',
            ]),
        ];

        if (isset($existing_document['document_type']) && is_string($existing_document['document_type'])) {
            $existing_document['document_type'] = self::normalize_document_type($existing_document['document_type']);
        }

        $payload['document'] = array_merge($existing_document, $canonical);
        $payload['document']['type'] = self::normalize_document_type((string) ($payload['document']['type'] ?? $document_type));
        if (empty($payload['document']['type']) && !empty($payload['document']['document_type'])) {
            $payload['document']['type'] = self::normalize_document_type((string) $payload['document']['document_type']);
        }

        $doc['label'] = (string) self::first_non_empty([
            $payload['document']['document_label'] ?? '',
            $doc['label'] ?? '',
            __('Documento', 'dacar-digital-facturas-bonitas'),
        ]);
        $doc['number'] = (string) self::first_non_empty([
            $doc['number'] ?? '',
            $payload['document']['full_number'] ?? '',
            $payload['number'] ?? '',
        ]);
        $doc['logical_key'] = (string) self::first_non_empty([
            $doc['logical_key'] ?? '',
            $payload['document']['logical_key'] ?? '',
        ]);
        $doc['date'] = (string) self::first_non_empty([
            $doc['date'] ?? '',
            $payload['document']['issue_date'] ?? '',
            $payload['date'] ?? '',
        ]);
        $payload['doc'] = $doc;

        return $payload;
    }

    private static function resolve_document_type(array $payload, array $args, array $existing_document): string
    {
        $type = self::first_non_empty([
            $existing_document['type'] ?? '',
            $existing_document['document_type'] ?? '',
            $args['type'] ?? '',
            $args['document_type'] ?? '',
        ]);

        $type = self::normalize_document_type((string) $type);
        if ($type !== '') {
            return $type;
        }

        if (isset($payload['meta']['origin']) && $payload['meta']['origin'] === FB_Document_Origin::MANUAL) {
            return 'manual_document';
        }

        return 'simplified_invoice';
    }

    public static function normalize_document_type($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            'generic_invoice',
            'simplified_invoice',
            'standard_invoice',
            'rectified_invoice',
            'manual_document',
            'courtesy_document',
        ];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private static function first_non_empty(array $values)
    {
        foreach ($values as $value) {
            if (is_int($value) || is_float($value)) {
                return $value;
            }
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
            if (!empty($value)) {
                return $value;
            }
        }

        return '';
    }

    private static function derive_series_from_full_number(string $full_number): string
    {
        $full_number = trim($full_number);
        if ($full_number === '') {
            return '';
        }

        if (preg_match('/^([A-Za-z]+)[\\/-]/', $full_number, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    private static function derive_logical_key_from_full_number(string $full_number): string
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Document_Number_Normalizer')) {
            $normalized = FB_Document_Number_Normalizer::normalize($full_number);

            return !empty($normalized['is_valid']) ? (string) ($normalized['logical_key'] ?? '') : '';
        }

        return '';
    }

    private static function resolve_operation_description(array $payload): string
    {
        if (!empty($payload['items']) && is_array($payload['items'])) {
            $names = [];
            foreach ($payload['items'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = isset($item['name']) ? trim((string) $item['name']) : '';
                if ($name !== '') {
                    $names[] = $name;
                }
                if (count($names) >= 3) {
                    break;
                }
            }
            if (!empty($names)) {
                return implode(', ', $names);
            }
        }

        if (!empty($payload['notes']) && is_string($payload['notes'])) {
            return trim($payload['notes']);
        }

        return __('Venta de bienes o servicios', 'dacar-digital-facturas-bonitas');
    }
}
