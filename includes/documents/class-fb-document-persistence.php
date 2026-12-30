<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal documentary persistence for the V1 transition.
 *
 * This class does not implement full documentary custody yet.
 * It only gives issued documents:
 * - a minimal persisted snapshot
 * - and a lightweight operational footprint
 */
class FB_Document_Persistence
{
    public const META_SNAPSHOT = '_dacar_fb_document_snapshot_v1';
    public const META_FOOTPRINT = '_dacar_fb_document_operational_footprint_v1';
    public const META_OUTPUT_REFERENCE = '_dacar_fb_document_output_reference_v1';
    public const SNAPSHOT_VERSION = 1;

    /**
     * Persist minimal issued-document state and return an updated build result.
     */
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
                'output_status' => 'output_pending',
                'last_stage' => 'document_issued_persisted',
                'flow_type' => $result->get_flow_type(),
                'document_status' => (string) ($snapshot['document']['document_status'] ?? ''),
                'last_error_code' => '',
            ]
        );

        self::write_snapshot($origin, $resource_id, $snapshot);
        self::write_footprint($origin, $resource_id, $footprint);

        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }
        $payload['meta']['document_persistence'] = [
            'persisted' => true,
            'snapshot_version' => self::SNAPSHOT_VERSION,
            'flow_type' => $result->get_flow_type(),
        ];
        $payload['document_snapshot'] = $snapshot;
        $payload['output_reference'] = self::read_output_reference($origin, $resource_id);
        $payload = self::sanitize_operational_payload($payload, $footprint);

        return $result
            ->with_payload($payload)
            ->with_meta(array_merge($result->get_meta(), [
                'stage' => 'document_issued_persisted',
                'snapshot_version' => self::SNAPSHOT_VERSION,
            ]));
    }

    /**
     * Hydrate payload from persisted snapshot when it already exists.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function hydrate_payload_from_persistence(FB_Document_Origin $origin, $resource_id, array $payload): array
    {
        $snapshot = self::read_snapshot($origin, $resource_id);
        if (empty($snapshot)) {
            return $payload;
        }

        foreach (['document', 'doc', 'numbering', 'seller', 'buyer', 'items', 'totals', 'currency', 'tax_breakdown'] as $key) {
            if (array_key_exists($key, $snapshot)) {
                $payload[$key] = $snapshot[$key];
            }
        }

        $payload['document_snapshot'] = $snapshot;
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }
        if (isset($snapshot['meta']) && is_array($snapshot['meta'])) {
            $payload['meta'] = array_merge($snapshot['meta'], $payload['meta']);
        }
        $payload['meta']['document_persistence'] = [
            'snapshot_exists' => true,
            'hydrated' => true,
            'snapshot_version' => (int) ($snapshot['snapshot_version'] ?? self::SNAPSHOT_VERSION),
        ];
        $payload['output_reference'] = self::read_output_reference($origin, $resource_id);

        return $payload;
    }

    /**
     * Update operational footprint for output/storage events.
     */
    public static function mark_output_status(FB_Document_Origin $origin, $resource_id, string $status, array $args = []): bool
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return false;
        }

        $allowed = [
            'output_generated',
            'output_pending',
            'output_failed',
            'storage_failed',
            'regenerated',
            'replaced_output',
        ];
        $status = sanitize_key($status);
        if (!in_array($status, $allowed, true)) {
            return false;
        }

        $footprint = self::read_footprint($origin, $resource_id);
        if ($status === 'output_generated' && (($footprint['flow_type'] ?? '') === FB_Document_Flow::FLOW_REGENERATION)) {
            $status = 'regenerated';
        }

        $stage = isset($args['stage']) ? sanitize_key((string) $args['stage']) : $status;
        $error_code = isset($args['error_code']) ? sanitize_key((string) $args['error_code']) : '';
        $output_reference = isset($args['output_reference']) ? self::sanitize_reference((string) $args['output_reference']) : '';
        $storage_location = isset($args['storage_location']) ? self::sanitize_reference((string) $args['storage_location']) : '';
        $current_reference = self::read_output_reference($origin, $resource_id);

        $footprint = self::merge_footprint($footprint, [
            'output_status' => $status,
            'last_stage' => $stage,
            'last_error_code' => $error_code,
            'output_reference' => $output_reference !== '' ? $output_reference : (string) ($current_reference['storage_path'] ?? ($footprint['output_reference'] ?? '')),
            'storage_location' => $storage_location !== '' ? $storage_location : (string) ($current_reference['storage_path'] ?? ($footprint['storage_location'] ?? '')),
        ]);

        self::write_footprint($origin, $resource_id, $footprint);

        if ($output_reference !== '' || $storage_location !== '' || !empty($current_reference)) {
            $reference = self::merge_output_reference($origin, $resource_id, $current_reference, [
                'output_status' => $status,
                'storage_path' => $storage_location !== '' ? $storage_location : (string) ($current_reference['storage_path'] ?? ''),
                'generated_at' => isset($args['generated_at']) ? (string) $args['generated_at'] : (string) ($current_reference['generated_at'] ?? ''),
                'flow_type' => isset($args['flow_type']) ? sanitize_key((string) $args['flow_type']) : (string) ($footprint['flow_type'] ?? ($current_reference['flow_type'] ?? '')),
                'is_current' => true,
            ]);
            if ($output_reference !== '') {
                $reference['storage_path'] = $output_reference;
            }
            self::write_output_reference($origin, $resource_id, $reference);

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

    /**
     * Register or replace the current output reference for a document.
     *
     * @param array<string,mixed> $args
     */
    public static function register_output_reference(FB_Document_Origin $origin, $resource_id, array $args): bool
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return false;
        }

        $current = self::read_output_reference($origin, $resource_id);
        $reference = self::merge_output_reference($origin, $resource_id, $current, $args);
        self::write_output_reference($origin, $resource_id, $reference);

        $snapshot = self::read_snapshot($origin, $resource_id);
        if (!empty($snapshot)) {
            $snapshot['output_reference'] = $reference;
            $snapshot['storage_location'] = (string) ($reference['storage_path'] ?? '');
            $snapshot['output_updated_at'] = current_time('mysql');
            self::write_snapshot($origin, $resource_id, $snapshot);
        }

        return true;
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_current_output_reference(FB_Document_Origin $origin, $resource_id): array
    {
        $resource_id = absint($resource_id);
        if ($resource_id <= 0) {
            return [];
        }

        return self::read_output_reference($origin, $resource_id);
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
        if (!empty($snapshot['flow_type'])) {
            return sanitize_key((string) $snapshot['flow_type']);
        }

        return '';
    }

    public static function sync_existing_output_reference(FB_Document_Origin $origin, $resource_id, string $storage_path, array $args = []): bool
    {
        $storage_path = self::sanitize_reference($storage_path);
        if ($storage_path === '') {
            return false;
        }

        return self::register_output_reference($origin, $resource_id, array_merge($args, [
            'output_type' => 'pdf',
            'output_status' => sanitize_key((string) ($args['output_status'] ?? 'output_generated')),
            'storage_path' => $storage_path,
            'generated_at' => (string) ($args['generated_at'] ?? current_time('mysql')),
            'is_current' => true,
        ]));
    }

    /**
     * @return array<string,mixed>
     */
    private static function build_snapshot(FB_Document_Origin $origin, int $resource_id, FB_Document_Build_Result $result, array $args = []): array
    {
        $payload = $result->get_payload();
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
            'document' => $result->get_document()->to_array(),
            'doc' => isset($payload['doc']) && is_array($payload['doc']) ? $payload['doc'] : [],
            'numbering' => isset($payload['numbering']) && is_array($payload['numbering']) ? $payload['numbering'] : [],
            'meta' => isset($payload['meta']) && is_array($payload['meta']) ? [
                'numbering' => isset($payload['meta']['numbering']) && is_array($payload['meta']['numbering']) ? $payload['meta']['numbering'] : [],
                'payload_version' => isset($payload['meta']['payload_version']) ? (string) $payload['meta']['payload_version'] : '',
            ] : [],
            'seller' => isset($payload['seller']) && is_array($payload['seller']) ? $payload['seller'] : [],
            'buyer' => isset($payload['buyer']) && is_array($payload['buyer']) ? $payload['buyer'] : [],
            'items' => isset($payload['items']) && is_array($payload['items']) ? $payload['items'] : [],
            'totals' => isset($payload['totals']) && is_array($payload['totals']) ? $payload['totals'] : [],
            'tax_breakdown' => isset($payload['tax_breakdown']) && is_array($payload['tax_breakdown']) ? $payload['tax_breakdown'] : [],
            'currency' => isset($payload['currency']) ? (string) $payload['currency'] : '',
            'market_context' => self::resolve_market_context($payload),
            'template_reference' => $template_reference,
        ];
    }

    /**
     * @param array<string,mixed> $footprint
     * @param array<string,mixed> $changes
     * @return array<string,mixed>
     */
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
            'output_status' => (string) ($changes['output_status'] ?? ($footprint['output_status'] ?? 'output_pending')),
            'last_stage' => (string) ($changes['last_stage'] ?? ($footprint['last_stage'] ?? '')),
            'last_error_code' => (string) ($changes['last_error_code'] ?? ($footprint['last_error_code'] ?? '')),
            'flow_type' => (string) ($changes['flow_type'] ?? ($footprint['flow_type'] ?? '')),
            'document_status' => (string) ($changes['document_status'] ?? ($footprint['document_status'] ?? '')),
            'output_reference' => (string) ($changes['output_reference'] ?? ($footprint['output_reference'] ?? '')),
            'storage_location' => (string) ($changes['storage_location'] ?? ($footprint['storage_location'] ?? '')),
            'history' => $history,
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $footprint
     * @return array<string,mixed>
     */
    private static function sanitize_operational_payload(array $payload, array $footprint): array
    {
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }

        $payload['meta']['operational_footprint'] = [
            'updated_at' => (string) ($footprint['updated_at'] ?? ''),
            'output_status' => (string) ($footprint['output_status'] ?? ''),
            'last_stage' => (string) ($footprint['last_stage'] ?? ''),
            'last_error_code' => (string) ($footprint['last_error_code'] ?? ''),
            'flow_type' => (string) ($footprint['flow_type'] ?? ''),
            'document_status' => (string) ($footprint['document_status'] ?? ''),
        ];
        $payload['meta']['current_output_reference'] = $payload['output_reference'] ?? [];

        return $payload;
    }

    /**
     * @return array<string,mixed>
     */
    private static function read_snapshot(FB_Document_Origin $origin, int $resource_id): array
    {
        $snapshot = self::read_meta($origin, $resource_id, self::META_SNAPSHOT, []);
        return is_array($snapshot) ? $snapshot : [];
    }

    /**
     * @return array<string,mixed>
     */
    private static function read_footprint(FB_Document_Origin $origin, int $resource_id): array
    {
        $footprint = self::read_meta($origin, $resource_id, self::META_FOOTPRINT, []);
        return is_array($footprint) ? $footprint : [];
    }

    /**
     * @param array<string,mixed> $snapshot
     */
    private static function write_snapshot(FB_Document_Origin $origin, int $resource_id, array $snapshot): bool
    {
        return self::write_meta($origin, $resource_id, self::META_SNAPSHOT, $snapshot);
    }

    /**
     * @param array<string,mixed> $footprint
     */
    private static function write_footprint(FB_Document_Origin $origin, int $resource_id, array $footprint): bool
    {
        return self::write_meta($origin, $resource_id, self::META_FOOTPRINT, $footprint);
    }

    /**
     * @return array<string,mixed>
     */
    private static function read_output_reference(FB_Document_Origin $origin, int $resource_id): array
    {
        $reference = self::read_meta($origin, $resource_id, self::META_OUTPUT_REFERENCE, []);
        $reference = is_array($reference) ? $reference : [];
        if ($reference !== [] && $origin->key() === FB_Document_Origin::WOOCOMMERCE) {
            $order = FB_Order_Meta::get_order($resource_id);
            $cloud = $order ? FB_Storage::selected_cloud_invoice_output($order) : null;
            if ($cloud !== null) {
                if ($cloud === []) {
                    return [];
                }
                $reference['storage_path'] = $cloud['path'];
                $reference['output_id'] = 'remote-pdf-' . $cloud['job_id'];
            }
        }
        return $reference;
    }

    /**
     * @param array<string,mixed> $reference
     */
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

    /**
     * @param array<string,mixed> $payload
     */
    private static function resolve_market_context(array $payload): string
    {
        if (!empty($payload['market_context'])) {
            return sanitize_text_field((string) $payload['market_context']);
        }

        if (isset($payload['meta']) && is_array($payload['meta'])) {
            if (!empty($payload['meta']['market_context'])) {
                return sanitize_text_field((string) $payload['meta']['market_context']);
            }
            if (isset($payload['meta']['market']) && is_array($payload['meta']['market']) && !empty($payload['meta']['market']['context'])) {
                return sanitize_text_field((string) $payload['meta']['market']['context']);
            }
        }

        return '';
    }

    private static function sanitize_reference(string $reference): string
    {
        $reference = trim(str_replace("\0", '', $reference));
        if ($reference === '') {
            return '';
        }

        return preg_match('#^[a-z]+://#i', $reference)
            ? esc_url_raw($reference)
            : wp_normalize_path($reference);
    }

    /**
     * @param array<string,mixed> $current
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    private static function merge_output_reference(FB_Document_Origin $origin, int $resource_id, array $current, array $args): array
    {
        $snapshot = self::read_snapshot($origin, $resource_id);
        $document = isset($snapshot['document']) && is_array($snapshot['document']) ? $snapshot['document'] : [];
        $doc = isset($snapshot['doc']) && is_array($snapshot['doc']) ? $snapshot['doc'] : [];
        $numbering = isset($snapshot['numbering']) && is_array($snapshot['numbering']) ? $snapshot['numbering'] : [];
        $meta_numbering = isset($snapshot['meta']['numbering']) && is_array($snapshot['meta']['numbering']) ? $snapshot['meta']['numbering'] : [];
        $generated_at = isset($args['generated_at']) && (string) $args['generated_at'] !== ''
            ? (string) $args['generated_at']
            : ((string) ($current['generated_at'] ?? current_time('mysql')));
        $flow_type = isset($args['flow_type']) && (string) $args['flow_type'] !== ''
            ? sanitize_key((string) $args['flow_type'])
            : sanitize_key((string) ($current['flow_type'] ?? ($snapshot['flow_type'] ?? '')));
        $storage_path = isset($args['storage_path']) ? self::sanitize_reference((string) $args['storage_path']) : (string) ($current['storage_path'] ?? '');
        $output_status = sanitize_key((string) ($args['output_status'] ?? ($current['output_status'] ?? 'output_pending')));
        $resource_key = $origin->key() . '-' . $resource_id;
        $output_id = isset($args['output_id']) && (string) $args['output_id'] !== ''
            ? sanitize_text_field((string) $args['output_id'])
            : ('pdf-' . $resource_key);
        $document_id = '';
        if (!empty($doc['number']) && is_string($doc['number'])) {
            $document_id = sanitize_text_field($doc['number']);
        } elseif (!empty($document['issued_at']) && is_string($document['issued_at'])) {
            $document_id = sanitize_text_field($resource_key . '-' . str_replace([' ', ':'], ['-', ''], $document['issued_at']));
        }
        $logical_key = self::resolve_logical_key($document, $doc, $numbering, $meta_numbering, $document_id);

        return [
            'output_id' => $output_id,
            'document_id' => $document_id,
            'logical_key' => $logical_key,
            'output_type' => 'pdf',
            'output_status' => $output_status,
            'storage_path' => $storage_path,
            'generated_at' => $generated_at,
            'is_current' => isset($args['is_current']) ? (bool) $args['is_current'] : true,
            'flow_type' => $flow_type,
        ];
    }

    /**
     * @param array<string,mixed> $document
     * @param array<string,mixed> $doc
     * @param array<string,mixed> $numbering
     * @param array<string,mixed> $meta_numbering
     */
    private static function resolve_logical_key(array $document, array $doc, array $numbering, array $meta_numbering, string $document_id): string
    {
        $candidates = [
            $document['logical_key'] ?? '',
            $doc['logical_key'] ?? '',
            $numbering['logical_key'] ?? '',
            $meta_numbering['logical_key'] ?? '',
        ];

        foreach ($candidates as $candidate) {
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
}
