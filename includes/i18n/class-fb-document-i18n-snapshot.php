<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Persistencia inmutable de la identidad lingüística documental.
 */
final class FB_Document_I18n_Snapshot
{
    public const META_NAMESPACE = '_dacar_fb_document_i18n_snapshot_v1';
    public const SCHEMA_VERSION = 1;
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
            || empty($coverage['contract_hash'])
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

            $container['entries'][$storage_key] = $entry;
            $storage = [
                'schema_version' => self::SCHEMA_VERSION,
                'entries' => $container['entries'],
            ];
            if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
                return self::failure('order_meta_unavailable');
            }
            if (!FB_Order_Meta::set($order_id, self::META_NAMESPACE, $storage)) {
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

    private static function normalize_snapshot(string $document_identity, array $snapshot, array $coverage): array
    {
        $contract_hash = strtolower(trim((string) ($coverage['contract_hash'] ?? '')));
        $messages = $coverage['messages'] ?? [];
        $historical_validation = class_exists(__NAMESPACE__ . '\\FB_Document_Message_Contract')
            ? FB_Document_Message_Contract::validate_historical_messages($contract_hash, $messages)
            : ['ok' => false];
        if (empty($historical_validation['ok'])) {
            return self::failure('invalid_message_contract');
        }

        $requested_locale = FB_Document_Locale_Context::normalize_locale((string) ($snapshot['requested_locale'] ?? ''));
        $effective_locale = FB_Document_Locale_Context::normalize_locale((string) ($snapshot['effective_locale'] ?? ''));
        $source_locale = FB_Document_Locale_Context::normalize_locale((string) ($snapshot['source_locale'] ?? ''));
        $numbering_line = self::token((string) ($snapshot['numbering_line'] ?? ''));
        $family_id = self::token((string) ($snapshot['family_id'] ?? ''));
        $vocabulary_profile = self::token((string) ($snapshot['fiscal_vocabulary_profile'] ?? ''));
        $fallback_reason = self::token((string) ($snapshot['fallback_reason'] ?? ''));
        $catalog_revision = self::plain_text((string) ($snapshot['catalog_revision'] ?? ''));
        $catalog_sha256 = strtolower(trim((string) ($snapshot['catalog_sha256'] ?? '')));
        $html_lang = self::normalize_html_lang((string) ($snapshot['html_lang'] ?? ''));
        $text_direction = strtolower(trim((string) ($snapshot['text_direction'] ?? '')));
        $format_profile = self::normalize_format_profile($snapshot['format_profile'] ?? null);

        if (
            $requested_locale === ''
            || $effective_locale === ''
            || $source_locale === ''
            || $numbering_line === ''
            || $family_id === ''
            || $vocabulary_profile === ''
            || $fallback_reason === ''
            || $catalog_revision === ''
            || !preg_match('/^[a-f0-9]{64}$/', $catalog_sha256)
            || !preg_match('/^[a-f0-9]{64}$/', $contract_hash)
            || $html_lang === ''
            || !in_array($text_direction, ['ltr', 'rtl'], true)
            || empty($format_profile)
        ) {
            return self::failure('invalid_snapshot_schema');
        }

        $created_at = self::plain_text((string) ($snapshot['created_at'] ?? ''));
        if ($created_at === '') {
            $created_at = function_exists('current_time')
                ? (string) current_time('mysql')
                : gmdate('Y-m-d H:i:s');
        }

        $normalized = [
            'schema_version' => self::SCHEMA_VERSION,
            'document_identity' => $document_identity,
            'numbering_line' => $numbering_line,
            'family_id' => $family_id,
            'fiscal_vocabulary_profile' => $vocabulary_profile,
            'requested_locale' => $requested_locale,
            'effective_locale' => $effective_locale,
            'fallback_reason' => $fallback_reason,
            'source_locale' => $source_locale,
            'message_contract_sha256' => $contract_hash,
            'catalog_revision' => $catalog_revision,
            'catalog_sha256' => $catalog_sha256,
            'html_lang' => $html_lang,
            'text_direction' => $text_direction,
            'format_profile' => $format_profile,
            'coverage_status' => 'complete',
            'resolved_messages' => $messages,
            'resolved_messages_sha256' => self::canonical_hash($messages),
            'created_at' => $created_at,
        ];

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
        if (($entry['coverage_status'] ?? '') !== 'complete') {
            return self::failure('invalid_stored_coverage');
        }

        $contract_hash = strtolower(trim((string) ($entry['message_contract_sha256'] ?? '')));
        $messages = isset($entry['resolved_messages']) && is_array($entry['resolved_messages'])
            ? $entry['resolved_messages']
            : [];
        $validation = FB_Document_Message_Contract::validate_historical_messages($contract_hash, $messages);
        if (empty($validation['ok'])) {
            return self::failure('invalid_stored_messages');
        }

        $messages_hash = strtolower(trim((string) ($entry['resolved_messages_sha256'] ?? '')));
        if (!preg_match('/^[a-f0-9]{64}$/', $messages_hash) || !hash_equals($messages_hash, self::canonical_hash($messages))) {
            return self::failure('stored_messages_hash_mismatch');
        }

        $normalized = self::normalize_snapshot(
            $document_identity,
            $entry,
            [
                'ok' => true,
                'status' => 'complete',
                'contract_hash' => $contract_hash,
                'messages' => $messages,
            ]
        );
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

    /**
     * Fuerza una lectura CRUD posterior al lock y evita reutilizar un
     * WC_Order cargado antes de entrar en la sección crítica.
     */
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
                // Continúa con las capas de caché CRUD restantes.
            }
        }

        if (class_exists('WC_Data_Store')) {
            try {
                $data_store = \WC_Data_Store::load('order');
                if (is_object($data_store) && method_exists($data_store, 'clear_cached_data')) {
                    $data_store->clear_cached_data([$order_id]);
                }
            } catch (\Throwable $error) {
                // WooCommerce antiguo: se aplican las invalidaciones genéricas.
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
        $query = $wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::LOCK_TIMEOUT_SECONDS);
        $result = $wpdb->get_var($query);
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
            'schema_version',
            'date_pattern',
            'decimal_separator',
            'thousands_separator',
            'currency_pattern',
            'currency_spacing',
            'percent_pattern',
            'decimals',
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

    private static function canonical_hash(array $value): string
    {
        $value = self::sort_recursive($value);
        $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    private static function equivalent_snapshots(array $existing, array $candidate): bool
    {
        unset($existing['created_at'], $candidate['created_at']);

        return hash_equals(self::canonical_hash($existing), self::canonical_hash($candidate));
    }

    private static function sort_recursive(array $value): array
    {
        if (self::is_list($value)) {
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

    private static function is_list(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) === range(0, count($value) - 1);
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
