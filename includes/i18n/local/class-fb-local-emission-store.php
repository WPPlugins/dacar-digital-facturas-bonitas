<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Durable local input and recoverable output journal; never a numbering authority. */
final class FB_Local_Emission_Store
{
    public const META = '_dacar_fb_local_emission_v1';

    public static function order(int $id)
    {
        $order = FB_Order_Meta::get_order($id);
        if (!$order) { throw new \RuntimeException('local_emission_order_missing'); }
        $order->read_meta_data(true);
        return $order;
    }

    public static function has(int $id): bool
    {
        return self::order($id)->get_meta(self::META, true) !== '';
    }

    public static function assert_local(int $id): void
    {
        $order = self::order($id);
        foreach (['_dacar_fb_document_remote_obligation_v1', '_dacar_fb_previous_remote_output_v1', '_dacar_fb_vf_facts_reserved_v1'] as $key) {
            if ($order->get_meta($key, true) !== '') { throw new \RuntimeException('local_contract_remote_obligation'); }
        }
    }

    public static function locked(int $id, callable $operation)
    {
        global $wpdb;
        $key = self::lock_name($id);
        if (!$wpdb || (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, 10)) !== '1') {
            throw new \RuntimeException('local_emission_lock_unavailable');
        }
        try { self::assert_local($id); return $operation(); }
        finally {
            if (self::owns_lock($id)) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
        }
    }

    private static function lock_name(int $id): string
    {
        global $wpdb;
        return 'dacar_fb_local_emission_' . md5($wpdb->prefix . '|' . $id);
    }

    private static function owns_lock(int $id): bool
    {
        global $wpdb;
        return $wpdb && (string) $wpdb->get_var($wpdb->prepare(
            'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', self::lock_name($id)
        )) === '1';
    }

    public static function read(int $id): ?array
    {
        $entry = self::order($id)->get_meta(self::META, true);
        if ($entry === '') { return null; }
        if (!is_array($entry)) { throw new \RuntimeException('local_emission_invalid'); }
        self::validate($id, $entry);
        return $entry;
    }

    private static function digest(array $data): string
    {
        return \FBTE_DocumentI18n::hash($data);
    }

    public static function validate(int $id, array $entry): void
    {
        $keys = array_keys($entry); sort($keys);
        if ($keys !== ['assignment', 'current', 'hash', 'order_id', 'pending', 'schema', 'source', 'source_hash', 'state']
            || $entry['schema'] !== 'fb_local_emission_v1' || $entry['order_id'] !== $id
            || !is_array($entry['source']) || !is_string($entry['source_hash']) || !is_string($entry['hash'])
            || !in_array($entry['state'], ['captured', 'numbered', 'publishing', 'committed'], true)) {
            throw new \RuntimeException('local_emission_invalid');
        }
        $hash = $entry['hash']; unset($entry['hash']);
        if (!hash_equals(self::digest($entry), $hash)
            || !hash_equals(self::digest($entry['source']), $entry['source_hash'])) {
            throw new \RuntimeException('local_emission_hash_invalid');
        }
        $source = $entry['source']; $keys = array_keys($source); sort($keys);
        $remote = $source['remote'] ?? null;
        $expected_keys = ['calculation', 'contract', 'payload'];
        if ($remote !== null) {
            $expected_keys[] = 'remote';
            if (!is_array($remote) || empty($remote['request_id']) || empty($remote['series']) || !is_array($remote['payload'] ?? null)
                || ($remote['payload']['source_id'] ?? null) != $id || empty($remote['payload']['document_id'])
                || empty($remote['payload']['payload_hash']) || !in_array($remote['payload']['document_intent'] ?? '', ['simplified', 'courtesy'], true)) {
                throw new \RuntimeException('local_emission_remote_intent_invalid');
            }
        }
        if ($keys !== $expected_keys || !is_array($source['payload'])
            || !is_array($source['contract']) || !is_array($source['calculation'])) {
            throw new \RuntimeException('local_emission_invalid');
        }
        FB_Local_Document_Contract::validate($source['contract']);
        FB_Local_Document_Contract::validate_payload($source['payload'], $source['contract']);
        if (($source['payload']['id'] ?? null) !== $id || ($source['payload']['order_id'] ?? $id) != $id) {
            throw new \RuntimeException('local_emission_identity_conflict');
        }
        if (self::assignment($id, !self::courtesy($entry))) { throw new \RuntimeException('local_emission_identity_conflict'); }
        if ($entry['assignment'] !== null) {
            if (!is_array($entry['assignment']) || empty($entry['assignment']['formatted_number'])
                || empty($entry['assignment']['logical_key']) || empty($entry['assignment']['sequence_value'])) {
                throw new \RuntimeException('local_emission_assignment_invalid');
            }
            $actual = self::assignment($id, self::courtesy($entry));
            if ($remote !== null) {
                if ($actual || ($entry['assignment']['remote_document_id'] ?? '') !== $remote['payload']['document_id']
                    || ($entry['assignment']['remote_payload_hash'] ?? '') !== $remote['payload']['payload_hash']
                    || empty($entry['assignment']['remote_assignment_id'])) {
                    throw new \RuntimeException('local_emission_assignment_conflict');
                }
            } else {
                foreach (['formatted_number', 'logical_key', 'sequence_value'] as $key) {
                    if (($actual[$key] ?? null) !== $entry['assignment'][$key]) { throw new \RuntimeException('local_emission_assignment_conflict'); }
                }
            }
        } elseif ($entry['state'] !== 'captured') { throw new \RuntimeException('local_emission_assignment_invalid'); }
        foreach (['pending', 'current'] as $key) {
            if ($entry[$key] !== null) { FB_Local_Output_Commit::validate_descriptor($entry[$key]); }
        }
        if (($entry['state'] === 'captured' || $entry['state'] === 'numbered') && ($entry['pending'] !== null || $entry['current'] !== null)
            || $entry['state'] === 'publishing' && $entry['pending'] === null
            || $entry['state'] === 'committed' && ($entry['current'] === null || $entry['pending'] !== null)) {
            throw new \RuntimeException('local_emission_state_invalid');
        }
    }

    public static function capture(int $id, array $payload, array $contract, ?array $remote = null): array
    {
        if (self::read($id) !== null) { throw new \RuntimeException('local_emission_already_exists'); }
        $source = ['payload' => $payload, 'contract' => $contract, 'calculation' => [
            'round_at_subtotal' => get_option('woocommerce_tax_round_at_subtotal', 'no'),
            'prices_include_tax' => (bool) self::order($id)->get_prices_include_tax(),
            'decimals' => wc_get_price_decimals(),
        ]];
        if ($remote !== null) {
            $source['remote'] = $remote;
        }
        return self::save($id, ['schema' => 'fb_local_emission_v1', 'order_id' => $id,
            'source' => $source, 'source_hash' => self::digest($source), 'assignment' => null,
            'state' => 'captured', 'pending' => null, 'current' => null]);
    }

    public static function save(int $id, array $entry): array
    {
        if (!self::owns_lock($id)) { throw new \RuntimeException('local_emission_lock_lost'); }
        self::assert_local($id);
        $old = self::read($id);
        if ($old !== null && (!hash_equals($old['source_hash'], $entry['source_hash'])
            || ($old['assignment'] !== null && $old['assignment'] !== $entry['assignment']))) {
            throw new \RuntimeException('local_emission_identity_conflict');
        }
        unset($entry['hash']); $entry['hash'] = self::digest($entry);
        self::validate($id, $entry);
        $order = self::order($id);
        $order->update_meta_data(self::META, $entry);
        $order->save();
        $verified = self::read($id);
        if ($verified === null || !hash_equals($entry['hash'], $verified['hash'])) {
            throw new \RuntimeException('local_emission_persistence_failed');
        }
        return $verified;
    }

    public static function assignment(int $id, bool $courtesy): array
    {
        $a = $courtesy ? FB_Free_Numbering_Simplificada::get_courtesy_assignment($id)
            : FB_Free_Numbering_Simplificada::get_assignment($id);
        return is_array($a) ? $a : [];
    }

    public static function courtesy(array $entry): bool
    {
        return $entry['source']['contract']['document_identity'] === 'free_cortesia';
    }
}

