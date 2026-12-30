<?php
declare(strict_types=1);

/** Pure documentary context, shared with the WordPress producer. No ambient locale. */
final class FBTE_DocumentI18n
{
    public const SCHEMA = 'fb_document_i18n_v1';
    public const KEYS = [
        'document.title.generic_invoice', 'document.title.simplified_invoice', 'document.title.courtesy',
        'document.reference.number', 'document.reference.reference', 'document.date',
        'party.issuer', 'party.customer', 'party.tax_id.seller', 'party.tax_id.customer',
        'party.address', 'party.location', 'party.email', 'item.description', 'item.quantity',
        'item.unit_price', 'item.fallback_description', 'tax.rate', 'tax.taxable_base', 'tax.amount',
        'tax.generic', 'common.total', 'document.grand_total.invoice', 'document.grand_total.courtesy',
        'footer.invoice', 'footer.courtesy', 'footer.non_fiscal_notice',
        'common.subtotal', 'common.discount', 'common.shipping', 'tax.sales_tax.rate',
        'tax.sales_tax.taxable_subtotal', 'tax.sales_tax.amount', 'party.city', 'document.detail',
        'page.carried', 'page.number', 'common.subtotal.net', 'common.discount.net', 'common.shipping.net',
    ];

    public static function resolve(string $requested, string $root, int $decimals, string $timezone, string $symbol): array
    {
        $requested = trim(str_replace('-', '_', $requested));
        $reason = 'none';
        $resource = self::resource($root, $requested);
        if ($resource === null) {
            $reason = preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $requested) !== 1
                ? 'invalid_locale' : (is_file($root . '/' . $requested . '.json') ? 'incomplete_document_catalog' : 'unsupported_locale');
            $resource = self::resource($root, 'en_US');
        }
        if ($resource === null) {
            throw new RuntimeException('document_i18n_source_unavailable');
        }
        $context = [
            'schema' => self::SCHEMA, 'requested_locale' => $requested,
            'effective_locale' => $resource['locale'], 'fallback_reason' => $reason,
            'resource_hash' => $resource['_hash'], 'messages' => $resource['messages'],
            'format' => $resource['format'], 'timezone' => $timezone, 'currency_symbol' => $symbol,
        ];
        $context['format']['decimals'] = $decimals;
        $context['snapshot_hash'] = self::hash($context);
        self::validate($context);
        return $context;
    }

    /** Historical validation uses frozen messages and format, never today's resource. */
    public static function validate(array $context): void
    {
        $keys = array_keys($context);
        sort($keys);
        $expected = ['schema', 'requested_locale', 'effective_locale', 'fallback_reason', 'resource_hash',
            'messages', 'format', 'timezone', 'currency_symbol', 'snapshot_hash'];
        sort($expected);
        if ($keys !== $expected || ($context['schema'] ?? '') !== self::SCHEMA
            || !is_string($context['requested_locale']) || strlen($context['requested_locale']) > 64
            || !is_string($context['fallback_reason'])
            || !in_array($context['fallback_reason'], ['none', 'invalid_locale', 'unsupported_locale', 'incomplete_document_catalog'], true)
            || !is_string($context['effective_locale']) || preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $context['effective_locale']) !== 1
            || ($context['fallback_reason'] === 'none' && $context['requested_locale'] !== $context['effective_locale'])
            || ($context['fallback_reason'] !== 'none' && $context['effective_locale'] !== 'en_US')
            || !self::validMessages($context['messages']) || !self::validFormat($context['format'])
            || $context['format']['html_lang'] !== str_replace('_', '-', $context['effective_locale'])
            || !is_string($context['currency_symbol']) || trim($context['currency_symbol']) === '' || strlen($context['currency_symbol']) > 32
            || !is_string($context['timezone']) || strlen($context['timezone']) > 80
            || !is_string($context['snapshot_hash']) || !is_string($context['resource_hash'])
            || preg_match('/^sha256:[a-f0-9]{64}$/D', $context['resource_hash']) !== 1) {
            throw new RuntimeException('document_i18n_invalid');
        }
        try { new DateTimeZone($context['timezone']); } catch (Throwable $error) {
            throw new RuntimeException('document_i18n_timezone_invalid');
        }
        $material = $context;
        unset($material['snapshot_hash']);
        if (!hash_equals(self::hash($material), $context['snapshot_hash'])) {
            throw new RuntimeException('document_i18n_snapshot_mismatch');
        }
    }

    public static function hash(array $value): string
    {
        $sort = static function ($item) use (&$sort) {
            if (!is_array($item)) { return $item; }
            if (array_keys($item) !== array_keys(array_values($item))) { ksort($item, SORT_STRING); }
            foreach ($item as $key => $child) { $item[$key] = $sort($child); }
            return $item;
        };
        return 'sha256:' . hash('sha256', json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function resource(string $root, string $locale): ?array
    {
        if (preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $locale) !== 1) { return null; }
        $path = $root . '/' . $locale . '.json';
        if (!is_file($path) || is_link($path) || !is_readable($path)) { return null; }
        $raw = file_get_contents($path);
        $resource = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($resource) || ($resource['schema'] ?? '') !== self::SCHEMA
            || ($resource['locale'] ?? '') !== $locale
            || ($resource['format']['html_lang'] ?? '') !== str_replace('_', '-', $locale)
            || !self::validMessages($resource['messages'] ?? null) || !self::validFormat($resource['format'] ?? null)) { return null; }
        $resource['_hash'] = 'sha256:' . hash('sha256', $raw);
        return $resource;
    }

    private static function validMessages($messages): bool
    {
        if (!is_array($messages) || count($messages) !== count(self::KEYS)) { return false; }
        foreach (self::KEYS as $key) {
            if (!isset($messages[$key]) || !is_string($messages[$key]) || trim($messages[$key]) === '' || strlen($messages[$key]) > 1024) { return false; }
        }
        return true;
    }

    private static function validFormat($format): bool
    {
        if (!is_array($format) || count($format) !== 9) { return false; }
        foreach (['date_pattern', 'decimal_separator', 'thousands_separator', 'currency_pattern', 'currency_spacing', 'percent_pattern', 'html_lang', 'text_direction'] as $key) {
            if (!isset($format[$key]) || !is_string($format[$key]) || strlen($format[$key]) > 40) { return false; }
        }
        return isset($format['decimals']) && is_int($format['decimals']) && $format['decimals'] >= 0 && $format['decimals'] <= 8
            && in_array($format['date_pattern'], ['d/m/Y H:i', 'm/d/Y H:i', 'd.m.Y H:i', 'd-m-Y H:i'], true)
            && in_array($format['decimal_separator'], ['.', ','], true)
            && in_array($format['thousands_separator'], ['.', ',', ' ', "\u{00A0}", "\u{202F}"], true)
            && $format['decimal_separator'] !== $format['thousands_separator']
            && in_array($format['currency_pattern'], ['{amount}{space}{symbol}', '{symbol}{space}{amount}'], true)
            && in_array($format['currency_spacing'], ['', ' ', "\u{00A0}"], true)
            && in_array($format['percent_pattern'], ['{value}%', "{value}\u{00A0}%"], true)
            && $format['text_direction'] === 'ltr';
    }
}
