<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** HPOS-safe immutable provider binding for the one document operation of an order. */
final class FB_Document_Operation_Binding
{
    public const API_VERSION = '1.0.0';
    public const META_KEY = '_dacar_fb_document_provider_binding_v1';
    private const SCHEMA = 'fb_document_provider_binding_v1';

    /** Exact evidence already emitted by the Free 0.3.8 pipeline. */
    private const FREE_EVIDENCE = [
        '_dacar_fb_invoice_path' => 'path',
        '_dacar_fb_courtesy_document_path' => 'path',
        '_dacar_fb_document_snapshot_v1' => 'array',
        '_dacar_fb_courtesy_document_snapshot_v1' => 'array',
        '_dacar_fb_document_output_reference_v1' => 'array',
        '_dacar_fb_courtesy_document_output_reference_v1' => 'array',
    ];

    public static function read($order_id)
    {
        $order_id = self::order_id($order_id);
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return ['status' => 'invalid', 'binding' => []];
        }

        $raw = FB_Order_Meta::get($order_id, self::META_KEY, true, null);
        if (null === $raw || '' === $raw || [] === $raw) {
            return ['status' => 'absent', 'binding' => []];
        }

        return self::is_valid($raw, $order_id)
            ? ['status' => 'valid', 'binding' => $raw]
            : ['status' => 'invalid', 'binding' => []];
    }

    public static function bind($order_id, $provider_id, $document_intent = '')
    {
        $order_id = self::order_id($order_id);
        $provider_id = is_string($provider_id) ? trim($provider_id) : '';
        $document_intent = self::key($document_intent);
        if ($order_id <= 0 || !FB_Provider_Contract::is_valid_provider_id($provider_id)) {
            return false;
        }

        $current = self::read($order_id);
        if ('valid' === $current['status']) {
            return hash_equals((string) $current['binding']['provider_id'], $provider_id)
                ? $current['binding']
                : false;
        }
        if ('absent' !== $current['status']) {
            return false;
        }

        $binding = [
            'schema' => self::SCHEMA,
            'provider_id' => $provider_id,
            'contract_version' => FB_Provider_Contract::VERSION,
            'logical_identity' => 'woocommerce_order:' . $order_id . ':document',
            'document_intent' => $document_intent,
            'created_at' => gmdate('c'),
        ];

        if (!FB_Order_Meta::set($order_id, self::META_KEY, $binding)) {
            return false;
        }
        $confirmed = self::read($order_id);

        return 'valid' === $confirmed['status']
            && $confirmed['binding'] === $binding
            ? $binding
            : false;
    }

    public static function has_free_evidence($order_id)
    {
        $order_id = self::order_id($order_id);
        if ($order_id <= 0 || !class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return false;
        }

        foreach (self::FREE_EVIDENCE as $meta_key => $kind) {
            $value = FB_Order_Meta::get($order_id, $meta_key, true, null);
            if ('array' === $kind && is_array($value) && [] !== $value) {
                return true;
            }
            if ('path' === $kind && is_string($value) && '' !== trim($value)) {
                $valid = class_exists(__NAMESPACE__ . '\\FB_Storage')
                    ? FB_Storage::is_safe_path($value)
                    : false;
                if ($valid) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function evidence_allowlist()
    {
        return self::FREE_EVIDENCE;
    }

    private static function is_valid($value, $order_id)
    {
        if (!is_array($value)) {
            return false;
        }
        $required = ['schema', 'provider_id', 'contract_version', 'logical_identity', 'document_intent', 'created_at'];
        if (array_keys($value) !== $required) {
            return false;
        }
        if (
            self::SCHEMA !== $value['schema']
            || !FB_Provider_Contract::is_valid_provider_id($value['provider_id'])
            || !FB_Provider_Contract::is_compatible_version($value['contract_version'])
            || 'woocommerce_order:' . $order_id . ':document' !== $value['logical_identity']
            || !is_string($value['document_intent'])
            || !is_string($value['created_at'])
        ) {
            return false;
        }

        return false !== strtotime($value['created_at']);
    }

    private static function order_id($value)
    {
        return function_exists('absint') ? absint($value) : abs((int) $value);
    }

    private static function key($value)
    {
        return function_exists('sanitize_key')
            ? sanitize_key((string) $value)
            : strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) $value));
    }
}
