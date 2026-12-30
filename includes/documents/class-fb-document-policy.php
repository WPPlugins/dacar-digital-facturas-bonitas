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
        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        $plan_scope = self::resolve_plan_scope();
        if ($plan_scope === '') {
            return self::build_blocked_decision('document_plan_authority_unavailable');
        }
        if ($plan_scope === 'free' && self::is_courtesy_enabled($settings)) {
            return self::build_decision('free_cortesia', 'courtesy_free_enabled');
        }
        if ($plan_scope === 'premium') {
            if (!class_exists(FB_Document_Mode_State::class)) {
                return self::build_blocked_decision('document_mode_authority_unavailable');
            }
            $effective_mode = FB_Document_Mode_State::effective();
            if (empty($effective_mode['ok'])) {
                return self::build_blocked_decision((string) ($effective_mode['error_code'] ?? 'document_mode_not_confirmed'));
            }
            $projection = (array) ($effective_mode['projection'] ?? []);
            if (!self::matches_base_country($projection)) {
                return self::build_blocked_decision('document_country_authority_mismatch');
            }
            // Territory is confirmed before filters/admin overrides can choose a fiscal line.
            if ($projection['country_code'] !== 'ES') {
                return self::build_decision('courtesy', 'country_courtesy_required');
            }
            $selected_mode = sanitize_key((string) ($effective_mode['selected_mode'] ?? ''));
            if ($selected_mode === 'courtesy_document') {
                return self::build_decision('courtesy', 'courtesy_premium_confirmed');
            }
            if (!in_array($selected_mode, ['legal_invoice', 'simplified_invoice'], true)) {
                return self::build_blocked_decision('document_mode_inactive');
            }
        }

        if ($plan_scope === 'premium' && !FB_Module_Access::billing_ready()) {
            $context = FB_Woo_Order_Context::build($order_id);
            $request = (array) ($context['document_request'] ?? []);
            if (!empty($request['request_standard_invoice'])
                || in_array($request['forced_numbering_line'] ?? '', ['normal', 'rectificativa'], true)) {
                return self::build_blocked_decision('document_billing_module_unavailable');
            }
        }

        $decision = self::build_decision('simplificada', 'default_simplified');
        if ($plan_scope === 'premium' && FB_Module_Access::billing_ready()) {
            $decision = FB_Billing_Policy::select($order_id, $payload, $settings, $decision);
        }

        if (($decision['decision_status'] ?? '') === 'blocked') { return $decision; }

        $decision = apply_filters('dacar_fb_document_policy_decision', $decision, [
            'origin' => 'woocommerce',
            'order_id' => $order_id,
            'payload' => $payload,
        ]);

        if (!is_array($decision)) {
            if ($plan_scope === 'free') { return self::local_decision($settings); }
            return self::build_decision('simplificada', 'invalid_policy_decision');
        }

        if ($plan_scope === 'free') {
            $line = self::normalize_line((string) ($decision['numbering_line'] ?? ''));
            if (self::is_courtesy_line($line)) {
                return self::build_decision('free_cortesia', (string) ($decision['reason'] ?? 'free_courtesy_document'));
            }

            return self::local_decision($settings);
        }

        $line = self::normalize_line((string) ($decision['numbering_line'] ?? ''));
        if ($line === '') {
            return self::build_decision('simplificada', 'invalid_policy_line');
        }

        $allowed_types = isset($projection['allowed_document_types']) && is_array($projection['allowed_document_types'])
            ? $projection['allowed_document_types'] : [];
        $wire_type = ['simplificada' => 'simplified', 'free_simplificada' => 'simplified', 'normal' => 'normal', 'rectificativa' => 'rectified', 'courtesy' => 'courtesy', 'free_cortesia' => 'courtesy', 'documento_cortesia' => 'courtesy'][$line] ?? '';
        if ($allowed_types !== [] && !in_array($wire_type, $allowed_types, true)) {
            return self::build_blocked_decision('document_type_not_allowed');
        }
        $required = ['normal' => 'document.normal_invoice', 'rectificativa' => 'document.rectificativa'];
        if (isset($required[$line]) && !FB_Module_Access::billing($required[$line])) {
            return self::build_blocked_decision('document_billing_authority_unavailable');
        }
        return self::build_decision($line, (string) ($decision['reason'] ?? 'policy_decision'));
    }

    public static function selected_document_type(array $settings): string
    {
        if (self::is_courtesy_enabled($settings)) { return 'courtesy_document'; }
        $country = FB_Store_Territory::resolve()['country'];
        return $country === 'ES' ? 'simplified_invoice' : 'courtesy_document';
    }

    private static function local_decision(array $settings): array
    {
        $type = self::selected_document_type($settings);
        return self::build_decision($type === 'courtesy_document' ? 'free_cortesia' : 'free_simplificada', 'free_local_invoice');
    }

    public static function map_line_to_document_type(string $line): string
    {
        switch (self::normalize_line($line)) {
            case 'free_cortesia':
            case 'documento_cortesia':
            case 'courtesy':
                return 'courtesy_document';
            case 'normal':
                return 'standard_invoice';
            case 'rectificativa':
                return 'rectified_invoice';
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
            case 'normal':
                return 'Factura normal';
            case 'rectificativa':
                return 'Factura rectificativa';
            case 'free_simplificada':
            case 'simplificada':
            default:
                return 'Factura simplificada';
        }
    }

    /** Compare the Woo store country with the owner-bound Cerebro projection. */
    public static function matches_base_country(array $projection): bool
    {
        if (!function_exists('wc_get_base_location')) {
            return false;
        }
        $base = wc_get_base_location();
        $country = strtoupper(trim((string) ($base['country'] ?? '')));
        $confirmed = (string) ($projection['country_code'] ?? '');
        return preg_match('/^[A-Z]{2}$/D', $country) === 1 && $country === $confirmed;
    }

    protected static function build_decision(string $line, string $reason): array
    {
        $line = self::normalize_line($line);
        if ($line === '') {
            $line = 'simplificada';
        }

        $decision = [
            'origin' => 'woocommerce',
            'numbering_line' => $line,
            'document_type' => self::map_line_to_document_type($line),
            'document_label' => self::map_line_to_document_label($line),
            'reason' => sanitize_key($reason),
        ];

        if (self::is_courtesy_line($line)) {
            $decision['document_scope'] = 'non_fiscal';
        }

        return $decision;
    }

    protected static function build_blocked_decision(string $error_code): array
    {
        $error_code = sanitize_key($error_code);

        return [
            'origin' => 'woocommerce',
            'numbering_line' => '',
            'document_type' => '',
            'document_label' => '',
            'reason' => 'plan_authority_unavailable',
            'decision_status' => 'blocked',
            'error_code' => $error_code !== '' ? $error_code : 'document_policy_blocked',
        ];
    }

    protected static function normalize_line(string $line): string
    {
        $line = sanitize_key($line);
        return in_array($line, ['simplificada', 'free_simplificada', 'free_cortesia', 'normal', 'rectificativa', 'documento_cortesia', 'courtesy'], true) ? $line : '';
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

    private static function resolve_plan_scope(): string
    {
        if (class_exists(FB_Entitlement_Provider::class) &&
            in_array(FB_Entitlement_Provider::connection_state(), ['blocked', 'degraded'], true)) {
            return '';
        }
        if (!class_exists(FB_Plan::class)
            || !method_exists(FB_Plan::class, 'get_tier')
            || !method_exists(FB_Plan::class, 'allowed_tiers')) {
            return '';
        }

        $tier = sanitize_key((string) FB_Plan::get_tier());
        $allowed = FB_Plan::allowed_tiers();
        if (!is_array($allowed)) {
            return '';
        }

        $allowed = array_values(array_filter(array_map(static function ($value): string {
            return is_scalar($value) ? sanitize_key((string) $value) : '';
        }, $allowed)));
        if ($tier === '' || !in_array($tier, $allowed, true)) {
            return '';
        }

        return $tier === 'free' ? 'free' : 'premium';
    }

    private static function has_explicit_standard_invoice_request(\WC_Order $order): bool
    {
        $keys = [
            '_dacar_fb_request_standard_invoice',
            '_dacar_fb_wants_invoice',
            '_dacar_fb_invoice_requested',
            '_dacar_fb_request_invoice',
        ];

        foreach ($keys as $key) {
            $value = $order->get_meta($key, true);
            if (self::is_truthy($value)) {
                return true;
            }
        }

        return false;
    }

    private static function has_buyer_fiscal_data(\WC_Order $order, array $payload): bool
    {
        $buyer = isset($payload['buyer']) && is_array($payload['buyer']) ? $payload['buyer'] : [];
        $values = [
            $buyer['tax_id'] ?? '',
            $buyer['vat'] ?? '',
            $order->get_meta('_billing_tax_id', true),
            $order->get_meta('_billing_vat_number', true),
            $order->get_meta('_billing_vat', true),
            $order->get_meta('billing_vat', true),
            $order->get_meta('vat_number', true),
            $order->get_meta('_vat_number', true),
        ];

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    protected static function payload_has_buyer_fiscal_data(array $payload): bool
    {
        $buyer = isset($payload['buyer']) && is_array($payload['buyer']) ? $payload['buyer'] : [];
        $values = [
            $buyer['tax_id'] ?? '',
            $buyer['vat'] ?? '',
        ];

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function is_truthy($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        if (!is_string($value)) {
            return false;
        }

        return in_array(strtolower(trim($value)), ['1', 'yes', 'true', 'on'], true);
    }
}
