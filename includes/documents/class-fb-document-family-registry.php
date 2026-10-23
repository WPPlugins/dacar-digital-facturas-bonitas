<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registro cerrado de familias documentales Free.
 *
 * Familia, plantilla, vocabulario y estado fiscal son ejes distintos. Este
 * registro valida combinaciones; no decide territorio, locale ni numeración.
 */
final class FB_Document_Family_Registry
{
    public const FAMILY_VAT_GST = 'vat_gst';
    public const FAMILY_SALES_TAX = 'sales_tax';
    public const LEGACY_FAMILY_VAT_GST = 'minimal_free_v3_european_tax';
    public const MESSAGE_CONTRACT_V1 = 'd048921c19ac22dc5e0c5bea57aaa373ca086729caf920390e6c9697fcc6c7b2';
    public const MESSAGE_CONTRACT_V2 = '41afad59a99742c9c91f25d621143cc0e42f5c72b835c54c30716e4842aaf43e';
    public const TEMPLATE_VAT_GST_SHA256 = 'ee0b9c27dd5bfe9886f15e3921033d6c0d4f648bc5d4384da5ce0e5476a64cd4';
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
                'allowed_document_types' => ['generic_invoice', 'simplified_invoice', 'courtesy_document'],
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
            // General invoices did not exist in historical physical template tuples.
            if ($document_type === 'generic_invoice') {
                return self::failure('incompatible_document_visual_identity');
            }
            // Only the previous complete tuple of this family is valid for historical reads.
            $historical = $expected;
            $historical['template_sha256'] = $family_id === self::FAMILY_SALES_TAX
                ? self::PREVIOUS_TEMPLATE_SALES_TAX_SHA256
                : self::PREVIOUS_TEMPLATE_VAT_GST_SHA256;
            $source02 = $expected;
            $source02['template_sha256'] = $family_id === self::FAMILY_SALES_TAX ? self::TEMPLATE_SALES_TAX_SHA256 : '0fd8aadddea2f97cc152d998803bdc32f0856f9deed6bae86f6fb28eeacfe574';
            if ($require_selectable || ($actual !== $historical && $actual !== $source02)) {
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

    /**
     * Proyecta una identidad física verificable sin modificar el snapshot.
     */
    public static function identity_from_snapshot(array $snapshot, string $document_type = ''): array
    {
        $schema = (int) ($snapshot['schema_version'] ?? 0);
        $document_type = self::token($document_type !== ''
            ? $document_type
            : (string) ($snapshot['document_type'] ?? ''));

        if ($schema === 2) {
            if (!class_exists(__NAMESPACE__ . '\\FB_Document_I18n_Snapshot_V2')) {
                return self::failure('document_snapshot_v2_unavailable');
            }
            $validated_snapshot = FB_Document_I18n_Snapshot_V2::validate_snapshot($snapshot);
            if (empty($validated_snapshot['ok']) || empty($validated_snapshot['snapshot'])) {
                return self::failure((string) ($validated_snapshot['error_code'] ?? 'invalid_document_snapshot_v2'));
            }
            $identity = $validated_snapshot['snapshot'];
            $identity['document_type'] = $document_type;
            return self::validate_identity($identity, false);
        }

        if ($schema !== 1) {
            return self::failure('unsupported_document_snapshot_schema');
        }

        $raw_family = self::token((string) ($snapshot['family_id'] ?? ''));
        $vocabulary = self::token((string) ($snapshot['fiscal_vocabulary_profile'] ?? ''));
        $contract_hash = strtolower(trim((string) ($snapshot['message_contract_sha256'] ?? '')));
        if (
            $raw_family !== self::LEGACY_FAMILY_VAT_GST
            || $vocabulary !== 'vat'
            || !hash_equals(self::MESSAGE_CONTRACT_V1, $contract_hash)
        ) {
            return self::failure('unknown_legacy_visual_identity');
        }
        if (!in_array($document_type, ['simplified_invoice', 'courtesy_document'], true)) {
            return self::failure('document_type_not_allowed_for_family');
        }
        if (!class_exists(__NAMESPACE__ . '\\FB_Document_Message_Contract')) {
            return self::failure('document_message_contract_unavailable');
        }
        $messages = isset($snapshot['resolved_messages']) && is_array($snapshot['resolved_messages'])
            ? $snapshot['resolved_messages']
            : [];
        $messages_validation = FB_Document_Message_Contract::validate_historical_messages($contract_hash, $messages);
        if (empty($messages_validation['ok'])) {
            return self::failure('invalid_legacy_message_contract');
        }

        $descriptor = self::all()[self::FAMILY_VAT_GST];
        return [
            'ok' => true,
            'error_code' => '',
            'descriptor' => $descriptor,
            'identity' => [
                'raw_family_id' => $raw_family,
                'effective_family_id' => self::FAMILY_VAT_GST,
                'family_version' => (int) $descriptor['family_version'],
                'template_slug' => (string) $descriptor['template_slug'],
                'template_version' => (int) $descriptor['template_version'],
                'template_sha256' => (string) $descriptor['template_sha256'],
                'fiscal_vocabulary_profile' => 'vat',
                'message_contract_schema' => 1,
                'message_contract_sha256' => self::MESSAGE_CONTRACT_V1,
                'document_type' => $document_type,
                'legacy_assumed_template_hash' => true,
            ],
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
