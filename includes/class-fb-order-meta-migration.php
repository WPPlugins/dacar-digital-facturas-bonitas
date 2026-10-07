<?php
/**
 * One-time migration for Facturas Bonitas order metadata.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Order_Meta_Migration
{
    public const TARGET_VERSION = 1;
    public const MARKER_OPTION = 'dacar_fb_order_meta_migration_version';
    public const STATE_OPTION = 'dacar_fb_order_meta_migration_state_v1';
    public const LOCK_OPTION = 'dacar_fb_order_meta_migration_lock_v1';
    public const CRON_HOOK = 'dacar_fb_order_meta_migration_batch';

    private const BATCH_SIZE = 20;
    private const LOCK_TTL = 120;
    private const MAX_CONSECUTIVE_PROGRESS_PASSES = 3;
    private const MAX_CONSECUTIVE_NO_PROGRESS_PASSES = 1;

    private const META_MAP = [
        '_fb_courtesy_document_generated_at' => '_dacar_fb_courtesy_document_generated_at',
        '_fb_courtesy_document_logical_key' => '_dacar_fb_courtesy_document_logical_key',
        '_fb_courtesy_document_number' => '_dacar_fb_courtesy_document_number',
        '_fb_courtesy_document_operational_footprint_v1' => '_dacar_fb_courtesy_document_operational_footprint_v1',
        '_fb_courtesy_document_output_reference_v1' => '_dacar_fb_courtesy_document_output_reference_v1',
        '_fb_courtesy_document_path' => '_dacar_fb_courtesy_document_path',
        '_fb_courtesy_document_snapshot_v1' => '_dacar_fb_courtesy_document_snapshot_v1',
        '_fb_document_operational_footprint_v1' => '_dacar_fb_document_operational_footprint_v1',
        '_fb_document_output_reference_v1' => '_dacar_fb_document_output_reference_v1',
        '_fb_document_remote_obligation_v1' => '_dacar_fb_document_remote_obligation_v1',
        '_fb_document_snapshot_v1' => '_dacar_fb_document_snapshot_v1',
        '_fb_generation_blocked_at' => '_dacar_fb_generation_blocked_at',
        '_fb_generation_blocked_code' => '_dacar_fb_generation_blocked_code',
        '_fb_generation_blocked_items_count' => '_dacar_fb_generation_blocked_items_count',
        '_fb_generation_blocked_max_items' => '_dacar_fb_generation_blocked_max_items',
        '_fb_generation_blocked_message' => '_dacar_fb_generation_blocked_message',
        '_fb_invoice_generated_at' => '_dacar_fb_invoice_generated_at',
        '_fb_invoice_generation_attempts' => '_dacar_fb_invoice_generation_attempts',
        '_fb_invoice_generation_error' => '_dacar_fb_invoice_generation_error',
        '_fb_invoice_generation_failure_noted' => '_dacar_fb_invoice_generation_failure_noted',
        '_fb_invoice_generation_status' => '_dacar_fb_invoice_generation_status',
        '_fb_invoice_generation_updated_at' => '_dacar_fb_invoice_generation_updated_at',
        '_fb_invoice_number' => '_dacar_fb_invoice_number',
        '_fb_invoice_path' => '_dacar_fb_invoice_path',
        '_fb_numbering_line' => '_dacar_fb_numbering_line',
    ];

    public static function init(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'run_batch']);
        self::schedule_if_needed();
    }

    public static function map(): array
    {
        return self::META_MAP;
    }

    public static function is_complete(): bool
    {
        return (int) get_option(self::MARKER_OPTION, 0) >= self::TARGET_VERSION;
    }

    /**
     * Resolve a missing new key from its exact legacy pair in this order only.
     *
     * @return array{handled:bool,ok:bool,value:mixed}
     */
    public static function migrate_for_read($order, string $current_key): array
    {
        if (self::is_complete()) {
            return ['handled' => false, 'ok' => true, 'value' => null];
        }

        $legacy_key = array_search($current_key, self::META_MAP, true);
        if (!is_string($legacy_key)) {
            return ['handled' => false, 'ok' => true, 'value' => null];
        }

        $current = self::inspect_key($order, $current_key);
        if ($current['count'] === 1) {
            return ['handled' => true, 'ok' => true, 'value' => $current['value']];
        }
        if ($current['conflict']) {
            self::log_blocked('order_meta_current_cardinality_conflict');
            return ['handled' => true, 'ok' => false, 'value' => null];
        }

        $legacy = self::inspect_key($order, $legacy_key);
        if ($legacy['count'] === 0) {
            return ['handled' => false, 'ok' => true, 'value' => null];
        }

        $result = self::migrate_order($order, $current_key);
        if ($result['conflicts'] > 0) {
            self::log_blocked('order_meta_lazy_migration_failed');
            return ['handled' => true, 'ok' => false, 'value' => null];
        }
        $resolved = self::inspect_key($result['order'], $current_key);
        if ($resolved['count'] === 1 && !$resolved['conflict']) {
            return ['handled' => true, 'ok' => true, 'value' => $resolved['value']];
        }

        self::log_blocked('order_meta_lazy_migration_failed');
        return ['handled' => true, 'ok' => false, 'value' => null];
    }

    public static function run_batch(): void
    {
        if (self::is_complete()) {
            return;
        }

        $token = self::acquire_lock();
        if ($token === '') {
            return;
        }

        try {
            $state = self::read_state();
            if (($state['status'] ?? '') === 'blocked') {
                return;
            }
            if (!function_exists('wc_get_orders')) {
                self::block($state, 'woocommerce_order_query_unavailable', $token);
                return;
            }

            $orders = wc_get_orders([
                'limit' => self::BATCH_SIZE,
                'paged' => max(1, (int) $state['page']),
                'orderby' => 'ID',
                'order' => 'ASC',
                'return' => 'objects',
            ]);
            if (!is_array($orders)) {
                self::block($state, 'woocommerce_order_query_invalid', $token);
                return;
            }

            $batch = [
                'orders_seen' => 0,
                'orders_migrated' => 0,
                'legacy_pairs_seen' => 0,
                'pairs_migrated' => 0,
                'conflicts' => 0,
            ];

            foreach ($orders as $order) {
                $result = self::migrate_order($order);
                $batch['orders_seen']++;
                $batch['legacy_pairs_seen'] += $result['legacy_seen'];
                $batch['pairs_migrated'] += $result['migrated'];
                $batch['conflicts'] += $result['conflicts'];
                if ($result['migrated'] > 0) {
                    $batch['orders_migrated']++;
                }
            }

            foreach ($batch as $key => $value) {
                $state['totals'][$key] = (int) ($state['totals'][$key] ?? 0) + $value;
            }
            $state['pass_legacy_seen'] += $batch['legacy_pairs_seen'];
            $state['pass_migrated'] += $batch['pairs_migrated'];
            $state['pass_conflicts'] += $batch['conflicts'];

            if ($state['pass_conflicts'] > 0) {
                self::block($state, 'order_meta_migration_conflict', $token);
                return;
            }

            $end_of_pass = count($orders) < self::BATCH_SIZE;
            if (!$end_of_pass) {
                $state['page']++;
                if (!self::store_state($state, $token)) {
                    return;
                }
                self::schedule_next();
                return;
            }

            if ($state['pass_legacy_seen'] === 0 && $state['pass_migrated'] === 0) {
                self::complete($token);
                return;
            }

            if ($state['pass_migrated'] === 0) {
                $state['no_progress_passes']++;
                if ($state['no_progress_passes'] >= self::MAX_CONSECUTIVE_NO_PROGRESS_PASSES) {
                    self::block($state, 'order_meta_migration_not_converging', $token);
                    return;
                }
            } else {
                $state['progress_passes']++;
                $state['no_progress_passes'] = 0;
                if ($state['progress_passes'] >= self::MAX_CONSECUTIVE_PROGRESS_PASSES) {
                    self::block($state, 'order_meta_migration_not_converging', $token);
                    return;
                }
            }

            $state['pass']++;
            $state['page'] = 1;
            $state['pass_legacy_seen'] = 0;
            $state['pass_migrated'] = 0;
            $state['pass_conflicts'] = 0;
            if (self::store_state($state, $token)) {
                self::schedule_next();
            }
        } finally {
            self::release_lock($token);
        }
    }

    /**
     * @return array{order:mixed,legacy_seen:int,migrated:int,conflicts:int}
     */
    private static function migrate_order($order, ?string $only_current = null): array
    {
        $result = ['order' => $order, 'legacy_seen' => 0, 'migrated' => 0, 'conflicts' => 0];
        if (!self::order_compatible($order)) {
            $result['conflicts'] = 1;
            return $result;
        }

        $plans = [];
        foreach (self::META_MAP as $legacy_key => $current_key) {
            if ($only_current !== null && $current_key !== $only_current) {
                continue;
            }

            $legacy = self::inspect_key($order, $legacy_key);
            $current = self::inspect_key($order, $current_key);
            if ($legacy['count'] > 0) {
                $result['legacy_seen']++;
            }
            if ($legacy['conflict'] || $current['conflict']) {
                $result['conflicts']++;
                continue;
            }
            if ($legacy['count'] > 0 && $current['count'] > 0 && $legacy['value'] !== $current['value']) {
                $result['conflicts']++;
                continue;
            }
            if ($legacy['count'] === 0 && $current['count'] <= 1) {
                continue;
            }

            $value = $legacy['count'] > 0 ? $legacy['value'] : $current['value'];
            $plans[] = [
                'legacy' => $legacy_key,
                'current' => $current_key,
                'value' => $value,
                'remove_legacy' => $legacy['count'] > 0,
                'write_current' => $current['count'] !== 1,
            ];
        }

        $needs_copy_save = false;
        foreach ($plans as $plan) {
            if (!$plan['write_current']) {
                continue;
            }
            self::write_unique($order, $plan['current'], $plan['value']);
            $needs_copy_save = true;
        }
        if ($needs_copy_save && !self::persist_order($order)) {
            $result['conflicts']++;
            return $result;
        }

        $verified_order = self::reload_order($order);
        foreach ($plans as $plan) {
            $current = self::inspect_key($verified_order, $plan['current']);
            if ($current['count'] !== 1 || $current['conflict'] || $current['value'] !== $plan['value']) {
                $result['conflicts']++;
                return $result;
            }
        }

        $needs_delete_save = false;
        foreach ($plans as $plan) {
            if (!$plan['remove_legacy']) {
                continue;
            }
            $verified_order->delete_meta_data($plan['legacy']);
            $needs_delete_save = true;
        }
        if ($needs_delete_save && !self::persist_order($verified_order)) {
            $result['conflicts']++;
            return $result;
        }

        $final_order = self::reload_order($verified_order);
        foreach ($plans as $plan) {
            $current = self::inspect_key($final_order, $plan['current']);
            $legacy = self::inspect_key($final_order, $plan['legacy']);
            if (
                $current['count'] !== 1
                || $current['conflict']
                || $current['value'] !== $plan['value']
                || ($plan['remove_legacy'] && $legacy['count'] !== 0)
            ) {
                $result['conflicts']++;
                return $result;
            }
            if ($plan['remove_legacy']) {
                $result['migrated']++;
            }
        }
        $result['order'] = $final_order;
        return $result;
    }

    /**
     * @return array{count:int,value:mixed,conflict:bool}
     */
    private static function inspect_key($order, string $key): array
    {
        $values = [];
        if (!self::order_compatible($order) || !method_exists($order, 'get_meta_data')) {
            return ['count' => 0, 'value' => null, 'conflict' => false];
        }

        foreach ((array) $order->get_meta_data() as $meta) {
            $meta_key = null;
            $meta_value = null;
            if (is_object($meta) && isset($meta->key)) {
                $meta_key = (string) $meta->key;
                $meta_value = $meta->value;
            } elseif (is_object($meta) && method_exists($meta, 'get_data')) {
                $data = $meta->get_data();
                $meta_key = isset($data['key']) ? (string) $data['key'] : null;
                $meta_value = $data['value'] ?? null;
            } elseif (is_array($meta)) {
                $meta_key = isset($meta['key']) ? (string) $meta['key'] : null;
                $meta_value = $meta['value'] ?? null;
            }
            if ($meta_key === $key) {
                $values[] = $meta_value;
            }
        }

        if ($values === []) {
            return ['count' => 0, 'value' => null, 'conflict' => false];
        }
        $value = $values[0];
        foreach ($values as $candidate) {
            if ($candidate !== $value) {
                return ['count' => count($values), 'value' => $value, 'conflict' => true];
            }
        }
        return ['count' => count($values), 'value' => $value, 'conflict' => false];
    }

    private static function write_unique($order, string $key, $value): void
    {
        $order->delete_meta_data($key);
        if (method_exists($order, 'add_meta_data')) {
            $order->add_meta_data($key, $value, true);
            return;
        }
        $order->update_meta_data($key, $value);
    }

    private static function persist_order($order): bool
    {
        try {
            return (int) $order->save() > 0;
        } catch (\Throwable $error) {
            return false;
        }
    }

    private static function reload_order($order)
    {
        $order_id = method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
        if ($order_id > 0 && function_exists('wc_get_order')) {
            $reloaded = wc_get_order($order_id);
            if (self::order_compatible($reloaded)) {
                return $reloaded;
            }
        }
        return $order;
    }

    private static function order_compatible($order): bool
    {
        return is_object($order)
            && method_exists($order, 'get_id')
            && method_exists($order, 'get_meta_data')
            && method_exists($order, 'update_meta_data')
            && method_exists($order, 'delete_meta_data')
            && method_exists($order, 'save');
    }

    private static function schedule_if_needed(): void
    {
        $stored_state = get_option(self::STATE_OPTION, null);
        $state = is_array($stored_state)
            ? array_replace(self::default_state(), $stored_state)
            : self::default_state();
        if (self::is_complete() || ($state['status'] ?? '') === 'blocked') {
            return;
        }

        if ($stored_state === null) {
            $legacy_data_exists = self::legacy_data_exists();
            if ($legacy_data_exists === false) {
                self::complete_without_scan();
                return;
            }
        }

        self::schedule_next();
    }

    /**
     * Check for legacy order metadata without loading or scanning every order.
     *
     * One key is queried at a time because a single OR meta query makes
     * WooCommerce create one join per key in both order storage engines.
     * A null result keeps the conservative full migration path enabled.
     */
    private static function legacy_data_exists(): ?bool
    {
        if (!function_exists('wc_get_orders')) {
            return null;
        }

        foreach (array_keys(self::META_MAP) as $legacy_key) {
            try {
                $order_ids = wc_get_orders([
                    'limit' => 1,
                    'orderby' => 'ID',
                    'order' => 'ASC',
                    'return' => 'ids',
                    'meta_query' => [
                        [
                            'key' => $legacy_key,
                            'compare' => 'EXISTS',
                        ],
                    ],
                ]);
            } catch (\Throwable $error) {
                return null;
            }

            if (!is_array($order_ids)) {
                return null;
            }
            if ($order_ids !== []) {
                return true;
            }
        }

        return false;
    }

    private static function complete_without_scan(): void
    {
        $existing = get_option(self::MARKER_OPTION, null);
        if ($existing === null) {
            add_option(self::MARKER_OPTION, self::TARGET_VERSION, '', false);
        } else {
            update_option(self::MARKER_OPTION, self::TARGET_VERSION, false);
        }

        if (self::is_complete() && function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    private static function schedule_next(): void
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return;
        }
        if ((int) wp_next_scheduled(self::CRON_HOOK) > 0) {
            return;
        }
        wp_schedule_single_event(time() + 5, self::CRON_HOOK);
    }

    private static function default_state(): array
    {
        return [
            'version' => self::TARGET_VERSION,
            'status' => 'running',
            'pass' => 1,
            'page' => 1,
            'progress_passes' => 0,
            'no_progress_passes' => 0,
            'pass_legacy_seen' => 0,
            'pass_migrated' => 0,
            'pass_conflicts' => 0,
            'totals' => [],
            'error_code' => '',
        ];
    }

    private static function read_state(): array
    {
        $state = get_option(self::STATE_OPTION, []);
        return is_array($state) ? array_replace(self::default_state(), $state) : self::default_state();
    }

    private static function store_state(array $state, string $token): bool
    {
        if (!self::owns_lock($token)) {
            return false;
        }
        if (get_option(self::STATE_OPTION, null) === null) {
            return add_option(self::STATE_OPTION, $state, '', false);
        }
        return update_option(self::STATE_OPTION, $state, false) || get_option(self::STATE_OPTION) === $state;
    }

    private static function acquire_lock(): string
    {
        $token = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('dacar-fb-', true);
        $payload = ['token' => $token, 'expires_at' => time() + self::LOCK_TTL];
        if (add_option(self::LOCK_OPTION, $payload, '', false)) {
            return $token;
        }

        $current = get_option(self::LOCK_OPTION, []);
        if (!is_array($current) || (int) ($current['expires_at'] ?? 0) >= time()) {
            return '';
        }
        $confirmed = get_option(self::LOCK_OPTION, []);
        if (!is_array($confirmed) || $confirmed !== $current) {
            return '';
        }
        delete_option(self::LOCK_OPTION);
        return add_option(self::LOCK_OPTION, $payload, '', false) ? $token : '';
    }

    private static function owns_lock(string $token): bool
    {
        $lock = get_option(self::LOCK_OPTION, []);
        return is_array($lock)
            && isset($lock['token'])
            && hash_equals((string) $lock['token'], $token);
    }

    private static function release_lock(string $token): void
    {
        if (self::owns_lock($token)) {
            delete_option(self::LOCK_OPTION);
        }
    }

    private static function complete(string $token): void
    {
        if (!self::owns_lock($token)) {
            return;
        }
        $existing = get_option(self::MARKER_OPTION, null);
        if ($existing === null) {
            add_option(self::MARKER_OPTION, self::TARGET_VERSION, '', false);
        } else {
            update_option(self::MARKER_OPTION, self::TARGET_VERSION, false);
        }
        if (self::is_complete()) {
            delete_option(self::STATE_OPTION);
            if (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
        }
    }

    private static function block(array $state, string $error_code, string $token): void
    {
        $state['status'] = 'blocked';
        $state['error_code'] = $error_code;
        self::store_state($state, $token);
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
        self::log_blocked($error_code);
    }

    private static function log_blocked(string $error_code): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log('ERROR', 'order_meta_migration_blocked', [
                'error_code' => $error_code,
            ]);
        }
    }
}
