<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Catálogo documental certificado por contrato y locale.
 *
 * authority_map() es la única unión entre claves semánticas y msgid. V1 y V2
 * seleccionan subconjuntos exactos de ese mapa y nunca mezclan contratos.
 */
final class FB_Document_Catalog
{
    private const DOMAIN = 'dacar-digital-facturas-bonitas';
    /** Native, private translations; never loaded into the public UI domain. */
    private static $isolated_catalog = null;
    private const MANIFESTS = [
        1 => 'languages/document-i18n-manifest-v1.json',
        2 => 'languages/document-i18n-manifest-v2.json',
    ];

    public static function coverage_hint(string $locale, string $contract_hash = ''): array
    {
        $locale = FB_Document_Locale_Context::normalize_locale($locale);
        $contract_hash = self::contract_hash($contract_hash);
        if ($locale === '') {
            return self::failure('invalid_locale', '', 'incomplete');
        }
        if ($contract_hash === '') {
            return self::failure('unknown_message_contract', $locale, 'incomplete');
        }

        $record = self::manifest_record($locale, $contract_hash);
        if (empty($record['ok'])) {
            return self::failure(
                (string) ($record['error_code'] ?? 'unsupported_locale'),
                $locale,
                ($record['error_code'] ?? '') === 'unsupported_locale' ? 'unsupported' : 'incomplete'
            );
        }

        $entry = $record['entry'];
        $covered_keys = isset($entry['covered_keys']) && is_array($entry['covered_keys'])
            ? array_values($entry['covered_keys'])
            : [];
        $expected_keys = FB_Document_Message_Contract::keys_for_hash($contract_hash);
        $keys_match = $covered_keys === $expected_keys;
        $contract_matches = isset($entry['message_contract_sha256'])
            && is_string($entry['message_contract_sha256'])
            && hash_equals($contract_hash, strtolower($entry['message_contract_sha256']));
        $catalog_hash_valid = self::is_sha256($entry['catalog_sha256'] ?? null);
        $catalog_revision_valid = isset($entry['catalog_revision'])
            && is_string($entry['catalog_revision'])
            && trim($entry['catalog_revision']) !== '';
        $mo_valid = self::validate_mo_identity($locale, $entry);
        $profile = class_exists(__NAMESPACE__ . '\\FB_Document_Format_Profile')
            ? FB_Document_Format_Profile::validate_manifest_entry($locale, $entry)
            : ['ok' => false, 'error_code' => 'format_profile_unavailable'];

        if (!$keys_match || !$contract_matches || !$catalog_hash_valid || !$catalog_revision_valid || !$mo_valid || empty($profile['ok'])) {
            return [
                'ok' => false,
                'status' => 'incomplete',
                'error_code' => 'incomplete_document_catalog',
                'locale' => $locale,
                'profile_complete' => false,
                'contract_hash' => $contract_hash,
                'keys_match' => $keys_match,
                'mo_valid' => $mo_valid,
                'profile_error_code' => (string) ($profile['error_code'] ?? ''),
            ];
        }

        return [
            'ok' => true,
            'status' => 'complete',
            'error_code' => '',
            'locale' => $locale,
            'profile_complete' => true,
            'contract_hash' => $contract_hash,
            'contract_schema' => (int) $record['contract_schema'],
            'catalog_revision' => (string) $entry['catalog_revision'],
            'catalog_sha256' => strtolower((string) $entry['catalog_sha256']),
            'manifest_entry' => $entry,
        ];
    }

    /**
     * Debe ejecutarse dentro del locale efectivo decidido por el coordinador.
     */
    public static function resolve_certified(string $locale, string $contract_hash = ''): array
    {
        $contract_hash = self::contract_hash($contract_hash);
        $hint = self::coverage_hint($locale, $contract_hash);
        if (empty($hint['ok'])) {
            return $hint;
        }

        $locale = (string) $hint['locale'];
        if (!self::load_certified_domain($locale, $hint['manifest_entry'])) {
            return self::failure('document_catalog_load_failed', $locale, 'incomplete');
        }

        $messages = self::source_messages_for_contract($contract_hash);
        if (empty($messages)) {
            return self::failure('unknown_message_contract', $locale, 'incomplete');
        }
        $catalog_hash = self::canonical_hash($messages);
        if (!hash_equals((string) $hint['catalog_sha256'], $catalog_hash)) {
            return self::failure('document_catalog_hash_mismatch', $locale, 'incomplete');
        }

        $evidence = [];
        foreach (array_keys($messages) as $key) {
            $evidence[$key] = [
                'covered' => true,
                'provenance' => 'certified-manifest-v' . (int) $hint['contract_schema'] . ':' . $locale,
            ];
        }
        $contract = FB_Document_Message_Contract::evaluate($messages, $evidence, $contract_hash);
        if (empty($contract['ok'])) {
            return $contract + ['locale' => $locale, 'profile_complete' => false];
        }

        return [
            'ok' => true,
            'status' => 'complete',
            'error_code' => '',
            'locale' => $locale,
            'profile_complete' => true,
            'contract_hash' => (string) $contract['contract_hash'],
            'contract_schema' => (int) $hint['contract_schema'],
            'catalog_revision' => (string) $hint['catalog_revision'],
            'catalog_sha256' => $catalog_hash,
            'messages' => $contract['messages'],
            'manifest_entry' => $hint['manifest_entry'],
        ];
    }

