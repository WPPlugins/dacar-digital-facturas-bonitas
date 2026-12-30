<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Independent local documentary identity. Writers serialize through a DB advisory lock. */
final class FB_Local_I18n_Store
{
    public const META = '_dacar_fb_premium_local_i18n_v1';

    private static function locked(int $id, string $meta, callable $callback)
    {
        global $wpdb;
        if ($id <= 0 || !isset($wpdb)) { throw new \RuntimeException('local_i18n_lock_unavailable'); }
        $scope = DB_NAME . '|' . $wpdb->prefix . '|' . $id . '|' . $meta;
        $name = 'dacar_fb_i18n_' . substr(hash('sha256', $scope), 0, 40);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 10)) !== '1') {
            throw new \RuntimeException('local_i18n_lock_timeout');
        }
        try { return $callback(); }
        finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); }
    }

    private static function order(int $id): \WC_Order
    {
        // read_meta_data(true) bypasses both HPOS and CPT metadata caches.
        $order = FB_Order_Meta::get_order($id);
        if (!$order) { throw new \RuntimeException('local_i18n_order_unavailable'); }
        $order->read_meta_data(true);
        return $order;
    }

    private static function container(\WC_Order $order): array
    {
        $raw = $order->get_meta(self::META, true);
        if ($raw === '' || $raw === null || $raw === []) { return ['schema_version' => 1, 'entries' => []]; }
        $keys = is_array($raw) ? array_keys($raw) : []; sort($keys);
        if ($keys !== ['entries', 'schema_version'] || $raw['schema_version'] !== 1 || !is_array($raw['entries'])) {
            throw new \RuntimeException('local_i18n_container_invalid');
        }
        foreach ($raw['entries'] as $key => $entry) {
            if (!is_array($entry)) { throw new \RuntimeException('local_i18n_entry_invalid'); }
            FB_Local_Document_I18n::validate($entry);
            if ($key !== hash('sha256', $entry['document_identity'])) { throw new \RuntimeException('local_i18n_storage_key_invalid'); }
        }
        return $raw;
    }

    public static function read(int $id, string $identity): ?array
    {
        return self::locked($id, self::META, static function () use ($id, $identity) {
            $data = self::container(self::order($id));
            return $data['entries'][hash('sha256', $identity)] ?? null;
        });
    }

    public static function persist(int $id, string $identity, array $entry): array
    {
        FB_Local_Document_I18n::validate($entry);
        if ($entry['document_identity'] !== $identity) { throw new \RuntimeException('local_i18n_identity_mismatch'); }
        return self::locked($id, self::META, static function () use ($id, $identity, $entry) {
            $order = self::order($id); $data = self::container($order); $key = hash('sha256', $identity);
            if (isset($data['entries'][$key])) {
                if (!hash_equals($data['entries'][$key]['record_hash'], $entry['record_hash'])) {
                    throw new \RuntimeException('local_i18n_conflict');
                }
                return $data['entries'][$key];
            }
            $data['entries'][$key] = $entry;
            if (!FB_Order_Meta::set($order, self::META, $data)) { throw new \RuntimeException('local_i18n_persistence_failed'); }
            $verified = self::container(self::order($id));
            if (!isset($verified['entries'][$key]) || !hash_equals($entry['record_hash'], $verified['entries'][$key]['record_hash'])) {
                throw new \RuntimeException('local_i18n_verification_failed');
            }
            return $verified['entries'][$key];
        });
    }

    /** Never writes or reinterprets Free's 27/33-key history as a Premium 40-key snapshot. */
    public static function historical(int $id, string $identity): ?array
    {
        foreach ([2, 1] as $version) {
            $meta = '_dacar_fb_document_i18n_snapshot_v' . $version;
            $found = self::locked($id, $meta, static function () use ($id, $identity, $version, $meta) {
                $data = self::order($id)->get_meta($meta, true);
                if ($data === '' || $data === null || $data === []) { return null; }
                if (!is_array($data) || ($data['schema_version'] ?? null) !== $version || !isset($data['entries']) || !is_array($data['entries'])) {
                    throw new \RuntimeException('local_i18n_history_container_invalid');
                }
                foreach ($data['entries'] as $key => $entry) {
                    if (!is_array($entry) || !in_array($entry['document_identity'] ?? '', ['free_simplificada', 'free_cortesia'], true) || $key !== hash('sha256', (string) ($entry['document_identity'] ?? ''))) {
                        throw new \RuntimeException('local_i18n_history_key_invalid');
                    }
                    $class = $version === 2 ? LocalHistory\FB_Document_I18n_Snapshot_V2::class : LocalHistory\FB_Document_I18n_Snapshot::class;
                    $valid = $class::validate_snapshot($entry);
                    if (empty($valid['ok'])) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The historical snapshot validator returns an internal validation code.
                        throw new \RuntimeException('local_i18n_history_invalid_' . ($valid['error_code'] ?? 'entry'));
                    }
                }
                return $data['entries'][hash('sha256', $identity)] ?? null;
            });
            if ($found !== null) { return $found; }
        }
        return null;
    }

    public static function has_legacy_evidence(int $id, string $identity): bool
    {
        $order = self::order($id);
        $keys = $identity === 'free_cortesia'
            ? ['_dacar_fb_courtesy_document_number', '_dacar_fb_courtesy_document_path', '_dacar_fb_courtesy_document_output_reference_v1']
            : ['_dacar_fb_invoice_number', '_dacar_fb_invoice_path', '_dacar_fb_document_output_reference_v1'];
        foreach ($keys as $key) { if ($order->get_meta($key, true) !== '') { return true; } }
        $assignment = $identity === 'free_cortesia'
            ? FB_Free_Numbering_Simplificada::get_courtesy_assignment($id)
            : FB_Free_Numbering_Simplificada::get_assignment($id);
        return $assignment !== null;
    }
}
