<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/DocumentI18n.php';

/** Capture only at birth; retries receive the already persisted context. */
final class FB_Premium_Document_I18n
{
    public static function capture(string $currency, ?string $site_locale = null): array
    {
        $locale = $site_locale ?? (function_exists('get_locale') ? (string) get_locale() : 'en_US');
        $timezone = function_exists('wp_timezone_string') ? wp_timezone_string() : 'UTC';
        $decimals = function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2;
        $symbol = function_exists('get_woocommerce_currency_symbol')
            ? html_entity_decode((string) get_woocommerce_currency_symbol($currency), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $currency;
        return \FBTE_DocumentI18n::resolve($locale, __DIR__ . '/catalogs', $decimals, $timezone, $symbol);
    }

    public static function validate(array $context): void
    {
        \FBTE_DocumentI18n::validate($context);
    }
}