    public static function source_messages_for_contract(string $contract_hash): array
    {
        $contract_hash = self::contract_hash($contract_hash);
        $keys = FB_Document_Message_Contract::keys_for_hash($contract_hash);
        if (empty($keys)) {
            return [];
        }
        $authority = self::authority_map();
        $messages = [];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $authority)) {
                return [];
            }
            $messages[$key] = $authority[$key];
        }
        return $messages;
    }

    public static function canonical_hash(array $value): string
    {
        $normalized = self::canonicalize($value);
        $encoded = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    public static function manifest_record(string $locale, string $contract_hash = ''): array
    {
        $locale = FB_Document_Locale_Context::normalize_locale($locale);
        $contract_hash = self::contract_hash($contract_hash);
        $schema = FB_Document_Message_Contract::schema_for_hash($contract_hash);
        $manifest = self::MANIFESTS[$schema] ?? '';
        $path = $manifest !== '' ? self::plugin_path($manifest) : '';
        if ($locale === '' || $path === '' || !is_readable($path)) {
            return self::failure('document_manifest_unavailable', $locale, 'incomplete');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (
            !is_array($decoded)
            || (int) ($decoded['schema_version'] ?? 0) !== $schema
            || !isset($decoded['locales'])
            || !is_array($decoded['locales'])
        ) {
            return self::failure('invalid_document_manifest', $locale, 'incomplete');
        }
        if (!isset($decoded['locales'][$locale]) || !is_array($decoded['locales'][$locale])) {
            return self::failure('unsupported_locale', $locale, 'unsupported');
        }

        $entry = $decoded['locales'][$locale];
        if ((int) ($entry['schema_version'] ?? 0) !== $schema || ($entry['locale'] ?? '') !== $locale) {
            return self::failure('invalid_document_manifest_entry', $locale, 'incomplete');
        }

        return [
            'ok' => true,
            'error_code' => '',
            'locale' => $locale,
            'contract_schema' => $schema,
            'entry' => $entry,
        ];
    }

    /**
     * Autoridad única KEY_TO_ENGLISH_MSGID_CONTRACT.
     */
    private static function authority_map(): array
    {
        return [
            'document.title.generic_invoice' => self::translate_message('Invoice', 'Document message key: document.title.generic_invoice'),
            'document.title.simplified_invoice' => self::translate_message('Simplified invoice', 'Document message key: document.title.simplified_invoice'),
            'document.title.courtesy' => self::translate_message('Courtesy receipt', 'Document message key: document.title.courtesy'),
            'document.reference.number' => self::translate_message('Number', 'Document message key: document.reference.number'),
            'document.reference.reference' => self::translate_message('Reference', 'Document message key: document.reference.reference'),
            'document.date' => self::translate_message('Date', 'Document message key: document.date'),
            'party.issuer' => self::translate_message('Issuer', 'Document message key: party.issuer'),
            'party.customer' => self::translate_message('Customer', 'Document message key: party.customer'),
            'party.tax_id.seller' => self::translate_message('Tax ID', 'Document message key: party.tax_id.seller'),
            'party.tax_id.customer' => self::translate_message('Tax ID', 'Document message key: party.tax_id.customer'),
            'party.address' => self::translate_message('Address', 'Document message key: party.address'),
            'party.location' => self::translate_message('Location', 'Document message key: party.location'),
            'party.email' => self::translate_message('Email', 'Document message key: party.email'),
            'item.description' => self::translate_message('Description', 'Document message key: item.description'),
            'item.quantity' => self::translate_message('Qty.', 'Document message key: item.quantity'),
            'item.unit_price' => self::translate_message('Price', 'Document message key: item.unit_price'),
            'item.fallback_description' => self::translate_message('Product', 'Document message key: item.fallback_description'),
            'tax.rate' => self::translate_message('VAT', 'Document message key: tax.rate'),
            'tax.taxable_base' => self::translate_message('Taxable base', 'Document message key: tax.taxable_base'),
            'tax.amount' => self::translate_message('VAT amount', 'Document message key: tax.amount'),
            'tax.generic' => self::translate_message('Taxes', 'Document message key: tax.generic'),
            'common.total' => self::translate_message('Total', 'Document message key: common.total'),
            'document.grand_total.invoice' => self::translate_message('Invoice total', 'Document message key: document.grand_total.invoice'),
            'document.grand_total.courtesy' => self::translate_message('Order total', 'Document message key: document.grand_total.courtesy'),
            'footer.invoice' => self::translate_message('Invoice created with Facturas Bonitas by Dacar Digital', 'Document message key: footer.invoice'),
            'footer.courtesy' => self::translate_message('Courtesy receipt created with Facturas Bonitas by Dacar Digital', 'Document message key: footer.courtesy'),
            'footer.non_fiscal_notice' => self::translate_message('Document has no fiscal validity — this is not an invoice', 'Document message key: footer.non_fiscal_notice'),
            'common.subtotal' => self::translate_message('Subtotal', 'Document message key: common.subtotal'),
            'common.discount' => self::translate_message('Discount', 'Document message key: common.discount'),
            'common.shipping' => self::translate_message('Shipping', 'Document message key: common.shipping'),
            'tax.sales_tax.rate' => self::translate_message('Sales tax', 'Document message key: tax.sales_tax.rate'),
            'tax.sales_tax.taxable_subtotal' => self::translate_message('Taxable subtotal', 'Document message key: tax.sales_tax.taxable_subtotal'),
            'tax.sales_tax.amount' => self::translate_message('Sales tax amount', 'Document message key: tax.sales_tax.amount'),
        ];
    }

    private static function contract_hash(string $contract_hash): string
    {
        $contract_hash = strtolower(trim($contract_hash));
        return $contract_hash !== '' ? $contract_hash : FB_Document_Message_Contract::current_hash();
    }

    private static function load_certified_domain(string $locale, array $entry): bool
    {
        self::$isolated_catalog = null;
        if (!class_exists('MO', false)) {
            $pomo_path = ABSPATH . WPINC . '/pomo/mo.php';
            if (!is_readable($pomo_path)) {
                return false;
            }
            require_once $pomo_path;
        }
        if ($locale === FB_Document_Locale_Context::SOURCE_LOCALE) {
            self::$isolated_catalog = new \NOOP_Translations();
            return true;
        }
        $path = self::mo_path($locale);
        $expected = $entry['mo_file_sha256'] ?? null;
        if ($path === '' || !is_readable($path) || !self::is_sha256($expected)) {
            return false;
        }
        $bytes = file_get_contents($path);
        if (!is_string($bytes) || !hash_equals(strtolower($expected), hash('sha256', $bytes))) {
            return false;
        }

        // The certified MO files omit the hash table. POMO expects its empty
        // offset at the end of the descriptor tables; change only a memory copy.
        if (strlen($bytes) < 28) {
            return false;
        }
        $header = unpack('Vmagic/Vrevision/Vtotal/Voriginals/Vtranslations/Vhash_length/Vhash_addr', substr($bytes, 0, 28));
        if ($header['hash_length'] === 0 && $header['hash_addr'] === 0) {
            if (
                $header['magic'] !== 0x950412de
                || $header['revision'] !== 0
                || $header['total'] !== 34
                || $header['originals'] !== 28
                || $header['translations'] !== 300
                || strlen($bytes) < 572
            ) {
                return false;
            }
            $bytes = substr_replace($bytes, pack('V', 572), 24, 4);
        }
        $catalog = new \MO();
        $reader = new \POMO_StringReader($bytes);
        $loaded = $catalog->import_from_reader($reader);
        $reader->close();
        if (!$loaded) {
            return false;
        }
        self::$isolated_catalog = $catalog;
        return true;
    }

    private static function translate_message(string $msgid, string $context): string
    {
        return self::$isolated_catalog !== null
            ? self::$isolated_catalog->translate($msgid, $context)
            : $msgid;
    }

    private static function validate_mo_identity(string $locale, array $entry): bool
    {
        if ($locale === FB_Document_Locale_Context::SOURCE_LOCALE) {
            return array_key_exists('mo_file_sha256', $entry) && $entry['mo_file_sha256'] === null;
        }
        $expected = $entry['mo_file_sha256'] ?? null;
        $path = self::mo_path($locale);
        return self::is_sha256($expected)
            && $path !== ''
            && is_readable($path)
            && hash_equals(strtolower((string) $expected), hash_file('sha256', $path));
    }

    private static function mo_path(string $locale): string
    {
        return self::plugin_path('languages/' . self::DOMAIN . '-' . $locale . '.mo');
    }

    private static function plugin_path(string $relative): string
    {
        return defined('DACAR_FACTURAS_BONITAS_PATH')
            ? rtrim((string) DACAR_FACTURAS_BONITAS_PATH, '/\\') . '/' . ltrim($relative, '/\\')
            : '';
    }

    private static function canonicalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        $is_list = $value === [] || array_keys($value) === range(0, count($value) - 1);
        if (!$is_list) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }
        return $value;
    }

    private static function is_sha256($value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', strtolower($value)) === 1;
    }

    private static function failure(string $error_code, string $locale, string $status): array
    {
        return [
            'ok' => false,
            'status' => $status,
            'error_code' => $error_code,
            'locale' => $locale,
            'profile_complete' => false,
            'messages' => [],
        ];
    }
}
