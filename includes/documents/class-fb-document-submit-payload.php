<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Document_Submit_Payload
{
    /** Explicit facts contract. Does not mutate or emit an invoice. */
    public static function from_fiscal_facts(int $order_id, array $instruction, array $reference, string $installation): array
    {
        return FB_VF_Facts::capture($order_id, $instruction, $reference, $installation);
    }

    /** Explicit coherent documentary/fiscal observation; no issuance or UI activation. */
    public static function from_fiscal_document(int $order_id, array $instruction, array $reference, string $installation): array
    {
        return FB_VF_Facts::capture_document($order_id, $instruction, $reference, $installation);
    }

    private const SOURCE_TYPE = 'woo_order';
    private const ALLOWED_INTENTS = ['normal', 'simplified', 'courtesy'];
    private const MAX_IDENTITY_LENGTH = 160;

    /**
     * @return array{ok:bool,payload?:array<string,mixed>,request_id?:string,error_code?:string}
     */
    public static function from_woo_order(
        $order_id,
        string $document_intent,
        ?string $installation_id = null,
        ?string $license_id = null,
        ?string $site_id = null,
        ?string $document_birth_at = null,
        ?array $document_i18n = null,
        bool $legacy_tax_breakdown = false,
        ?array $document_pricing = null
    ): array
    {
        // Fix the site's locale before WooCommerce hooks can switch a temporary context.
        $site_locale = $document_i18n === null
            ? (function_exists('get_locale') ? (string) get_locale() : 'en_US') : null;
        $order_id = function_exists('absint') ? absint($order_id) : abs((int) $order_id);
        if ($order_id <= 0) {
            return self::failure('fb_document_order_invalid');
        }

        $document_intent = self::key($document_intent);
        if ($document_intent === 'rectified') {
            return self::failure('fb_document_rectified_not_ready');
        }
        if (!in_array($document_intent, self::ALLOWED_INTENTS, true)) {
            return self::failure('fb_document_intent_invalid');
        }

        if ($installation_id === null && class_exists(FB_Connection_Credentials_Store::class)) {
            $installation_id = FB_Connection_Credentials_Store::installation_id();
        }
        $installation_id = trim((string) $installation_id);
        if ($installation_id === '') {
            return self::failure('fb_document_credentials_missing');
        }

        if ($license_id === null && class_exists(FB_Connection_Credentials_Store::class)) {
            $license_id = FB_Connection_Credentials_Store::license_id();
        }
        $license_id = trim((string) $license_id);
        if ($license_id === '') {
            return self::failure('fb_document_license_id_missing');
        }

        if ($site_id === null && class_exists(FB_Connection_Credentials_Store::class)) {
            $site_id = FB_Connection_Credentials_Store::site_id();
        }
        $site_id = trim((string) $site_id);
        if ($site_id === '') {
            return self::failure('fb_document_site_id_missing');
        }

        $identity = [
            'installation_id' => $installation_id,
            'license_id' => $license_id,
            'site_id' => $site_id,
        ];
        if (!self::valid_identity($identity)) {
            return self::failure('fb_document_identity_invalid');
        }

        if (!class_exists(__NAMESPACE__ . '\\FB_Payload_WC')) {
            return self::failure('fb_document_payload_invalid');
        }
        $new_pricing_observation = $document_pricing === null;
        try {
            if ($document_pricing === null) { $document_pricing = self::capture_pricing(); }
            if ($document_pricing !== [] && !self::valid_pricing($document_pricing)) {
                return self::failure('fb_document_pricing_invalid');
            }
        } catch (\Throwable $error) { return self::failure('fb_document_pricing_invalid'); }
        $observed = FB_Payload_WC::build_observed($order_id, $legacy_tax_breakdown, $document_pricing !== [], $document_pricing);
        if ($observed === []) {
            return self::failure('fb_document_order_invalid');
        }

        if ($document_birth_at !== null) {
            $document_birth_at = self::rfc3339_utc($document_birth_at);
            if ($document_birth_at === '') {
                return self::failure('fb_document_birth_at_invalid');
            }
            $observed['completed_at'] = $document_birth_at;
        }

        if ($new_pricing_observation) {
            try {
                $document_pricing = FB_Payload_WC::capture_document_pricing($order_id, $document_pricing);
                if (!self::valid_pricing($document_pricing)) { throw new \RuntimeException('fb_document_pricing_invalid'); }
            } catch (\Throwable $error) { return self::failure('fb_document_pricing_invalid'); }
        }
        $order = self::map_order($observed);
        if ($document_pricing !== []) {
            $order['document_pricing'] = $document_pricing;
            foreach (['subtotal_tax', 'shipping_tax', 'discount_tax'] as $key) {
                if (!isset($observed['totals'][$key]) || !is_numeric($observed['totals'][$key])) {
                    return self::failure('fb_document_pricing_totals_invalid');
                }
                $order['totals'][$key] = $observed['totals'][$key];
            }
        }
        // [] is the explicit legacy retry path; never enrich an accepted old hash.
        try {
            if ($document_i18n === null) {
                $document_i18n = FB_Premium_Document_I18n::capture((string) $order['currency'], $site_locale);
            }
            if ($document_i18n !== []) {
                FB_Premium_Document_I18n::validate($document_i18n);
                $order['document_i18n'] = $document_i18n;
            }
        } catch (\Throwable $error) {
            return self::failure('fb_document_i18n_invalid');
        }
        $validation_error = self::validate_order($order);
        if ($validation_error !== '') {
            return self::failure($validation_error);
        }

        $document_identity_material = implode('|', [
            $installation_id,
            self::SOURCE_TYPE,
            (string) $order_id,
            $document_intent,
        ]);
        $hash_material = [
            'document_id' => 'fbdoc_' . substr(hash('sha256', 'document|' . $document_identity_material), 0, 32),
            'identity' => $identity,
            'source_type' => self::SOURCE_TYPE,
            'source_id' => (string) $order_id,
            'document_intent' => $document_intent,
            'order' => $order,
        ];
        $payload = [
            'document_id' => $hash_material['document_id'],
            'identity' => $hash_material['identity'],
            'source_type' => $hash_material['source_type'],
            'source_id' => $hash_material['source_id'],
            'payload_hash' => self::hash_payload($hash_material),
            'document_intent' => $hash_material['document_intent'],
            'order' => $hash_material['order'],
        ];

        return [
            'ok' => true,
            'payload' => $payload,
            'request_id' => 'req_fbdoc_' . substr(hash('sha256', 'request|' . $document_identity_material), 0, 32),
        ];
    }

    public static function capture_pricing(): array
    {
        $context = ['schema' => 'fb_document_pricing_v1', 'schema_version' => 1,
            'display_mode' => get_option('woocommerce_tax_display_cart', 'excl'),
            'source' => 'woocommerce_tax_display_cart'];
        if (!self::valid_pricing($context)) { throw new \RuntimeException('fb_document_pricing_invalid'); }
        return $context;
    }

    public static function valid_pricing(array $context): bool
    {
        $keys = array_keys($context); sort($keys);
        $legacy = ['display_mode', 'schema', 'schema_version', 'source'];
        $native = ['decimals', 'display_mode', 'fees_net', 'round_at_subtotal', 'schema', 'schema_version', 'source', 'tax_bases'];
        $v1 = $keys === $legacy && $context['schema'] === 'fb_document_pricing_v1' && $context['schema_version'] === 1;
        $v2 = $keys === $native && $context['schema'] === 'fb_document_pricing_v2' && $context['schema_version'] === 2;
        if ((!$v1 && !$v2) || !in_array($context['display_mode'], ['incl', 'excl'], true)
            || $context['source'] !== 'woocommerce_tax_display_cart') { return false; }
        if ($v1) { return true; }
        if (!is_bool($context['round_at_subtotal']) || !is_int($context['decimals'])
            || $context['decimals'] < 0 || $context['decimals'] > 8
            || !is_array($context['tax_bases']) || array_values($context['tax_bases']) !== $context['tax_bases']
            || count($context['tax_bases']) > 1000) { return false; }
        foreach (array_merge($context['tax_bases'], [$context['fees_net']]) as $value) {
            if (!is_string($value) || preg_match('/^[+-]?[0-9]{1,18}(?:\.[0-9]{1,8})?$/D', $value) !== 1) { return false; }
        }
        return true;
    }

    private static function valid_identity(array $identity): bool
    {
        if (array_keys($identity) !== ['installation_id', 'license_id', 'site_id']) {
            return false;
        }
        foreach ($identity as $value) {
            if (!is_string($value)
                || $value === ''
                || strlen($value) > self::MAX_IDENTITY_LENGTH
                || preg_match('/^[A-Za-z0-9._:-]+$/', $value) !== 1) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,mixed> */
    private static function map_order(array $observed): array
    {
        $buyer = isset($observed['buyer']) && is_array($observed['buyer']) ? $observed['buyer'] : [];
        $seller = isset($observed['seller']) && is_array($observed['seller']) ? $observed['seller'] : [];
        $items = isset($observed['items']) && is_array($observed['items']) ? $observed['items'] : [];
        $taxes = isset($observed['tax_breakdown']) && is_array($observed['tax_breakdown'])
            ? $observed['tax_breakdown']
            : [];

        return [
            'order_number' => self::text($observed['number'] ?? ''),
            'completed_at' => self::rfc3339_utc($observed['completed_at'] ?? ''),
            'currency' => strtoupper(self::text($observed['currency'] ?? '')),
            'country' => strtoupper(self::text($buyer['country'] ?? '')),
            'buyer' => self::pick($buyer, [
                'name', 'address', 'city', 'postcode', 'country', 'email', 'phone', 'tax_id', 'vat',
            ]),
            'seller_observed' => self::pick($seller, [
                'name', 'address', 'city', 'postcode', 'country', 'email', 'vat', 'tax_id',
            ]),
            'items' => self::pick_rows($items, [
                'name', 'description', 'qty', 'unit_price', 'total', 'subtotal', 'discount',
                'tax', 'tax_rate', 'tax_class', 'pricing_basis',
            ]),
            'totals' => self::pick(
                isset($observed['totals']) && is_array($observed['totals']) ? $observed['totals'] : [],
                ['subtotal', 'discount', 'shipping', 'tax', 'total']
            ),
            'tax_breakdown' => self::pick_rows($taxes, [
                'label', 'tax_code', 'regime', 'operation_qualification', 'base', 'rate', 'amount',
                'tax_amount_text', 'source', 'rate_id',
            ]),
            'notes' => self::text($observed['notes'] ?? ''),
        ];
    }

    private static function validate_order(array $order): string
    {
        if ($order['currency'] === '') {
            return 'fb_document_currency_missing';
        }
        if ($order['country'] === '') {
            return 'fb_document_country_missing';
        }
        if ($order['items'] === []) {
            return 'fb_document_items_missing';
        }
        $total = $order['totals']['total'] ?? null;
        if (!is_numeric($total) || (float) $total <= 0.0) {
            return 'fb_document_total_invalid';
        }
        if ($order['order_number'] === '' || $order['completed_at'] === '') {
            return 'fb_document_payload_invalid';
        }

        return '';
    }

    private static function hash_payload(array $payload): string
    {
        unset($payload['payload_hash']);
        $json = json_encode(
            self::canonicalize($payload),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );
        if (!is_string($json)) {
            return '';
        }

        return 'sha256:' . hash('sha256', $json);
    }

    private static function canonicalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        if (self::is_list($value)) {
            return array_map([self::class, 'canonicalize'], $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $child) {
            $value[$key] = self::canonicalize($child);
        }
        return $value;
    }

    private static function is_list(array $value): bool
    {
        $index = 0;
        foreach ($value as $key => $_) {
            if ($key !== $index++) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,mixed> */
    private static function pick(array $source, array $allowed): array
    {
        $result = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $source)) {
                $result[$key] = $source[$key];
            }
        }
        return $result;
    }

    /** @return array<int,array<string,mixed>> */
    private static function pick_rows(array $rows, array $allowed): array
    {
        $result = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $result[] = self::pick($row, $allowed);
            }
        }
        return $result;
    }

    private static function rfc3339_utc($value): string
    {
        $value = self::text($value);
        if ($value === '') {
            return '';
        }
        try {
            $timezone = function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC');
            $date = new \DateTimeImmutable($value, $timezone);
            return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\\TH:i:s\\Z');
        } catch (\Throwable $e) {
            return '';
        }
    }

    private static function text($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function key(string $value): string
    {
        return function_exists('sanitize_key')
            ? sanitize_key($value)
            : strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', $value));
    }

    /** @return array{ok:false,error_code:string} */
    private static function failure(string $code): array
    {
        return ['ok' => false, 'error_code' => $code];
    }
}
