<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Decides the document type before numbering.
 *
 * It does not read fiscal amounts, build payloads, render templates or assign
 * numbers. It only resolves the documentary line that the numbering layer must
 * use for a given origin.
 */
class FB_Document_Policy
{
    public static function resolve_for_woocommerce(int $order_id, array $payload = []): array
    {
        $territory = class_exists(FB_Store_Territory::class)
            ? FB_Store_Territory::resolve()
            : [
                'country' => '',
                'state' => '',
                'scope' => 'unknown',
                'reason' => 'territory_resolver_unavailable',
            ];

        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        if (self::is_courtesy_enabled($settings)) {
            return self::build_decision('free_cortesia', 'courtesy_free_enabled', $territory);
        }

        $decision = self::invoice_decision($territory);

        $decision = apply_filters('dacar_fb_document_policy_decision', $decision, [
            'origin' => 'woocommerce',
            'order_id' => $order_id,
            'payload' => $payload,
            'territory' => $territory,
        ]);

        if (!is_array($decision)) {
            return self::invoice_decision($territory);
        }

        $line = self::normalize_line((string) ($decision['numbering_line'] ?? ''));
        if (self::is_courtesy_line($line)) {
            return self::build_decision(
                'free_cortesia',
                (string) ($decision['reason'] ?? 'free_courtesy_document'),
                $territory
            );
        }

        return self::invoice_decision($territory);
    }

    public static function selected_document_type(array $settings): string
    {
        if (self::is_courtesy_enabled($settings)) return 'courtesy_document';
        $territory = FB_Store_Territory::resolve();
        return ($territory['country'] ?? '') === 'ES' ? 'simplified_invoice' : 'generic_invoice';
    }

    private static function invoice_decision(array $territory): array
    {
        $decision = self::build_decision('free_simplificada', 'free_local_invoice', $territory);
        if (($territory['country'] ?? '') !== 'ES') {
            $decision['document_type'] = 'generic_invoice';
            $decision['document_label'] = 'Invoice';
        }
        return $decision;
    }

    public static function map_line_to_document_type(string $line): string
    {
        switch (self::normalize_line($line)) {
            case 'free_cortesia':
            case 'documento_cortesia':
            case 'courtesy':
                return 'courtesy_document';
            case 'free_simplificada':
            case 'simplificada':
            default:
                return 'simplified_invoice';
        }
    }

    public static function map_line_to_document_label(string $line): string
    {
        switch (self::normalize_line($line)) {
            case 'free_cortesia':
            case 'documento_cortesia':
            case 'courtesy':
                return 'Documento de cortesia';
            case 'free_simplificada':
            case 'simplificada':
            default:
                return 'Factura simplificada';
        }
    }

    private static function build_decision(string $line, string $reason, array $territory = []): array
    {
        $line = self::normalize_line($line);
        if ($line === '') {
            $line = 'free_simplificada';
        }

        $decision = [
            'origin' => 'woocommerce',
            'numbering_line' => $line,
            'document_type' => self::map_line_to_document_type($line),
            'document_label' => self::map_line_to_document_label($line),
            'reason' => sanitize_key($reason),
            'store_country' => self::territory_value($territory, 'country'),
            'store_state' => self::territory_value($territory, 'state'),
            'territory_scope' => self::territory_scope($territory),
        ];

        if (self::is_courtesy_line($line)) {
            $decision['document_scope'] = 'non_fiscal';
        }

        return $decision;
    }

    private static function territory_value(array $territory, string $key): string
    {
        $value = isset($territory[$key]) && is_scalar($territory[$key])
            ? strtoupper(trim((string) $territory[$key]))
            : '';
        $value = preg_replace('/[^A-Z0-9-]/', '', $value);
        return is_string($value) ? substr($value, 0, 32) : '';
    }

    private static function territory_scope(array $territory): string
    {
        $scope = sanitize_key((string) ($territory['scope'] ?? 'unknown'));
        return in_array($scope, ['spain', 'outside_spain', 'unknown'], true)
            ? $scope
            : 'unknown';
    }

    private static function normalize_line(string $line): string
    {
        $line = sanitize_key($line);
        return in_array($line, ['simplificada', 'free_simplificada', 'free_cortesia', 'documento_cortesia', 'courtesy'], true) ? $line : '';
    }

    private static function is_courtesy_line(string $line): bool
    {
        return in_array(self::normalize_line($line), ['free_cortesia', 'documento_cortesia', 'courtesy'], true);
    }

    private static function is_courtesy_enabled(array $settings): bool
    {
        $document = isset($settings['document']) && is_array($settings['document'])
            ? $settings['document']
            : [];

        return !empty($document['courtesy_enabled']);
    }

}
