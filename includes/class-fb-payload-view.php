<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Payload_View {

    /**
     * Crea una vista del payload con montos formateados en texto plano.
     */
    public static function from_payload(array $payload, array $context = []): array
    {
        $currency = $context['currency'] ?? ($payload['currency'] ?? self::get_default_currency());
        $local_i18n = $context['local_i18n'] ?? null;
        if ($local_i18n !== null) {
            if (!is_array($local_i18n)) { throw new \RuntimeException('local_i18n_record_invalid'); }
            // Validate numeric authority before any legacy-derived presentation fallback.
            FB_Local_Document_I18n::project($payload, $local_i18n);
        }
        $format = function ($amount) use ($currency, $local_i18n) {
            return $local_i18n !== null ? FB_Local_Document_I18n::money($amount, $local_i18n) : self::format_money_text($amount, $currency);
        };

        $view = $payload;
        $view = self::sanitize_visual_assets($view);

        if (isset($payload['items']) && is_array($payload['items'])) {
            $items = [];
            foreach ($payload['items'] as $item) {
                $item_view = $item;
                $qty = isset($item['qty']) ? (float) $item['qty'] : 0.0;

                $unit_number = isset($item['unit_price']) ? (float) $item['unit_price'] : null;
                if ($unit_number === null && $qty > 0 && isset($item['total'])) {
                    $unit_number = (float) $item['total'] / $qty;
                }
                if ($unit_number !== null) {
                    $item_view['unit_price_text'] = $format($unit_number);
                }

                if (isset($item['total'])) {
                    $item_view['total_text'] = $format((float) $item['total']);
                }

                if (isset($item['subtotal'])) {
                    $item_view['subtotal_text'] = $format((float) $item['subtotal']);
                }

                $items[] = $item_view;
            }
            $view['items'] = $items;
        }

        if (isset($payload['tax_breakdown']) && is_array($payload['tax_breakdown'])) {
            $taxes = [];
            foreach ($payload['tax_breakdown'] as $tax) {
                if (!is_array($tax) || !self::has_visible_tax_line($tax)) {
                    continue;
                }

                $tax_view = $tax;
                if (array_key_exists('amount', $tax) && is_numeric($tax['amount'])) {
                    $tax_view['tax_amount_text'] = $format((float) $tax['amount']);
                } elseif (array_key_exists('cuota', $tax) && is_numeric($tax['cuota'])) {
                    $tax_view['tax_amount_text'] = $format((float) $tax['cuota']);
                }
                if (array_key_exists('base', $tax) && is_numeric($tax['base'])) {
                    $tax_view['base_text'] = $format((float) $tax['base']);
                }
                if (array_key_exists('total', $tax) && is_numeric($tax['total'])) {
                    $tax_view['total_text'] = $format((float) $tax['total']);
                } elseif (
                    array_key_exists('base', $tax)
                    && array_key_exists('amount', $tax)
                    && is_numeric($tax['base'])
                    && is_numeric($tax['amount'])
                ) {
                    $tax_view['total_text'] = $format((float) $tax['base'] + (float) $tax['amount']);
                }
                $taxes[] = $tax_view;
            }
            $view['tax_breakdown'] = $taxes;
        }

        if (isset($payload['totals']) && is_array($payload['totals'])) {
            $totals = $payload['totals'];
            if (isset($totals['subtotal'])) {
                $totals['subtotal_text'] = $format((float) $totals['subtotal']);
            }
            if (isset($totals['tax'])) {
                $totals['tax_text'] = $format((float) $totals['tax']);
            }
            if (isset($totals['total'])) {
                $totals['grand_total_text'] = $format((float) $totals['total']);
            }
            if (isset($totals['shipping'])) {
                $totals['shipping_text'] = $format((float) $totals['shipping']);
            }
            if (isset($totals['discount'])) {
                $totals['discount_text'] = $format((float) $totals['discount']);
            }
            if (empty($totals['rows']) || !is_array($totals['rows'])) {
                $totals['rows'] = self::build_totals_rows($totals, $view['tax_breakdown'] ?? []);
            }
            $view['totals'] = $totals;
        }

        return $local_i18n !== null ? FB_Local_Document_I18n::project($view, $local_i18n) : $view;
    }

    private static function sanitize_visual_assets(array $view): array
    {
        foreach (['brand', 'branding'] as $key) {
            if (!isset($view[$key]) || !is_array($view[$key])) {
                continue;
            }

            $view[$key] = self::sanitize_branding_asset($view[$key]);
        }

        if (isset($view['visual']) && is_array($view['visual'])) {
            if (isset($view['visual']['branding']) && is_array($view['visual']['branding'])) {
                $view['visual']['branding'] = self::sanitize_branding_asset($view['visual']['branding']);
            }
            if (isset($view['visual']['watermark']['image']) && is_array($view['visual']['watermark']['image'])) {
                $view['visual']['watermark']['image'] = self::safe_image($view['visual']['watermark']['image']);
            }
            if (isset($view['visual']['corporate_bg']['image']) && is_array($view['visual']['corporate_bg']['image'])) {
                $view['visual']['corporate_bg']['image'] = self::safe_image($view['visual']['corporate_bg']['image']);
            }
        }

        if (isset($view['watermark']['image']) && is_array($view['watermark']['image'])) {
            $view['watermark']['image'] = self::safe_image($view['watermark']['image']);
        }

        return $view;
    }

    private static function sanitize_branding_asset(array $branding): array
    {
        $logo = isset($branding['logo']) && is_array($branding['logo']) ? self::safe_image($branding['logo']) : [];
        $logo_url = self::safe_render_url($logo);

        if (!empty($logo)) {
            $branding['logo'] = $logo;
        }

        $branding['logo_url'] = $logo_url;
        if ($logo_url !== '') {
            $branding['logo']['url_pdf'] = $logo_url;
        }
        if ($logo_url === '') {
            unset($branding['logo']['url_pdf']);
            if (isset($branding['mode']) && $branding['mode'] === 'image') {
                $branding['mode'] = 'text';
            }
            if (isset($branding['logo_mode']) && $branding['logo_mode'] === 'image') {
                $branding['logo_mode'] = 'text';
            }
        }

        return $branding;
    }

    private static function safe_image(array $asset): array
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Bonitas_Assets')) {
            return FB_Bonitas_Assets::safe_image($asset);
        }

        return [
            'id' => isset($asset['id']) ? absint($asset['id']) : 0,
            'url' => '',
            'has_url' => false,
            'extension' => '',
            'status' => empty($asset) ? 'empty' : 'not_prepared',
            'prepared' => false,
        ];
    }

    private static function safe_render_url(array $asset): string
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Bonitas_Assets')) {
            return FB_Bonitas_Assets::safe_render_url($asset);
        }

        return '';
    }

    private static function build_totals_rows(array $totals, array $tax_breakdown): array
    {
        $rows = [];

        if (array_key_exists('subtotal', $totals) || array_key_exists('subtotal_text', $totals)) {
            $rows[] = [
                'label' => 'Subtotal',
                'value' => $totals['subtotal_text'] ?? ($totals['subtotal'] ?? ''),
                'type' => 'subtotal',
            ];
        }

        if (!empty($tax_breakdown)) {
            foreach ($tax_breakdown as $tax_line) {
                $tax_line = is_array($tax_line) ? $tax_line : [];
                if (!self::has_visible_tax_line($tax_line)) {
                    continue;
                }

                $label = isset($tax_line['label']) && is_string($tax_line['label'])
                    ? trim($tax_line['label'])
                    : '';
                if ($label === '' && isset($tax_line['rate']) && is_numeric($tax_line['rate'])) {
                    $label = 'IVA ' . rtrim(rtrim(number_format((float) $tax_line['rate'], 2, ',', ''), '0'), ',') . '%';
                }
                if ($label === '') {
                    $label = 'IVA';
                }

                $rows[] = [
                    'label' => $label,
                    'value' => $tax_line['tax_amount_text'] ?? ($tax_line['amount'] ?? ''),
                    'type' => 'tax',
                    'rate' => $tax_line['rate'] ?? null,
                    'base' => $tax_line['base'] ?? null,
                    'base_text' => $tax_line['base_text'] ?? '',
                ];
            }
        } elseif (self::has_visible_amount($totals['tax'] ?? null)) {
            $rows[] = [
                'label' => 'Impuestos',
                'value' => $totals['tax_text'] ?? ($totals['tax'] ?? ''),
                'type' => 'tax',
            ];
        }

        if (self::has_visible_amount($totals['shipping'] ?? null)) {
            $rows[] = [
                'label' => 'Envio',
                'value' => $totals['shipping_text'] ?? ($totals['shipping'] ?? ''),
                'type' => 'shipping',
            ];
        }

        if (self::has_visible_amount($totals['discount'] ?? null)) {
            $rows[] = [
                'label' => 'Descuento',
                'value' => $totals['discount_text'] ?? ($totals['discount'] ?? ''),
                'type' => 'discount',
            ];
        }

        if (array_key_exists('total', $totals) || array_key_exists('grand_total_text', $totals)) {
            $rows[] = [
                'label' => 'Total factura',
                'value' => $totals['grand_total_text'] ?? ($totals['total'] ?? ''),
                'type' => 'total',
                'is_total' => true,
            ];
        }

        return $rows;
    }

    private static function has_visible_tax_line(array $tax_line): bool
    {
        if (!empty($tax_line['empty_row'])) {
            return false;
        }

        $amount_keys = [
            'base',
            'base_text',
            'amount',
            'cuota',
            'tax_amount_text',
            'total',
            'total_text',
        ];

        foreach ($amount_keys as $key) {
            if (array_key_exists($key, $tax_line) && self::has_visible_amount($tax_line[$key])) {
                return true;
            }
        }

        return false;
    }

    private static function has_visible_amount($amount): bool
    {
        if (is_numeric($amount)) {
            return abs((float) $amount) > 0.00001;
        }
        if (!is_string($amount)) {
            return false;
        }

        $clean = trim($amount);
        if ($clean === '') {
            return false;
        }
        $clean = preg_replace('/[^0-9,.-]/', '', $clean);
        if ($clean === '' || $clean === '-' || $clean === '.' || $clean === ',') {
            return false;
        }
        if (strpos($clean, ',') !== false && strpos($clean, '.') !== false) {
            $clean = str_replace(',', '', $clean);
        } else {
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) && abs((float) $clean) > 0.00001;
    }

    /**
     * Formatea un monto monetario a texto plano usando ajustes de WooCommerce.
     */
    private static function format_money_text($amount, $currency): string
    {
        $decimals      = function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2;
        $decimal_sep   = function_exists('wc_get_price_decimal_separator') ? wc_get_price_decimal_separator() : ',';
        $thousand_sep  = function_exists('wc_get_price_thousand_separator') ? wc_get_price_thousand_separator() : '.';
        $symbol        = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol($currency) : self::get_currency_symbol($currency);
        $symbol        = html_entity_decode((string) $symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $formatted = number_format((float) $amount, $decimals, $decimal_sep, $thousand_sep);

        return $symbol !== '' ? $formatted . ' ' . $symbol : $formatted;
    }

    private static function get_default_currency(): string
    {
        if (function_exists('get_woocommerce_currency')) {
            return (string) get_woocommerce_currency();
        }

        $currency = (string) get_option('woocommerce_currency', 'EUR');
        return $currency !== '' ? $currency : 'EUR';
    }

    private static function get_currency_symbol($currency): string
    {
        $currency = strtoupper((string) $currency);
        $symbols = [
            'EUR' => '€',
            'USD' => '$',
            'GBP' => '£',
        ];

        return $symbols[$currency] ?? $currency;
    }
}
