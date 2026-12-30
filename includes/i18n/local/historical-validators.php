<?php
namespace DacarDigital\FacturasBonitas\LocalHistory;
if (!defined('ABSPATH')) { exit; }
// Read-only extracts; provenance/method selection recorded in 3.30-04. No writers or current-resource lookup.
final class FB_Document_I18n_Snapshot
{
    public const META_NAMESPACE = '_dacar_fb_document_i18n_snapshot_v1';
    public const SCHEMA_VERSION = 1;
    private const LOCK_TIMEOUT_SECONDS = 10;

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

    private static function normalize_identity(string $identity): string
    {
        $identity = trim(str_replace("\0", '', $identity));

        return $identity !== '' && strlen($identity) <= 191 ? $identity : '';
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

    public static function validate_snapshot(array $entry): array { $identity = self::normalize_identity((string) ($entry['document_identity'] ?? '')); if ($identity === '') { return self::failure('invalid_document_identity'); } return self::validate_stored_entry($entry, $identity); }
}

final class FB_Document_I18n_Snapshot_V2
{
    public const META_NAMESPACE = '_dacar_fb_document_i18n_snapshot_v2';
    public const SCHEMA_VERSION = 2;
    private const LOCK_TIMEOUT_SECONDS = 10;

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
                ? ['type' => 'simplified_invoice', 'scope' => 'fiscal_candidate']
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

