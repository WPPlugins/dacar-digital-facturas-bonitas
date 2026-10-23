<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Snapshot inmutable que integra identidad lingüística y física documental.
 */
final class FB_Document_I18n_Snapshot_V2
{
    public const META_NAMESPACE = '_dacar_fb_document_i18n_snapshot_v2';
    public const SCHEMA_VERSION = 2;
    private const LOCK_TIMEOUT_SECONDS = 10;

    public static function persist($order_or_id, string $document_identity, array $snapshot, array $coverage): array
    {
        $order_id = self::resolve_order_id($order_or_id);
        $document_identity = self::normalize_identity($document_identity);
        if ($order_id <= 0 || $document_identity === '') {
            return self::failure('invalid_document_identity');
        }
        if (
            empty($coverage['ok'])
            || ($coverage['status'] ?? '') !== 'complete'
            || strtolower((string) ($coverage['contract_hash'] ?? '')) !== FB_Document_Message_Contract::V2_SHA256
            || !isset($coverage['messages'])
            || !is_array($coverage['messages'])
        ) {
            return self::failure('incomplete_document_contract');
        }

        $normalized = self::normalize_snapshot($document_identity, $snapshot, $coverage);
        if (empty($normalized['ok'])) {
            return $normalized;
        }
        $entry = $normalized['snapshot'];

        $lock = self::acquire_lock($order_id);
        if (empty($lock['ok'])) {
            return $lock;
        }

        try {
            self::clear_order_caches($order_id);
            $container = self::read_container($order_id);
            if (empty($container['ok'])) {
                return $container;
            }
            $storage_key = self::storage_key($document_identity);
            if (isset($container['entries'][$storage_key])) {
                $existing = self::validate_stored_entry($container['entries'][$storage_key], $document_identity);
                if (empty($existing['ok'])) {
                    return $existing;
                }
                if (self::equivalent_snapshots($existing['snapshot'], $entry)) {
                    return [
                        'ok' => true,
                        'status' => 'existing',
                        'error_code' => '',
                        'snapshot' => $existing['snapshot'],
                    ];
                }
                return self::failure('snapshot_conflict');
            }

            // Existing snapshots retain idempotence; newly persisted identities must be current.
            $current_identity = FB_Document_Family_Registry::validate_identity($entry, true);
            if (empty($current_identity['ok'])) {
                return self::failure((string) ($current_identity['error_code'] ?? 'invalid_document_family'));
            }

            $container['entries'][$storage_key] = $entry;
            if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
                return self::failure('order_meta_unavailable');
            }
            if (!FB_Order_Meta::set($order_id, self::META_NAMESPACE, [
                'schema_version' => self::SCHEMA_VERSION,
                'entries' => $container['entries'],
            ])) {
                return self::failure('snapshot_persistence_failed');
            }

            $verified = self::read($order_id, $document_identity, false);
            if (empty($verified['ok'])) {
                return self::failure('snapshot_verification_failed');
            }
            if (!hash_equals(self::canonical_hash($entry), self::canonical_hash($verified['snapshot']))) {
                return self::failure('snapshot_verification_mismatch');
            }

            return [
                'ok' => true,
                'status' => 'created',
                'error_code' => '',
                'snapshot' => $verified['snapshot'],
            ];
        } finally {
            self::release_lock($lock['name']);
        }
    }

    public static function read($order_or_id, string $document_identity, bool $use_lock = true): array
    {
        $order_id = self::resolve_order_id($order_or_id);
        $document_identity = self::normalize_identity($document_identity);
        if ($order_id <= 0 || $document_identity === '') {
            return self::failure('invalid_document_identity');
        }

        $lock = ['ok' => true, 'name' => ''];
        if ($use_lock) {
            $lock = self::acquire_lock($order_id);
            if (empty($lock['ok'])) {
                return $lock;
            }
        }

        try {
            self::clear_order_caches($order_id);
            $container = self::read_container($order_id);
            if (empty($container['ok'])) {
                return $container;
            }
            $storage_key = self::storage_key($document_identity);
            if (!isset($container['entries'][$storage_key])) {
                return self::failure('snapshot_not_found');
            }
            $validated = self::validate_stored_entry($container['entries'][$storage_key], $document_identity);
            if (empty($validated['ok'])) {
                return $validated;
            }
            return [
                'ok' => true,
                'status' => 'found',
                'error_code' => '',
                'snapshot' => $validated['snapshot'],
            ];
        } finally {
            if ($use_lock) {
                self::release_lock($lock['name']);
            }
        }
    }

    public static function read_all($order_or_id): array
    {
        $order_id = self::resolve_order_id($order_or_id);
        if ($order_id <= 0) {
            return self::failure('invalid_order');
        }
        $lock = self::acquire_lock($order_id);
        if (empty($lock['ok'])) {
            return $lock;
        }
        try {
            self::clear_order_caches($order_id);
            return self::read_container($order_id);
        } finally {
            self::release_lock($lock['name']);
        }
    }

    /**
     * Valida una copia V2 ya adjunta al payload sin consultar ni modificar meta.
     * Builder usa esta puerta para no confiar en estructuras parciales o
     * alteradas después de la relectura persistente del Runtime.
     */
    public static function validate_snapshot(array $snapshot): array
    {
        $document_identity = self::normalize_identity((string) ($snapshot['document_identity'] ?? ''));
        if ($document_identity === '') {
            return self::failure('invalid_document_identity');
        }

        return self::validate_stored_entry($snapshot, $document_identity);
    }

    public static function visual_identity_hash(array $snapshot): string
    {
        $fields = [
            'schema_version', 'document_identity', 'numbering_line',
            'document_type', 'document_scope', 'raw_family_id',
            'effective_family_id', 'family_version', 'template_slug',
            'template_version', 'template_sha256',
            'fiscal_vocabulary_profile', 'requested_locale',
            'effective_locale', 'fallback_reason', 'source_locale',
            'message_contract_schema', 'message_contract_sha256',
            'catalog_revision', 'catalog_sha256', 'html_lang',
            'text_direction', 'format_profile', 'resolved_messages',
            'resolved_messages_sha256', 'coverage_status', 'provenance',
        ];
        $identity = [];
        foreach ($fields as $field) {
            $identity[$field] = $snapshot[$field] ?? null;
        }
        return self::canonical_hash([
            'visual_identity_schema' => 1,
            'identity' => $identity,
        ]);
    }

    public static function canonical_hash(array $value): string
    {
        $value = self::sort_recursive($value);
        $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    private static function normalize_snapshot(string $document_identity, array $snapshot, array $coverage): array
    {
        $contract_hash = strtolower(trim((string) ($coverage['contract_hash'] ?? '')));
        $messages = $coverage['messages'] ?? [];
        $message_validation = FB_Document_Message_Contract::validate_historical_messages($contract_hash, $messages);
        if (
            empty($message_validation['ok'])
            || !hash_equals(FB_Document_Message_Contract::V2_SHA256, $contract_hash)
        ) {
            return self::failure('invalid_message_contract');
        }

        $normalized = [
            'schema_version' => self::SCHEMA_VERSION,
            'document_identity' => $document_identity,
            'numbering_line' => self::token((string) ($snapshot['numbering_line'] ?? '')),
            'document_type' => self::token((string) ($snapshot['document_type'] ?? '')),
            'document_scope' => self::token((string) ($snapshot['document_scope'] ?? '')),
            'raw_family_id' => self::token((string) ($snapshot['raw_family_id'] ?? '')),
            'effective_family_id' => self::token((string) ($snapshot['effective_family_id'] ?? '')),
            'family_version' => (int) ($snapshot['family_version'] ?? 0),
            'template_slug' => self::token((string) ($snapshot['template_slug'] ?? '')),
            'template_version' => (int) ($snapshot['template_version'] ?? 0),
            'template_sha256' => strtolower(trim((string) ($snapshot['template_sha256'] ?? ''))),
            'fiscal_vocabulary_profile' => self::token((string) ($snapshot['fiscal_vocabulary_profile'] ?? '')),
            'requested_locale' => FB_Document_Locale_Context::normalize_locale((string) ($snapshot['requested_locale'] ?? '')),
            'effective_locale' => FB_Document_Locale_Context::normalize_locale((string) ($snapshot['effective_locale'] ?? '')),
            'fallback_reason' => self::token((string) ($snapshot['fallback_reason'] ?? '')),
            'source_locale' => FB_Document_Locale_Context::normalize_locale((string) ($snapshot['source_locale'] ?? '')),
            'message_contract_schema' => (int) ($snapshot['message_contract_schema'] ?? 0),
            'message_contract_sha256' => $contract_hash,
            'catalog_revision' => self::plain_text((string) ($snapshot['catalog_revision'] ?? '')),
            'catalog_sha256' => strtolower(trim((string) ($snapshot['catalog_sha256'] ?? ''))),
            'html_lang' => self::normalize_html_lang((string) ($snapshot['html_lang'] ?? '')),
            'text_direction' => strtolower(trim((string) ($snapshot['text_direction'] ?? ''))),
            'format_profile' => self::normalize_format_profile($snapshot['format_profile'] ?? null),
            'resolved_messages' => $messages,
            'resolved_messages_sha256' => self::canonical_hash($messages),
            'coverage_status' => 'complete',
            'provenance' => self::token((string) ($snapshot['provenance'] ?? '')),
        ];

        if (
            $normalized['numbering_line'] === ''
            || $normalized['document_type'] === ''
            || $normalized['document_scope'] === ''
            || $normalized['raw_family_id'] === ''
            || $normalized['effective_family_id'] === ''
            || $normalized['family_version'] <= 0
            || $normalized['template_slug'] === ''
            || $normalized['template_version'] <= 0
            || !self::is_sha256($normalized['template_sha256'])
            || $normalized['fiscal_vocabulary_profile'] === ''
            || $normalized['requested_locale'] === ''
            || $normalized['effective_locale'] === ''
            || $normalized['fallback_reason'] === ''
            || $normalized['source_locale'] === ''
            || $normalized['message_contract_schema'] !== 2
            || $normalized['catalog_revision'] === ''
            || !self::is_sha256($normalized['catalog_sha256'])
            || $normalized['html_lang'] === ''
            || !in_array($normalized['text_direction'], ['ltr', 'rtl'], true)
            || empty($normalized['format_profile'])
            || !in_array($normalized['provenance'], ['new_document', 'legacy_adoption'], true)
        ) {
            return self::failure('invalid_snapshot_schema');
        }

        $expected_document = $normalized['document_identity'] === 'free_cortesia'
            ? ['type' => 'courtesy_document', 'scope' => 'non_fiscal']
            : ($normalized['document_identity'] === 'free_simplificada'
                ? ['type' => $normalized['document_type'] === 'generic_invoice' && $normalized['provenance'] === 'new_document' ? 'generic_invoice' : 'simplified_invoice', 'scope' => 'fiscal_candidate']
                : []);
        if (
            empty($expected_document)
            || $normalized['numbering_line'] !== $normalized['document_identity']
            || $normalized['document_type'] !== $expected_document['type']
            || $normalized['document_scope'] !== $expected_document['scope']
            || !hash_equals($normalized['catalog_sha256'], $normalized['resolved_messages_sha256'])
        ) {
            return self::failure('incompatible_document_snapshot_identity');
        }

        if ($normalized['raw_family_id'] !== $normalized['effective_family_id'] && $normalized['provenance'] !== 'legacy_adoption') {
            return self::failure('invalid_family_alias_provenance');
        }
        if (
            $normalized['provenance'] === 'new_document'
            && $normalized['raw_family_id'] !== $normalized['effective_family_id']
        ) {
            return self::failure('invalid_family_alias_provenance');
        }
        if (
            $normalized['provenance'] === 'legacy_adoption'
            && (
                $normalized['raw_family_id'] !== FB_Document_Family_Registry::LEGACY_FAMILY_VAT_GST
                || $normalized['effective_family_id'] !== FB_Document_Family_Registry::FAMILY_VAT_GST
            )
        ) {
            return self::failure('invalid_legacy_family_adoption');
        }
        $family = FB_Document_Family_Registry::validate_identity($normalized, false);
        if (empty($family['ok'])) {
            return self::failure((string) ($family['error_code'] ?? 'invalid_document_family'));
        }

        $normalized['visual_identity_sha256'] = self::visual_identity_hash($normalized);
        $provided_visual_hash = strtolower(trim((string) ($snapshot['visual_identity_sha256'] ?? '')));
        if ($provided_visual_hash !== '' && !hash_equals($normalized['visual_identity_sha256'], $provided_visual_hash)) {
            return self::failure('visual_identity_hash_mismatch');
        }
        $created_at = self::plain_text((string) ($snapshot['created_at'] ?? ''));
        $normalized['created_at'] = $created_at !== ''
            ? $created_at
            : (function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s'));

        return ['ok' => true, 'snapshot' => $normalized];
    }

    private static function validate_stored_entry($entry, string $document_identity): array
    {
        if (!is_array($entry) || (int) ($entry['schema_version'] ?? 0) !== self::SCHEMA_VERSION) {
            return self::failure('invalid_stored_snapshot');
        }
        if (!isset($entry['document_identity']) || !hash_equals($document_identity, (string) $entry['document_identity'])) {
            return self::failure('snapshot_identity_mismatch');
        }
        $messages = isset($entry['resolved_messages']) && is_array($entry['resolved_messages'])
            ? $entry['resolved_messages']
            : [];
        $normalized = self::normalize_snapshot($document_identity, $entry, [
            'ok' => true,
            'status' => 'complete',
            'contract_hash' => (string) ($entry['message_contract_sha256'] ?? ''),
            'messages' => $messages,
        ]);
        if (empty($normalized['ok'])) {
            return self::failure('invalid_stored_snapshot');
        }
        if (!hash_equals(self::canonical_hash($entry), self::canonical_hash($normalized['snapshot']))) {
            return self::failure('stored_snapshot_schema_mismatch');
        }
        return ['ok' => true, 'snapshot' => $entry];
    }

    private static function read_container(int $order_id): array
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return self::failure('order_meta_unavailable');
        }
        $container = FB_Order_Meta::get($order_id, self::META_NAMESPACE, true, []);
        if ($container === '' || $container === null || $container === []) {
            return [
                'ok' => true,
                'status' => 'empty',
                'error_code' => '',
                'schema_version' => self::SCHEMA_VERSION,
                'entries' => [],
            ];
        }
        if (
            !is_array($container)
            || (int) ($container['schema_version'] ?? 0) !== self::SCHEMA_VERSION
            || !isset($container['entries'])
            || !is_array($container['entries'])
        ) {
            return self::failure('invalid_snapshot_container');
        }
        return [
            'ok' => true,
            'status' => 'loaded',
            'error_code' => '',
            'schema_version' => self::SCHEMA_VERSION,
            'entries' => $container['entries'],
        ];
    }

    private static function clear_order_caches(int $order_id): void
    {
        if ($order_id <= 0) {
            return;
        }
        if (function_exists('wc_get_container') && class_exists('Automattic\\WooCommerce\\Caches\\OrderCache')) {
            try {
                $cache = wc_get_container()->get('Automattic\\WooCommerce\\Caches\\OrderCache');
                if (is_object($cache) && method_exists($cache, 'remove')) {
                    $cache->remove($order_id);
                }
            } catch (\Throwable $error) {
                // Continúa con las capas restantes.
            }
        }
        if (class_exists('WC_Data_Store')) {
            try {
                $store = \WC_Data_Store::load('order');
                if (is_object($store) && method_exists($store, 'clear_cached_data')) {
                    $store->clear_cached_data([$order_id]);
                }
            } catch (\Throwable $error) {
                // WooCommerce antiguo: usar invalidación genérica.
            }
        }
        if (function_exists('wp_cache_delete')) {
            if (class_exists('WC_Order') && method_exists('WC_Order', 'generate_meta_cache_key')) {
                wp_cache_delete(\WC_Order::generate_meta_cache_key($order_id, 'orders'), 'orders');
            }
            wp_cache_delete($order_id, 'post_meta');
        }
    }

    private static function acquire_lock(int $order_id): array
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')) {
            return self::failure('snapshot_lock_unavailable');
        }
        $name = self::lock_name($order_id);
        $result = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::LOCK_TIMEOUT_SECONDS));
        if ((string) $result !== '1') {
            return self::failure('snapshot_lock_timeout');
        }
        return ['ok' => true, 'name' => $name];
    }

    private static function release_lock(string $name): void
    {
        global $wpdb;
        if ($name === '' || !isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')) {
            return;
        }
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
    }

    private static function lock_name(int $order_id): string
    {
        return 'dacar_fb_i18n_' . substr(hash('sha256', $order_id . '|' . self::META_NAMESPACE), 0, 40);
    }

    private static function resolve_order_id($order_or_id): int
    {
        if (is_object($order_or_id) && method_exists($order_or_id, 'get_id')) {
            return absint($order_or_id->get_id());
        }
        return absint($order_or_id);
    }

    private static function normalize_identity(string $identity): string
    {
        $identity = trim(str_replace("\0", '', $identity));
        return $identity !== '' && strlen($identity) <= 191 ? $identity : '';
    }

    private static function storage_key(string $document_identity): string
    {
        return hash('sha256', $document_identity);
    }

    private static function normalize_format_profile($profile): array
    {
        if (!is_array($profile)) {
            return [];
        }
        $required = [
            'schema_version', 'date_pattern', 'decimal_separator',
            'thousands_separator', 'currency_pattern', 'currency_spacing',
            'percent_pattern', 'decimals',
        ];
        foreach ($required as $key) {
            if (!array_key_exists($key, $profile) || (!is_scalar($profile[$key]) && $profile[$key] !== null)) {
                return [];
            }
        }
        $decimals = (int) $profile['decimals'];
        if ((int) $profile['schema_version'] <= 0 || $decimals < 0 || $decimals > 8) {
            return [];
        }
        return [
            'schema_version' => (int) $profile['schema_version'],
            'date_pattern' => (string) $profile['date_pattern'],
            'decimal_separator' => (string) $profile['decimal_separator'],
            'thousands_separator' => (string) $profile['thousands_separator'],
            'currency_pattern' => (string) $profile['currency_pattern'],
            'currency_spacing' => (string) $profile['currency_spacing'],
            'percent_pattern' => (string) $profile['percent_pattern'],
            'decimals' => $decimals,
        ];
    }

    private static function normalize_html_lang(string $lang): string
    {
        $lang = trim(str_replace('_', '-', $lang));
        return preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,16}){0,2}$/', $lang) ? $lang : '';
    }

    private static function token(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_.-]+/', '_', $value);
        return trim((string) $value, '_');
    }

    private static function plain_text(string $value): string
    {
        $value = trim(str_replace("\0", '', $value));
        return function_exists('sanitize_text_field') ? sanitize_text_field($value) : $value;
    }

    private static function is_sha256($value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', strtolower($value)) === 1;
    }

    private static function equivalent_snapshots(array $existing, array $candidate): bool
    {
        unset($existing['created_at'], $candidate['created_at']);
        return hash_equals(self::canonical_hash($existing), self::canonical_hash($candidate));
    }

    private static function sort_recursive(array $value): array
    {
        $is_list = $value === [] || array_keys($value) === range(0, count($value) - 1);
        if ($is_list) {
            return array_map(static function ($item) {
                return is_array($item) ? self::sort_recursive($item) : $item;
            }, $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sort_recursive($item);
            }
        }
        return $value;
    }

    private static function failure(string $error_code): array
    {
        return [
            'ok' => false,
            'status' => 'error',
            'error_code' => $error_code,
            'snapshot' => [],
        ];
    }
}
