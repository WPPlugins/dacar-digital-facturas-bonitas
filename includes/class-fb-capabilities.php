<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

if (defined('DACAR_FACTURAS_BONITAS_PATH') && file_exists(DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capability-contract.php')) {
    require_once DACAR_FACTURAS_BONITAS_PATH . 'includes/class-fb-capability-contract.php';
}

/**
 * Read-only local capability registry for plugin UX.
 */
class FB_Capabilities {

    public static function for_tier($tier)
    {
        return class_exists(FB_Capability_Contract::class)
            ? FB_Capability_Contract::capabilities_for_tier($tier)
            : [];
    }

    public static function allowed_tiers()
    {
        return class_exists(FB_Capability_Contract::class)
            ? FB_Capability_Contract::allowed_tiers()
            : ['free'];
    }
}
