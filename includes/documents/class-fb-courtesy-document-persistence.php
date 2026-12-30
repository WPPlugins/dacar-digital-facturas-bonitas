<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistence for non-fiscal courtesy documents.
 *
 * Keeps courtesy output away from fiscal invoice metas.
 */
class FB_Courtesy_Document_Persistence
{
    public const META_SNAPSHOT = '_dacar_fb_courtesy_document_snapshot_v1';
    public const META_FOOTPRINT = '_dacar_fb_courtesy_document_operational_footprint_v1';
    public const META_OUTPUT_REFERENCE = '_dacar_fb_courtesy_document_output_reference_v1';
    public const META_PATH = '_dacar_fb_courtesy_document_path';
    public const META_GENERATED_AT = '_dacar_fb_courtesy_document_generated_at';
    public const META_NUMBER = '_dacar_fb_courtesy_document_number';
    public const META_LOGICAL_KEY = '_dacar_fb_courtesy_document_logical_key';
    public const SNAPSHOT_VERSION = 1;

    public static function persist_issued(FB_Document_Origin $origin, $resource_id, FB_Document_Build_Result $result, array $args = []): FB_Document_Build_Result
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return $result;
        }

        $payload = $result->get_payload();
        $snapshot = self::build_snapshot($origin, $resource_id, $result, $args);
        $footprint = self::merge_footprint(
            self::read_footprint($origin, $resource_id),
            [
                'output_status' => 'courtesy_generated',
                'last_stage' => 'courtesy_document_persisted',
                'flow_type' => $result->get_flow_type(),
                'document_status' => (string) ($snapshot['document']['document_status'] ?? ''),
                'last_error_code' => '',
            ]
        );

        self::write_snapshot($origin, $resource_id, $snapshot);
        self::write_footprint($origin, $resource_id, $footprint);
        self::write_number_metas($origin, $resource_id, $snapshot);

        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }

        $payload['meta']['courtesy_document_persistence'] = [
            'persisted' => true,
            'snapshot_version' => self::SNAPSHOT_VERSION,
            'flow_type' => $result->get_flow_type(),
            'is_fiscal' => false,
        ];
        $payload['courtesy_document_snapshot'] = $snapshot;
        $payload['courtesy_output_reference'] = self::read_output_reference($origin, $resource_id);
        $payload = self::sanitize_operational_payload($payload, $footprint);

        return $result
            ->with_payload($payload)
            ->with_meta(array_merge($result->get_meta(), [
                'stage' => 'courtesy_document_persisted',
                'snapshot_version' => self::SNAPSHOT_VERSION,
                'is_fiscal' => false,
            ]));
    }

    public static function hydrate_payload_from_persistence(FB_Document_Origin $origin, $resource_id, array $payload): array
    {
        $snapshot = self::read_snapshot($origin, absint($resource_id));
        if (empty($snapshot)) {
            return $payload;
        }

        foreach (['document', 'doc', 'numbering', 'seller', 'buyer', 'items', 'totals', 'currency', 'tax_breakdown'] as $key) {
            if (array_key_exists($key, $snapshot)) {
                $payload[$key] = $snapshot[$key];
            }
        }

        $payload['courtesy_document_snapshot'] = $snapshot;
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }
        if (isset($snapshot['meta']) && is_array($snapshot['meta'])) {
            $payload['meta'] = array_merge($snapshot['meta'], $payload['meta']);
        }
        $payload['meta']['courtesy_document_persistence'] = [
            'snapshot_exists' => true,
            'hydrated' => true,
            'snapshot_version' => (int) ($snapshot['snapshot_version'] ?? self::SNAPSHOT_VERSION),
            'is_fiscal' => false,
        ];
        $payload['courtesy_output_reference'] = self::read_output_reference($origin, absint($resource_id));

        return $payload;
    }

    public static function mark_output_status(FB_Document_Origin $origin, $resource_id, string $status, array $args = []): bool
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return false;
        }

        $status = self::normalize_status($status);
        $stage = isset($args['stage']) ? sanitize_key((string) $args['stage']) : $status;
        $error_code = isset($args['error_code']) ? sanitize_key((string) $args['error_code']) : '';
        $storage_path = isset($args['storage_location']) && (string) $args['storage_location'] !== ''
            ? self::sanitize_reference((string) $args['storage_location'])
            : self::sanitize_reference((string) ($args['output_reference'] ?? ''));
        $current_reference = self::read_output_reference($origin, $resource_id);

        $footprint = self::merge_footprint(self::read_footprint($origin, $resource_id), [
            'output_status' => $status,
            'last_stage' => $stage,
            'last_error_code' => $error_code,
            'flow_type' => isset($args['flow_type']) ? sanitize_key((string) $args['flow_type']) : (string) ($current_reference['flow_type'] ?? ''),
            'output_reference' => $storage_path !== '' ? $storage_path : (string) ($current_reference['storage_path'] ?? ''),
            'storage_location' => $storage_path !== '' ? $storage_path : (string) ($current_reference['storage_path'] ?? ''),
        ]);
        self::write_footprint($origin, $resource_id, $footprint);

        if ($storage_path !== '' || !empty($current_reference)) {
            $reference = self::merge_output_reference($origin, $resource_id, $current_reference, [
                'output_status' => $status,
                'storage_path' => $storage_path !== '' ? $storage_path : (string) ($current_reference['storage_path'] ?? ''),
                'generated_at' => isset($args['generated_at']) ? (string) $args['generated_at'] : (string) ($current_reference['generated_at'] ?? ''),
                'flow_type' => isset($args['flow_type']) ? sanitize_key((string) $args['flow_type']) : (string) ($footprint['flow_type'] ?? ''),
                'is_current' => true,
            ]);
            self::write_output_reference($origin, $resource_id, $reference);
            self::write_path_metas($origin, $resource_id, $reference);

            $snapshot = self::read_snapshot($origin, $resource_id);
            if (!empty($snapshot)) {
                $snapshot['output_reference'] = $reference;
                $snapshot['storage_location'] = (string) ($reference['storage_path'] ?? '');
                $snapshot['output_updated_at'] = current_time('mysql');
                self::write_snapshot($origin, $resource_id, $snapshot);
            }
        }

        return true;
    }

    public static function register_output_reference(FB_Document_Origin $origin, $resource_id, array $args): bool
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return false;
        }

        $current = self::read_output_reference($origin, $resource_id);
        $reference = self::merge_output_reference($origin, $resource_id, $current, $args);
        self::write_output_reference($origin, $resource_id, $reference);
        self::write_path_metas($origin, $resource_id, $reference);

        $snapshot = self::read_snapshot($origin, $resource_id);
        if (!empty($snapshot)) {
            $snapshot['output_reference'] = $reference;
            $snapshot['storage_location'] = (string) ($reference['storage_path'] ?? '');
            $snapshot['output_updated_at'] = current_time('mysql');
            self::write_snapshot($origin, $resource_id, $snapshot);
        }

        return true;
    }

    public static function get_current_output_reference(FB_Document_Origin $origin, $resource_id): array
    {
        return self::read_output_reference($origin, absint($resource_id));
    }

    public static function get_current_flow_type(FB_Document_Origin $origin, $resource_id): string
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return '';
        }

        $footprint = self::read_footprint($origin, $resource_id);
        if (!empty($footprint['flow_type'])) {
            return sanitize_key((string) $footprint['flow_type']);
        }

        $snapshot = self::read_snapshot($origin, $resource_id);
        return !empty($snapshot['flow_type']) ? sanitize_key((string) $snapshot['flow_type']) : '';
    }

    private static function build_snapshot(FB_Document_Origin $origin, int $resource_id, FB_Document_Build_Result $result, array $args = []): array
    {
        $payload = $result->get_payload();
        $document = $result->get_document()->to_array();
        $document['document_family'] = 'commercial_document';
        $document['document_type'] = 'courtesy_document';
        $document['type'] = 'courtesy_document';
        $document['document_scope'] = 'non_fiscal';
        $document['is_fiscal'] = false;

        $template_reference = isset($args['template_reference']) ? sanitize_text_field((string) $args['template_reference']) : '';
        if ($template_reference === '' && isset($payload['_fb_template_meta']) && is_array($payload['_fb_template_meta'])) {
            $template_reference = sanitize_text_field((string) ($payload['_fb_template_meta']['template_slug'] ?? ''));
        }

        return [
            'snapshot_version' => self::SNAPSHOT_VERSION,
            'captured_at' => current_time('mysql'),
            'system_version' => defined('DACAR_FACTURAS_BONITAS_VERSION') ? (string) DACAR_FACTURAS_BONITAS_VERSION : '1',
            'origin' => $origin->key(),
            'resource_id' => $resource_id,
            'flow_type' => $result->get_flow_type(),
            'payload_version' => isset($payload['meta']['payload_version']) ? (string) $payload['meta']['payload_version'] : '',
            'document' => $document,
            'doc' => isset($payload['doc']) && is_array($payload['doc']) ? $payload['doc'] : [],
            'numbering' => isset($payload['numbering']) && is_array($payload['numbering']) ? $payload['numbering'] : [],
            'meta' => isset($payload['meta']) && is_array($payload['meta']) ? [
                'numbering' => isset($payload['meta']['numbering']) && is_array($payload['meta']['numbering']) ? $payload['meta']['numbering'] : [],
                'payload_version' => isset($payload['meta']['payload_version']) ? (string) $payload['meta']['payload_version'] : '',
                'is_fiscal' => false,
            ] : ['is_fiscal' => false],
            'seller' => isset($payload['seller']) && is_array($payload['seller']) ? $payload['seller'] : [],
            'buyer' => isset($payload['buyer']) && is_array($payload['buyer']) ? $payload['buyer'] : [],
            'items' => isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : [],
            'totals' => isset($payload['totals']) && is_array($payload['totals']) ? $payload['totals'] : [],
            'tax_breakdown' => isset($payload['tax_breakdown']) && is_array($payload['tax_breakdown']) ? $payload['tax_breakdown'] : [],
            'currency' => isset($payload['currency']) ? (string) $payload['currency'] : '',
            'template_reference' => $template_reference,
            'is_fiscal' => false,
        ];
    }

    private static function merge_footprint(array $footprint, array $changes): array
    {
        $now = current_time('mysql');
        $history = isset($footprint['history']) && is_array($footprint['history']) ? $footprint['history'] : [];
        $history[] = [
            'status' => (string) ($changes['output_status'] ?? ($footprint['output_status'] ?? '')),
            'stage' => (string) ($changes['last_stage'] ?? ''),
            'at' => $now,
            'error_code' => (string) ($changes['last_error_code'] ?? ''),
        ];
        $history = array_slice($history, -10);

        return [
            'updated_at' => $now,
            'output_status' => self::normalize_status((string) ($changes['output_status'] ?? ($footprint['output_status'] ?? 'courtesy_generated'))),
            'last_stage' => (string) ($changes['last_stage'] ?? ($footprint['last_stage'] ?? '')),
            'last_error_code' => (string) ($changes['last_error_code'] ?? ($footprint['last_error_code'] ?? '')),
            'flow_type' => (string) ($changes['flow_type'] ?? ($footprint['flow_type'] ?? '')),
            'document_status' => (string) ($changes['document_status'] ?? ($footprint['document_status'] ?? '')),
            'output_reference' => (string) ($changes['output_reference'] ?? ($footprint['output_reference'] ?? '')),
            'storage_location' => (string) ($changes['storage_location'] ?? ($footprint['storage_location'] ?? '')),
            'is_fiscal' => false,
            'history' => $history,
        ];
    }

    private static function sanitize_operational_payload(array $payload, array $footprint): array
    {
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }

        $payload['meta']['courtesy_operational_footprint'] = [
            'updated_at' => (string) ($footprint['updated_at'] ?? ''),
            'output_status' => (string) ($footprint['output_status'] ?? ''),
            'last_stage' => (string) ($footprint['last_stage'] ?? ''),
            'last_error_code' => (string) ($footprint['last_error_code'] ?? ''),
            'flow_type' => (string) ($footprint['flow_type'] ?? ''),
            'document_status' => (string) ($footprint['document_status'] ?? ''),
            'is_fiscal' => false,
        ];
        $payload['meta']['current_courtesy_output_reference'] = $payload['courtesy_output_reference'] ?? [];

        return $payload;
    }

    private static function read_snapshot(FB_Document_Origin $origin, int $resource_id): array
    {
        $snapshot = self::read_meta($origin, $resource_id, self::META_SNAPSHOT, []);
        return is_array($snapshot) ? $snapshot : [];
    }

    private static function read_footprint(FB_Document_Origin $origin, int $resource_id): array
    {
        $footprint = self::read_meta($origin, $resource_id, self::META_FOOTPRINT, []);
        return is_array($footprint) ? $footprint : [];
    }

    private static function write_snapshot(FB_Document_Origin $origin, int $resource_id, array $snapshot): bool
    {
        return self::write_meta($origin, $resource_id, self::META_SNAPSHOT, $snapshot);
    }

    private static function write_footprint(FB_Document_Origin $origin, int $resource_id, array $footprint): bool
    {
        return self::write_meta($origin, $resource_id, self::META_FOOTPRINT, $footprint);
    }

    private static function read_output_reference(FB_Document_Origin $origin, int $resource_id): array
    {
        $reference = self::read_meta($origin, $resource_id, self::META_OUTPUT_REFERENCE, []);
        return is_array($reference) ? $reference : [];
    }

    private static function write_output_reference(FB_Document_Origin $origin, int $resource_id, array $reference): bool
    {
        return self::write_meta($origin, $resource_id, self::META_OUTPUT_REFERENCE, $reference);
    }

    private static function read_meta(FB_Document_Origin $origin, int $resource_id, string $key, $default)
    {
        if ($origin->key() === FB_Document_Origin::WOOCOMMERCE) {
            return class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
                ? FB_Order_Meta::get($resource_id, $key, true, $default)
                : $default;
        }

        return function_exists('get_post_meta') ? get_post_meta($resource_id, $key, true) : $default;
    }

    private static function write_meta(FB_Document_Origin $origin, int $resource_id, string $key, $value): bool
    {
        if ($origin->key() === FB_Document_Origin::WOOCOMMERCE) {
            if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
                return false;
            }

            if (!FB_Order_Meta::set($resource_id, $key, $value)) {
                return false;
            }

            return FB_Order_Meta::save($resource_id);
        }

        return function_exists('update_post_meta') ? (bool) update_post_meta($resource_id, $key, $value) : false;
    }

    private static function merge_output_reference(FB_Document_Origin $origin, int $resource_id, array $current, array $args): array
    {
        $snapshot = self::read_snapshot($origin, $resource_id);
        $document = isset($snapshot['document']) && is_array($snapshot['document']) ? $snapshot['document'] : [];
        $doc = isset($snapshot['doc']) && is_array($snapshot['doc']) ? $snapshot['doc'] : [];
        $numbering = isset($snapshot['numbering']) && is_array($snapshot['numbering']) ? $snapshot['numbering'] : [];
        $meta_numbering = isset($snapshot['meta']['numbering']) && is_array($snapshot['meta']['numbering']) ? $snapshot['meta']['numbering'] : [];
        $document_id = self::resolve_document_id($document, $doc, $numbering, $meta_numbering);
        $logical_key = self::resolve_logical_key($document, $doc, $numbering, $meta_numbering, $document_id);
        // Remote Premium outputs have no local courtesy snapshot. Project the
        // number already validated by the adoption caller, retaining an existing
        // identity when later output-status updates supply no number.
        if (empty($snapshot) && $document_id === '' && class_exists(__NAMESPACE__ . '\\FB_Document_Number_Normalizer')) {
            $number = trim((string) ($current['document_id'] ?? ''));
            if ($number === '') {
                $number = trim((string) ($args['document_number'] ?? ''));
            }
            $normalized = FB_Document_Number_Normalizer::normalize($number);
            if (!empty($normalized['is_valid'])) {
                $document_id = sanitize_text_field($number);
                $logical_key = self::resolve_logical_key(['logical_key' => $current['logical_key'] ?? ''], [], [], [], $document_id);
            }
        }
        $storage_path = isset($args['storage_path']) ? self::sanitize_reference((string) $args['storage_path']) : (string) ($current['storage_path'] ?? '');
        $generated_at = isset($args['generated_at']) && (string) $args['generated_at'] !== ''
            ? (string) $args['generated_at']
            : ((string) ($current['generated_at'] ?? current_time('mysql')));

        return [
            'output_id' => isset($args['output_id']) && (string) $args['output_id'] !== ''
                ? sanitize_text_field((string) $args['output_id'])
                : ('courtesy-pdf-' . $origin->key() . '-' . $resource_id),
            'document_id' => $document_id,
            'logical_key' => $logical_key,
            'output_type' => 'pdf',
            'output_status' => self::normalize_status((string) ($args['output_status'] ?? ($current['output_status'] ?? 'courtesy_generated'))),
            'storage_path' => $storage_path,
            'generated_at' => $generated_at,
            'is_current' => isset($args['is_current']) ? (bool) $args['is_current'] : true,
            'flow_type' => isset($args['flow_type']) && (string) $args['flow_type'] !== ''
                ? sanitize_key((string) $args['flow_type'])
                : sanitize_key((string) ($current['flow_type'] ?? ($snapshot['flow_type'] ?? ''))),
            'is_fiscal' => false,
        ];
    }

    private static function resolve_document_id(array $document, array $doc, array $numbering, array $meta_numbering): string
    {
        foreach ([
            $doc['number'] ?? '',
            $document['full_number'] ?? '',
            $document['number'] ?? '',
            $numbering['formatted_number'] ?? '',
            $meta_numbering['formatted_number'] ?? '',
        ] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                return sanitize_text_field($candidate);
            }
        }

        return '';
    }

    private static function resolve_logical_key(array $document, array $doc, array $numbering, array $meta_numbering, string $document_id): string
    {
        foreach ([
            $document['logical_key'] ?? '',
            $doc['logical_key'] ?? '',
            $numbering['logical_key'] ?? '',
            $meta_numbering['logical_key'] ?? '',
        ] as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '') {
                return sanitize_text_field($candidate);
            }
        }

        if ($document_id !== '' && class_exists(__NAMESPACE__ . '\\FB_Document_Number_Normalizer')) {
            $normalized = FB_Document_Number_Normalizer::normalize($document_id);
            if (!empty($normalized['is_valid'])) {
                return sanitize_text_field((string) ($normalized['logical_key'] ?? ''));
            }
        }

        return '';
    }

    private static function write_number_metas(FB_Document_Origin $origin, int $resource_id, array $snapshot): void
    {
        $reference = self::merge_output_reference($origin, $resource_id, [], []);
        $document_id = (string) ($reference['document_id'] ?? '');
        $logical_key = (string) ($reference['logical_key'] ?? '');

        if ($document_id !== '') {
            self::write_meta($origin, $resource_id, self::META_NUMBER, $document_id);
        }
        if ($logical_key !== '') {
            self::write_meta($origin, $resource_id, self::META_LOGICAL_KEY, $logical_key);
        }
    }

    private static function write_path_metas(FB_Document_Origin $origin, int $resource_id, array $reference): void
    {
        $storage_path = isset($reference['storage_path']) ? (string) $reference['storage_path'] : '';
        if ($storage_path !== '') {
            self::write_meta($origin, $resource_id, self::META_PATH, $storage_path);
        }
        if (!empty($reference['generated_at'])) {
            self::write_meta($origin, $resource_id, self::META_GENERATED_AT, (string) $reference['generated_at']);
        }
        if (!empty($reference['document_id'])) {
            self::write_meta($origin, $resource_id, self::META_NUMBER, (string) $reference['document_id']);
        }
        if (!empty($reference['logical_key'])) {
            self::write_meta($origin, $resource_id, self::META_LOGICAL_KEY, (string) $reference['logical_key']);
        }
    }

    private static function normalize_status(string $status): string
    {
        $status = sanitize_key($status);
        if ($status === 'output_generated') {
            return 'courtesy_generated';
        }
        if ($status === 'replaced_output' || $status === 'regenerated') {
            return 'courtesy_replaced';
        }
        if ($status === 'storage_failed' || $status === 'output_failed' || $status === '') {
            return 'courtesy_failed';
        }

        return in_array($status, ['courtesy_generated', 'courtesy_failed', 'courtesy_replaced'], true)
            ? $status
            : 'courtesy_failed';
    }

    private static function sanitize_reference(string $reference): string
    {
        $reference = trim(str_replace("\0", '', $reference));
        if ($reference === '' || preg_match('#^[a-z]+://#i', $reference)) {
            return '';
        }

        return wp_normalize_path($reference);
    }
}