    private static function normalize_identity(string $identity): string
    {
        $identity = trim(str_replace("\0", '', $identity));
        return $identity !== '' && strlen($identity) <= 191 ? $identity : '';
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

    private static function is_sha256($value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', strtolower($value)) === 1;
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

final class FB_Document_Message_Contract
{
    public const SCHEMA_VERSION = 2;
    public const V1_SHA256 = 'd048921c19ac22dc5e0c5bea57aaa373ca086729caf920390e6c9697fcc6c7b2';
    public const V2_SHA256 = '41afad59a99742c9c91f25d621143cc0e42f5c72b835c54c30716e4842aaf43e';

    private const V1_KEYS = [
        'document.title.generic_invoice',
        'document.title.simplified_invoice',
        'document.title.courtesy',
        'document.reference.number',
        'document.reference.reference',
        'document.date',
        'party.issuer',
        'party.customer',
        'party.tax_id.seller',
        'party.tax_id.customer',
        'party.address',
        'party.location',
        'party.email',
        'item.description',
        'item.quantity',
        'item.unit_price',
        'item.fallback_description',
        'tax.rate',
        'tax.taxable_base',
        'tax.amount',
        'tax.generic',
        'common.total',
        'document.grand_total.invoice',
        'document.grand_total.courtesy',
        'footer.invoice',
        'footer.courtesy',
        'footer.non_fiscal_notice',
    ];

    private const V2_KEYS = [
        'document.title.generic_invoice',
        'document.title.simplified_invoice',
        'document.title.courtesy',
        'document.reference.number',
        'document.reference.reference',
        'document.date',
        'party.issuer',
        'party.customer',
        'party.tax_id.seller',
        'party.tax_id.customer',
        'party.address',
        'party.location',
        'party.email',
        'item.description',
        'item.quantity',
        'item.unit_price',
        'item.fallback_description',
        'tax.rate',
        'tax.taxable_base',
        'tax.amount',
        'tax.generic',
        'common.total',
        'document.grand_total.invoice',
        'document.grand_total.courtesy',
        'footer.invoice',
        'footer.courtesy',
        'footer.non_fiscal_notice',
        'common.subtotal',
        'common.discount',
        'common.shipping',
        'tax.sales_tax.rate',
        'tax.sales_tax.taxable_subtotal',
        'tax.sales_tax.amount',
    ];

    public static function schema_for_hash(string $contract_hash): int
    {
        $contract_hash = strtolower(trim($contract_hash));
        foreach (self::definitions() as $definition) {
            if (hash_equals($definition['hash'], $contract_hash)) {
                return (int) $definition['schema_version'];
            }
        }
        return 0;
    }

    public static function keys_for_hash(string $contract_hash): array
    {
        $contract_hash = strtolower(trim($contract_hash));

        foreach (self::definitions() as $definition) {
            if (hash_equals($definition['hash'], $contract_hash)) {
                return $definition['keys'];
            }
        }

        return [];
    }

    public static function validate_historical_messages(string $contract_hash, array $resolved_messages): array
    {
        $required_keys = self::keys_for_hash($contract_hash);
        if (empty($required_keys)) {
            return self::failure('unknown_message_contract', strtolower(trim($contract_hash)));
        }

        $message_keys = array_keys($resolved_messages);
        $missing_keys = array_values(array_diff($required_keys, $message_keys));
        $extra_keys = array_values(array_diff($message_keys, $required_keys));
        $invalid_keys = [];

        foreach ($required_keys as $key) {
            if (!array_key_exists($key, $resolved_messages)) {
                continue;
            }
            if (!is_string($resolved_messages[$key]) || trim($resolved_messages[$key]) === '') {
                $invalid_keys[] = $key;
            }
        }

        return [
            'ok' => empty($missing_keys) && empty($extra_keys) && empty($invalid_keys),
            'error_code' => empty($missing_keys) && empty($extra_keys) && empty($invalid_keys)
                ? ''
                : 'invalid_historical_message_map',
            'contract_hash' => strtolower(trim($contract_hash)),
            'missing_keys' => $missing_keys,
            'extra_keys' => $extra_keys,
            'invalid_message_keys' => $invalid_keys,
        ];
    }

    private static function hash_definition(int $schema_version, array $keys): string
    {
        $encoded = json_encode([
            'schema_version' => $schema_version,
            'keys' => array_values($keys),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    private static function definitions(): array
    {
        return [
            [
                'schema_version' => 1,
                'hash' => self::hash_definition(1, self::V1_KEYS),
                'keys' => self::V1_KEYS,
            ],
            [
                'schema_version' => 2,
                'hash' => self::hash_definition(2, self::V2_KEYS),
                'keys' => self::V2_KEYS,
            ],
        ];
    }

    private static function failure(string $error_code, string $contract_hash): array
    {
        return [
            'ok' => false,
            'status' => 'incomplete',
            'error_code' => $error_code,
            'contract_hash' => $contract_hash,
            'required_count' => 0,
            'missing_keys' => [],
            'extra_keys' => [],
            'invalid_message_keys' => [],
            'uncovered_keys' => [],
            'messages' => [],
        ];
    }

}

final class FB_Document_Locale_Context
{
    public const SOURCE_LOCALE = 'en_US';
    public const LEGACY_LOCALE = 'es_ES';

    public static function normalize_locale(string $locale): string
    {
        $locale = trim(str_replace('-', '_', $locale));
        if ($locale === '' || !preg_match('/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,16}){0,2}$/', $locale)) {
            return '';
        }

        $parts = explode('_', $locale);
        $parts[0] = strtolower($parts[0]);
        if (isset($parts[1]) && strlen($parts[1]) === 2) {
            $parts[1] = strtoupper($parts[1]);
        }

        return implode('_', $parts);
    }

}

final class FB_Document_Family_Registry
{
    public const FAMILY_VAT_GST = 'vat_gst';
    public const FAMILY_SALES_TAX = 'sales_tax';
    public const LEGACY_FAMILY_VAT_GST = 'minimal_free_v3_european_tax';
    public const MESSAGE_CONTRACT_V1 = 'd048921c19ac22dc5e0c5bea57aaa373ca086729caf920390e6c9697fcc6c7b2';
    public const MESSAGE_CONTRACT_V2 = '41afad59a99742c9c91f25d621143cc0e42f5c72b835c54c30716e4842aaf43e';
    public const TEMPLATE_VAT_GST_SHA256 = '0fd8aadddea2f97cc152d998803bdc32f0856f9deed6bae86f6fb28eeacfe574';
    private const PREVIOUS_TEMPLATE_VAT_GST_SHA256 = 'e320a526f8088f9725073fa34f434dbf6178403e3565716b41f2d203545638d7';
    public const TEMPLATE_SALES_TAX_SHA256 = '1f3181d6ff0368ec4b78d7abb99ae8d01b46eb3d8fd71fcde6b5e77a768cc5ed';
    private const PREVIOUS_TEMPLATE_SALES_TAX_SHA256 = 'f9f24c06c5bd934529a498806017607d4df0711764eac59f784ae42c31cfd75e';

    public static function all(): array
    {
        return [
            self::FAMILY_VAT_GST => [
                'family_id' => self::FAMILY_VAT_GST,
                'family_version' => 1,
                'template_slug' => 'minimal-free-v3',
                'template_version' => 3,
                'template_sha256' => self::TEMPLATE_VAT_GST_SHA256,
                'fiscal_vocabulary_profile' => 'vat',
                'message_contract_schema' => 2,
                'message_contract_sha256' => self::MESSAGE_CONTRACT_V2,
                'allowed_document_types' => ['simplified_invoice', 'courtesy_document'],
                'selectable' => true,
                'legacy_aliases' => [self::LEGACY_FAMILY_VAT_GST],
            ],
            self::FAMILY_SALES_TAX => [
                'family_id' => self::FAMILY_SALES_TAX,
                'family_version' => 1,
                'template_slug' => 'minimal-free-sales-tax-v1',
                'template_version' => 1,
                'template_sha256' => self::TEMPLATE_SALES_TAX_SHA256,
                'fiscal_vocabulary_profile' => 'sales_tax',
                'message_contract_schema' => 2,
                'message_contract_sha256' => self::MESSAGE_CONTRACT_V2,
                'allowed_document_types' => ['courtesy_document'],
                'selectable' => true,
                'legacy_aliases' => [],
            ],
        ];
    }

    public static function get(string $family_id): array
    {
        $family_id = self::token($family_id);
        $families = self::all();
        if ($family_id === '' || !isset($families[$family_id])) {
            return self::failure('unknown_document_family');
        }

        $validated = self::validate_descriptor($families[$family_id]);
        if (empty($validated['ok'])) {
            return $validated;
        }

        return [
            'ok' => true,
            'error_code' => '',
            'descriptor' => $families[$family_id],
        ];
    }

    public static function validate_identity(array $identity, bool $require_selectable = false): array
    {
        $family_id = self::token((string) ($identity['effective_family_id'] ?? ($identity['family_id'] ?? '')));
        $registered = self::get($family_id);
        if (empty($registered['ok'])) {
            return $registered;
        }
        $descriptor = $registered['descriptor'];
        if ($require_selectable && empty($descriptor['selectable'])) {
            return self::failure('document_family_not_selectable');
        }

        $document_type = self::token((string) ($identity['document_type'] ?? ''));
        $expected = [
            'family_version' => (int) $descriptor['family_version'],
            'template_slug' => (string) $descriptor['template_slug'],
            'template_version' => (int) $descriptor['template_version'],
            'template_sha256' => (string) $descriptor['template_sha256'],
            'fiscal_vocabulary_profile' => (string) $descriptor['fiscal_vocabulary_profile'],
            'message_contract_schema' => (int) $descriptor['message_contract_schema'],
            'message_contract_sha256' => (string) $descriptor['message_contract_sha256'],
        ];
        $actual = [
            'family_version' => (int) ($identity['family_version'] ?? 0),
            'template_slug' => self::token((string) ($identity['template_slug'] ?? '')),
            'template_version' => (int) ($identity['template_version'] ?? 0),
            'template_sha256' => strtolower(trim((string) ($identity['template_sha256'] ?? ''))),
            'fiscal_vocabulary_profile' => self::token((string) ($identity['fiscal_vocabulary_profile'] ?? '')),
            'message_contract_schema' => (int) ($identity['message_contract_schema'] ?? 0),
            'message_contract_sha256' => strtolower(trim((string) ($identity['message_contract_sha256'] ?? ''))),
        ];

        if ($actual !== $expected) {
            // Only the previous complete tuple of this family is valid for historical reads.
            $historical = $expected;
            $historical['template_sha256'] = $family_id === self::FAMILY_SALES_TAX
                ? self::PREVIOUS_TEMPLATE_SALES_TAX_SHA256
                : self::PREVIOUS_TEMPLATE_VAT_GST_SHA256;
            if ($require_selectable || $actual !== $historical) {
                return self::failure('incompatible_document_visual_identity');
            }
        }
        if (!in_array($document_type, $descriptor['allowed_document_types'], true)) {
            return self::failure('document_type_not_allowed_for_family');
        }

        return [
            'ok' => true,
            'error_code' => '',
            'descriptor' => $descriptor,
            'identity' => array_merge($actual, [
                'raw_family_id' => self::token((string) ($identity['raw_family_id'] ?? $family_id)),
                'effective_family_id' => $family_id,
                'document_type' => $document_type,
                'legacy_assumed_template_hash' => false,
            ]),
        ];
    }

    private static function validate_descriptor(array $descriptor): array
    {
        $required_tokens = ['family_id', 'template_slug', 'fiscal_vocabulary_profile'];
        foreach ($required_tokens as $key) {
            if (self::token((string) ($descriptor[$key] ?? '')) === '') {
                return self::failure('invalid_document_family_descriptor');
            }
        }
        if (
            (int) ($descriptor['family_version'] ?? 0) <= 0
            || (int) ($descriptor['template_version'] ?? 0) <= 0
            || (int) ($descriptor['message_contract_schema'] ?? 0) <= 0
            || !self::is_sha256($descriptor['message_contract_sha256'] ?? null)
            || !isset($descriptor['allowed_document_types'])
            || !is_array($descriptor['allowed_document_types'])
            || empty($descriptor['allowed_document_types'])
        ) {
            return self::failure('invalid_document_family_descriptor');
        }
        if (!empty($descriptor['selectable']) && !self::is_sha256($descriptor['template_sha256'] ?? null)) {
            return self::failure('selectable_family_template_hash_missing');
        }
        if ((string) ($descriptor['template_sha256'] ?? '') !== '' && !self::is_sha256($descriptor['template_sha256'])) {
            return self::failure('invalid_family_template_hash');
        }

        return ['ok' => true, 'error_code' => ''];
    }

    private static function is_sha256($value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', strtolower($value)) === 1;
    }

    private static function token(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_.-]+/', '_', $value);
        return trim((string) $value, '_');
    }

    private static function failure(string $error_code): array
    {
        return [
            'ok' => false,
            'error_code' => $error_code,
            'descriptor' => [],
            'identity' => [],
        ];
    }

}

