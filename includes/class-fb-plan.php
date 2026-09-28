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
 * Free feature facade retained for internal compatibility.
 */
class FB_Plan {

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
        'pdf_simple_listing' => 'pdf.simple_listing',
    ];

    public static function get_tier()
    {
        return self::resolve_tier();
    }

    public static function resolve_tier()
    {
        return 'free';
    }

    public static function get_capabilities()
    {
        $caps = class_exists(FB_Capabilities::class) ? FB_Capabilities::for_tier('free') : [];
        $caps = is_array($caps) ? $caps : [];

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

        if (class_exists(FB_Capability_Contract::class)) {
            return FB_Capability_Contract::value($capability, 'free', $default);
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
        return in_array($value, self::allowed_tiers(), true) ? $value : '';
    }

    public static function allowed_tiers()
    {
        return ['free'];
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
