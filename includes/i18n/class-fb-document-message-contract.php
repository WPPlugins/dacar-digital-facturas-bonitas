<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Contrato semántico de mensajes documentales.
 *
 * No contiene traducciones. La cobertura se acredita mediante evidencia
 * externa y nunca comparando el texto resuelto con el texto fuente.
 */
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

    public static function current_hash(): string
    {
        return self::hash_definition(self::SCHEMA_VERSION, self::V2_KEYS);
    }

    public static function current_keys(): array
    {
        return self::V2_KEYS;
    }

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

    public static function evaluate(
        array $resolved_messages,
        array $coverage_evidence,
        string $contract_hash = ''
    ): array {
        $contract_hash = $contract_hash !== ''
            ? strtolower(trim($contract_hash))
            : self::current_hash();
        $required_keys = self::keys_for_hash($contract_hash);

        if (empty($required_keys)) {
            return self::failure('unknown_message_contract', $contract_hash);
        }

        $message_keys = array_keys($resolved_messages);
        $extra_keys = array_values(array_diff($message_keys, $required_keys));
        $missing_keys = array_values(array_diff($required_keys, $message_keys));
        $invalid_message_keys = [];
        $uncovered_keys = [];
        $messages = [];

        foreach ($required_keys as $key) {
            if (!array_key_exists($key, $resolved_messages)) {
                continue;
            }

            $value = $resolved_messages[$key];
            if (!is_string($value) || trim($value) === '') {
                $invalid_message_keys[] = $key;
                continue;
            }

            $messages[$key] = $value;
            if (!self::has_coverage_evidence($coverage_evidence[$key] ?? null)) {
                $uncovered_keys[] = $key;
            }
        }

        if (!empty($missing_keys) || !empty($extra_keys) || !empty($invalid_message_keys) || !empty($uncovered_keys)) {
            return [
                'ok' => false,
                'status' => 'incomplete',
                'error_code' => 'incomplete_document_contract',
                'contract_hash' => $contract_hash,
                'required_count' => count($required_keys),
                'missing_keys' => $missing_keys,
                'extra_keys' => $extra_keys,
                'invalid_message_keys' => $invalid_message_keys,
                'uncovered_keys' => $uncovered_keys,
                'messages' => [],
            ];
        }

        return [
            'ok' => true,
            'status' => 'complete',
            'error_code' => '',
            'contract_hash' => $contract_hash,
            'required_count' => count($required_keys),
            'missing_keys' => [],
            'extra_keys' => [],
            'invalid_message_keys' => [],
            'uncovered_keys' => [],
            'messages' => $messages,
        ];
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

    private static function has_coverage_evidence($evidence): bool
    {
        if ($evidence === true) {
            return true;
        }

        if (is_string($evidence)) {
            return trim($evidence) !== '';
        }

        return is_array($evidence)
            && !empty($evidence['covered'])
            && isset($evidence['provenance'])
            && is_string($evidence['provenance'])
            && trim($evidence['provenance']) !== '';
    }

    private static function hash_definition(int $schema_version, array $keys): string
    {
        $encoded = json_encode([
            'schema_version' => $schema_version,
            'keys' => array_values($keys),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', is_string($encoded) ? $encoded : '');
    }

    /**
     * Registro acumulativo: las versiones futuras deben añadir una entrada y
     * conservar las anteriores para validar snapshots históricos.
     */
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
