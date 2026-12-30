<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

if (defined('DACAR_FACTURAS_BONITAS_PATH') && file_exists(DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capability-contract.php')) {
    require_once DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capability-contract.php';
}

if (defined('DACAR_FACTURAS_BONITAS_PATH') && file_exists(DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capabilities.php')) {
    require_once DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capabilities.php';
}

/**
 * Plan facade for local UI.
 *
 * This facade can paint the Bonitas cabina from entitlement/cache/local tier,
 * but it does not authorize apply, preview or sealed configurations.
 */
class FB_Plan {

    private const BLOCKING_STATUSES = ['suspended', 'quarantined', 'revoked'];

    private const LEGACY_ALIASES = [
        'colors_mode' => 'bonitas.colors_mode',
        'fonts_mode' => 'bonitas.typography_mode',
        'pdf_auto_generate' => 'pdf.auto_generate',
        'pdf_local_render' => 'pdf.local_render',
        'pdf_admin_lookup' => 'pdf.admin_lookup',
        'pdf_admin_download' => 'pdf.admin_download',
        'pdf_preview' => 'pdf.preview',
        'pdf_print' => 'pdf.print',
        'pdf_email_completed_order' => 'pdf.email_completed_order',
        'pdf_my_account' => 'pdf.my_account',
        'document_normal_recapitulativa' => 'document.normal_recapitulativa',
        'document_rectificativa_manual' => 'document.rectificativa',
        'pdf_regenerate_single' => 'pdf.regenerate_single',
        'pdf_manual_resend_email' => 'pdf.manual_resend_email',
        'pdf_simple_listing' => 'pdf.simple_listing',
        'pdf_invoice_filters' => 'pdf.invoice_filters',
        'pdf_global_listing' => 'pdf.global_listing',
        'pdf_bulk_regenerate' => 'pdf.bulk_regenerate',
        'pdf_retry_failed' => 'pdf.retry_failed',
        'pdf_zip_selected' => 'pdf.zip_selected',
        'pdf_zip_filtered' => 'pdf.zip_filtered',
        'pdf_manifest_csv' => 'pdf.manifest_csv',
        'pdf_logs_visible' => 'pdf.logs_visible',
        'pdf_logs_export' => 'pdf.logs_export',
        'pdf_version_download' => 'pdf.version_download',
        'pdf_version_restore' => 'pdf.version_restore',
        'pdf_cloud_premium' => 'render.cloud_enabled',
    ];

    public static function get_tier()
    {
        return self::resolve_tier();
    }

    public static function resolve_tier()
    {
        if (class_exists(FB_Entitlement_Provider::class)) {
            $connection_state = FB_Entitlement_Provider::connection_state();
            if (in_array($connection_state, ['blocked', 'degraded'], true)) {
                return $connection_state;
            }
            if ($connection_state === 'free') {
                return 'free';
            }
        }
        $tier = self::entitlement_tier_hint();
        if ($tier !== '') {
            return $tier;
        }

        if (defined('FB_BONITAS_LOCAL_TIER')) {
            $tier = self::sanitize_tier((string) FB_BONITAS_LOCAL_TIER);
            if ($tier !== '') {
                return $tier;
            }
        }

        if (function_exists('apply_filters')) {
            $filtered = apply_filters('dacar_fb_plan_tier', '');
            $tier = self::sanitize_tier($filtered);
            if ($tier !== '') {
                return $tier;
            }
        }

        return 'free';
    }

    public static function get_capabilities()
    {
        if (self::premium_connection_blocked()) {
            return [];
        }

        $tier = self::resolve_tier();
        $caps = class_exists(FB_Capabilities::class) ? FB_Capabilities::for_tier($tier) : [];
        $caps = is_array($caps) ? $caps : [];
        $entitlement = class_exists(FB_Entitlement_Provider::class) ? FB_Entitlement_Provider::effective_entitlement() : [];
        if (($entitlement['effective']['source'] ?? '') === 'free_visual_license_v1') {
            $caps = array_merge($entitlement['capabilities'] ?? [], $entitlement['limits'] ?? []);
        }

        if (class_exists(FB_Module_Access::class, false)) {
            foreach (FB_Module_Access::BILLING_CAPABILITIES as $key) { $caps[$key] = FB_Module_Access::billing($key); }
        }
        return self::with_legacy_aliases($caps);
    }

    public static function can($capability, $expected = null)
    {
        $value = self::value($capability, false);
        return $expected === null ? (bool) $value : $value === $expected;
    }

    public static function value($capability, $default = null)
    {
        $capability = is_string($capability) ? trim($capability) : '';
        if ($capability === '') {
            return $default;
        }

        if (self::premium_connection_blocked()) {
            return $default;
        }

        $canonical = self::LEGACY_ALIASES[$capability] ?? $capability;
        if (class_exists(FB_Module_Access::class, false) && FB_Module_Access::billing_capability($canonical)) {
            return FB_Module_Access::billing($canonical);
        }

        $entitlement = class_exists(FB_Entitlement_Provider::class) ? FB_Entitlement_Provider::effective_entitlement() : [];
        if (($entitlement['effective']['source'] ?? '') === 'free_visual_license_v1') {
            $caps = self::get_capabilities();
            return array_key_exists($capability, $caps) ? $caps[$capability] : $default;
        }
        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::value($capability, self::resolve_tier(), $default);
        }

        $caps = self::get_capabilities();
        return array_key_exists($capability, $caps) ? $caps[$capability] : $default;
    }

    public static function limit($key, $default = null)
    {
        return self::value($key, $default);
    }

    public static function sanitize_tier($value)
    {
        $value = self::sanitize_key($value);
        if ($value === 'open_visual_v1') { return $value; }
        return in_array($value, self::allowed_tiers(), true) ? $value : '';
    }

    public static function allowed_tiers()
    {
        if (class_exists(FB_Capabilities::class)) {
            $tiers = FB_Capabilities::allowed_tiers();
            if (is_array($tiers) && !empty($tiers)) {
                return $tiers;
            }
        }

        return ['free', 'basic', 'pro', 'proplus'];
    }

    private static function entitlement_tier_hint(): string
    {
        if (!class_exists(FB_Entitlement_Provider::class)) {
            return '';
        }

        $entitlement = FB_Entitlement_Provider::effective_entitlement();
        if (empty($entitlement) || !is_array($entitlement)) {
            return '';
        }

        $status = isset($entitlement['license']['status']) && is_scalar($entitlement['license']['status'])
            ? strtolower(trim((string) $entitlement['license']['status']))
            : '';
        if (in_array($status, self::BLOCKING_STATUSES, true)) {
            return 'free';
        }

        if (!empty($entitlement['compat']['plugin_tier_hint']) && is_string($entitlement['compat']['plugin_tier_hint'])) {
            return self::sanitize_tier($entitlement['compat']['plugin_tier_hint']);
        }

        $bonitas = isset($entitlement['effective']['bonitas_level']) && is_string($entitlement['effective']['bonitas_level'])
            ? self::sanitize_key($entitlement['effective']['bonitas_level'])
            : '';
        if ($bonitas === 'pro_plus') {
            return 'proplus';
        }

        if ($bonitas !== '') {
            return self::sanitize_tier($bonitas);
        }

        $tier = isset($entitlement['license']['tier']) && is_string($entitlement['license']['tier'])
            ? $entitlement['license']['tier']
            : '';

        return self::sanitize_tier($tier);
    }

    private static function premium_connection_blocked(): bool
    {
        return class_exists(FB_Entitlement_Provider::class) &&
            in_array(FB_Entitlement_Provider::connection_state(), ['blocked', 'degraded'], true);
    }

    private static function with_legacy_aliases(array $caps): array
    {
        foreach (self::LEGACY_ALIASES as $legacy => $canonical) {
            if (array_key_exists($canonical, $caps)) {
                $caps[$legacy] = $caps[$canonical];
            }
        }

        return $caps;
    }

    private static function sanitize_key($value): string
    {
        $value = is_string($value) ? $value : '';
        return function_exists('sanitize_key') ? sanitize_key($value) : strtolower(preg_replace('/[^a-z0-9_\\-]/', '', $value));
    }
}
