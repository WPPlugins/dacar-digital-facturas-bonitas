<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal adapter resolver for documentary entry flows.
 */
class FB_Document_Adapter_Resolver
{
    public static function resolve(FB_Document_Origin $origin)
    {
        if ($origin->key() === FB_Document_Origin::WOOCOMMERCE) {
            return class_exists(__NAMESPACE__ . '\\FB_WC_Document_Adapter')
                ? new FB_WC_Document_Adapter()
                : null;
        }

        if ($origin->key() === FB_Document_Origin::MANUAL) {
            return class_exists(__NAMESPACE__ . '\\FB_Manual_Document_Adapter')
                ? new FB_Manual_Document_Adapter()
                : null;
        }

        return null;
    }
}
