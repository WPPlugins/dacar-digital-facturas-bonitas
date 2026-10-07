<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Selecciona una familia para documentos nuevos desde la decisión de Policy.
 */
final class FB_Document_Family_Resolver
{
    public static function resolve(array $decision, bool $transient_preview = false): array
    {
        if (($decision['decision_status'] ?? '') === 'blocked') {
            return self::failure('document_policy_blocked');
        }

        $document_type = self::document_type($decision);
        if ($document_type === '') {
            return self::failure('invalid_document_type');
        }
        $country = self::country((string) ($decision['store_country'] ?? ''));
        if (!$transient_preview && $country !== 'ES' && $document_type !== 'courtesy_document') {
            return self::failure($country === 'US'
                ? 'us_fiscal_document_forbidden'
                : 'non_es_fiscal_document_forbidden');
        }

        $target_family = $country === 'US'
            ? FB_Document_Family_Registry::FAMILY_SALES_TAX
            : FB_Document_Family_Registry::FAMILY_VAT_GST;
        $target = FB_Document_Family_Registry::get($target_family);
        if (empty($target['ok'])) {
            return self::failure((string) ($target['error_code'] ?? 'document_family_unavailable'));
        }

        $selected_family = $target_family;
        $reason = $country === 'US' ? 'store_country_us' : ($country === '' ? 'safe_unknown_country' : 'store_country_default');
        if (empty($target['descriptor']['selectable'])) {
            $selected_family = FB_Document_Family_Registry::FAMILY_VAT_GST;
            $reason = 'target_family_inactive';
        }

        $selected = FB_Document_Family_Registry::get($selected_family);
        if (empty($selected['ok']) || empty($selected['descriptor']['selectable'])) {
            return self::failure('selectable_document_family_unavailable');
        }
        $descriptor = $selected['descriptor'];
        if (!in_array($document_type, $descriptor['allowed_document_types'], true)) {
            return self::failure('document_type_not_allowed_for_family');
        }

        return [
            'ok' => true,
            'error_code' => '',
            'status' => 'resolved',
            'selection_reason' => $reason,
            'target_family_id' => $target_family,
            'store_country' => $country,
            'document_type' => $document_type,
            'document_scope' => self::document_scope($decision, $document_type),
            'numbering_line' => self::numbering_line($decision, $document_type),
            'descriptor' => $descriptor,
        ];
    }

    private static function document_type(array $decision): string
    {
        $type = self::token((string) ($decision['document_type'] ?? ''));
        if (in_array($type, ['simplified_invoice', 'courtesy_document'], true)) {
            return $type;
        }
        $line = self::token((string) ($decision['numbering_line'] ?? ''));
        if (in_array($line, ['free_cortesia', 'documento_cortesia', 'courtesy'], true)) {
            return 'courtesy_document';
        }
        if (in_array($line, ['free_simplificada', 'simplificada'], true)) {
            return 'simplified_invoice';
        }
        return '';
    }

    private static function document_scope(array $decision, string $document_type): string
    {
        $scope = self::token((string) ($decision['document_scope'] ?? ''));
        if ($scope !== '') {
            return $scope;
        }
        return $document_type === 'courtesy_document' ? 'non_fiscal' : 'fiscal_candidate';
    }

    private static function numbering_line(array $decision, string $document_type): string
    {
        $line = self::token((string) ($decision['numbering_line'] ?? ''));
        if ($document_type === 'courtesy_document') {
            return 'free_cortesia';
        }
        return in_array($line, ['free_simplificada', 'simplificada'], true)
            ? 'free_simplificada'
            : '';
    }

    private static function country(string $country): string
    {
        $country = strtoupper(trim($country));
        return preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : '';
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
            'status' => 'failed',
            'error_code' => $error_code,
            'descriptor' => [],
        ];
    }
}

