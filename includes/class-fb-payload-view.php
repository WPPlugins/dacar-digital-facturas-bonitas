<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Vista documental final. Consume exclusivamente el snapshot i18n congelado.
 */
class FB_Payload_View
{
    public static function from_payload(array $payload, array $context = []): array
    {
        $contract = self::snapshot_contract($payload['_fb_document_i18n_snapshot'] ?? null);
        if (empty($contract['ok'])) {
            return [];
        }

        $snapshot = $contract['snapshot'];
        $messages = $snapshot['resolved_messages'];
        $profile = $snapshot['format_profile'];
        $currency = (string) ($context['currency'] ?? ($payload['currency'] ?? self::get_default_currency()));
        $format = static function ($amount) use ($currency, $profile): string {
            return self::format_money_text($amount, $currency, $profile);
        };

        $view = $payload;
        $view['_fb_document_requested_locale'] = (string) $snapshot['requested_locale'];
        $view['_fb_document_effective_locale'] = (string) $snapshot['effective_locale'];
        $view['_fb_document_html_lang'] = (string) $snapshot['html_lang'];
        $view['_fb_document_text_direction'] = (string) $snapshot['text_direction'];
        $view['_fb_document_fallback_reason'] = (string) $snapshot['fallback_reason'];
        $view['_fb_document_message_contract_sha256'] = (string) $snapshot['message_contract_sha256'];
        $document_type = (string) ($snapshot['document_type'] ?? ($payload['document']['document_type'] ?? ''));
        // Use only frozen generic vocabulary for general invoices and foreign courtesy.
        // The observed store country is transport context, never inferred from locale/currency.
        if ($document_type === 'generic_invoice' || ($document_type === 'courtesy_document'
            && array_key_exists('_fb_store_country', $payload) && $payload['_fb_store_country'] !== 'ES')) {
            $messages['tax.rate'] = $messages['tax.generic'];
            $messages['tax.amount'] = $messages['tax.generic'];
        }
        $view['_fb_labels'] = $messages;

        $document = isset($payload['document']) && is_array($payload['document']) ? $payload['document'] : [];
        $doc = isset($payload['doc']) && is_array($payload['doc']) ? $payload['doc'] : [];
        $view['_fb_document_number'] = self::first_text([
            $document['full_number'] ?? '', $doc['number'] ?? '', $payload['number'] ?? '', $payload['id'] ?? '',
        ], '-');
        $view['_fb_document_date_source'] = self::first_text([
            $document['issue_date'] ?? '', $doc['date'] ?? '', $payload['date'] ?? '',
        ], '-');
        $view['_fb_document_date_display'] = self::format_date(
            $view['_fb_document_date_source'],
            (string) $profile['date_pattern']
        );

        $document_type = strtolower(self::first_text([
            $document['document_type'] ?? '', $document['type'] ?? '',
            $doc['document_type'] ?? '', $doc['type'] ?? '',
        ]));
        $is_courtesy = $document_type === 'courtesy_document';
        $is_simplified = $document_type === 'simplified_invoice';
        $view['_fb_document_type'] = $document_type;
        $view['_fb_is_courtesy_document'] = $is_courtesy;
        $view['_fb_is_simplified_document'] = $is_simplified;
        $view['_fb_document_label'] = $is_courtesy
            ? $messages['document.title.courtesy']
            : ($is_simplified ? $messages['document.title.simplified_invoice'] : $messages['document.title.generic_invoice']);
        $view['_fb_document_reference_label'] = $is_courtesy
            ? $messages['document.reference.reference']
            : $messages['document.reference.number'];
        $view['_fb_document_grand_total_label'] = $is_courtesy
            ? $messages['document.grand_total.courtesy']
            : $messages['document.grand_total.invoice'];
        $view['_fb_document_footer_text'] = $is_courtesy
            ? $messages['footer.courtesy']
            : $messages['footer.invoice'];
        $view['_fb_document_non_fiscal_notice'] = $messages['footer.non_fiscal_notice'];
        $is_sales_tax = ($snapshot['fiscal_vocabulary_profile'] ?? '') === 'sales_tax';
        if ($is_sales_tax) {
            $visual = FB_Document_Family_Registry::identity_from_snapshot($snapshot, $document_type);
            if (!$is_courtesy || empty($visual['ok']) || ($visual['identity']['effective_family_id'] ?? '') !== 'sales_tax') {
                return [];
            }
            $view['_fb_visual_identity'] = $visual['identity'];
        }

        if (isset($payload['items']) && is_array($payload['items'])) {
            $items = [];
            foreach ($payload['items'] as $item) {
                $item = is_array($item) ? $item : [];
                $item_view = $item;
                $qty = isset($item['qty']) ? (float) $item['qty'] : 0.0;
                $unit_number = isset($item['unit_price']) && is_numeric($item['unit_price'])
                    ? (float) $item['unit_price']
                    : null;
                if ($unit_number === null && $qty > 0 && isset($item['total']) && is_numeric($item['total'])) {
                    $unit_number = (float) $item['total'] / $qty;
                }
                if ($unit_number !== null) {
                    $item_view['unit_price_text'] = $format($unit_number);
                }
                if (isset($item['total']) && is_numeric($item['total'])) {
                    $item_view['total_text'] = $format((float) $item['total']);
                }
                if (isset($item['subtotal']) && is_numeric($item['subtotal'])) {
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
                }
                $taxes[] = $tax_view;
            }
            $view['tax_breakdown'] = $taxes;
        }

        $view['_fb_tax_rows'] = $is_sales_tax ? self::build_sales_tax_rows(
            (array) ($payload['tax_breakdown'] ?? []), $format, $profile, $messages
        ) : self::build_tax_presentation_rows(
            isset($view['tax_breakdown']) && is_array($view['tax_breakdown']) ? $view['tax_breakdown'] : [],
            $format,
            $profile,
            $messages
        );

        if (isset($payload['totals']) && is_array($payload['totals'])) {
            $totals = $payload['totals'];
            foreach (['subtotal', 'tax', 'shipping', 'discount'] as $key) {
                if (isset($totals[$key]) && is_numeric($totals[$key])) {
                    $totals[$key . '_text'] = $format((float) $totals[$key]);
                }
            }
            if (isset($totals['total']) && is_numeric($totals['total'])) {
                $totals['grand_total_text'] = $format((float) $totals['total']);
            }
            $view['totals'] = $totals;
        }

        $view['_fb_render_items'] = self::build_render_items($view, $messages['item.fallback_description']);
        $view['_fb_grand_total_display'] = self::build_grand_total_display($view);
        if ($is_sales_tax) {
            return self::prepare_sales_tax_view($view, $messages);
        }

        // Informational amounts: discounts are already applied to product lines.
        $view['_fb_europe_information_rows'] = [];
        $totals = (array) ($payload['totals'] ?? []);
        $first_item = (array) (($payload['items'] ?? [])[0] ?? []);
        $tax_included = $is_simplified || ($first_item['pricing_basis'] ?? '') === 'tax_included';
        foreach (['discount', 'shipping'] as $key) {
            $label = $messages['common.' . $key] ?? '';
            if ($label === '' || !isset($totals[$key]) || !is_numeric($totals[$key])) continue;
            $amount = (float) $totals[$key];
            if ($tax_included) {
                // Older payloads may lack the observed quota; never invent it.
                if (!isset($totals[$key . '_tax']) || !is_numeric($totals[$key . '_tax'])) continue;
                $amount += (float) $totals[$key . '_tax'];
            }
            if (round($amount, (int) $profile['decimals']) <= 0) continue;
            $view['_fb_europe_information_rows'][] = ['key' => $key, 'label' => $label, 'amount' => $amount, 'value' => $format($amount)];
        }

        return $view;
    }

    private static function build_sales_tax_rows(array $taxes, callable $format, array $profile, array $messages): array
    {
        $rows = [];
        foreach ($taxes as $tax) {
            if (!is_array($tax) || !empty($tax['empty_row'])) continue;
            $amount = $tax['amount'] ?? ($tax['cuota'] ?? null);
            if (!is_numeric($amount)) continue;
            $rate = isset($tax['rate']) && is_numeric($tax['rate']) ? (float) $tax['rate'] : null;
            $rows[] = [
                'label' => $messages['tax.sales_tax.rate'],
                'rate' => $rate,
                'rate_text' => $rate === null ? '' : self::format_percent($rate, $profile),
                'base_text' => isset($tax['base']) && is_numeric($tax['base']) ? $format($tax['base']) : '',
                'amount_text' => $format($amount),
                'total_text' => isset($tax['total']) && is_numeric($tax['total']) ? $format($tax['total']) : '',
            ];
        }
        return $rows;
    }

    private static function prepare_sales_tax_view(array $view, array $messages): array
    {
        $totals = (array) ($view['totals'] ?? []);
        foreach (['subtotal', 'tax', 'total'] as $key) {
            if (!isset($totals[$key]) || !is_numeric($totals[$key])) return [];
        }
        $summary = [];
        foreach (['subtotal' => 'common.subtotal', 'discount' => 'common.discount', 'shipping' => 'common.shipping', 'tax' => 'tax.sales_tax.amount'] as $key => $message) {
            if (in_array($key, ['discount', 'shipping'], true) && (!isset($totals[$key]) || !is_numeric($totals[$key]) || (float) $totals[$key] === 0.0)) continue;
            $summary[] = ['key' => $key, 'label' => $messages[$message], 'value' => (string) $totals[$key . '_text']];
        }
        $view['_fb_summary_rows'] = $summary;
        $view['_fb_party_rows'] = [];
        foreach (['seller', 'buyer'] as $party) {
            $data = (array) ($view[$party] ?? []);
            $rows = [];
            $tax_id = self::first_text([$data['tax_id'] ?? '', $data['vat'] ?? '']);
            if ($tax_id !== '') $rows[] = ['label' => '', 'value' => $tax_id];
            foreach (['company' => 'party.customer', 'address' => 'party.address', 'address_2' => 'party.address', 'email' => 'party.email'] as $key => $label) {
                $text = self::first_text([$data[$key] ?? '']);
                if ($text !== '') $rows[] = ['label' => $messages[$label], 'value' => $text];
            }
            $location = [];
            foreach (['city', 'state', 'postcode', 'country'] as $key) {
                $text = self::first_text([$data[$key] ?? '']);
                if ($text !== '') $location[] = $text;
            }
            if ($location) array_splice($rows, $tax_id !== '' ? 2 : 1, 0, [['label' => $messages['party.location'], 'value' => implode(' ', $location)]]);
            $view['_fb_party_rows'][$party] = $rows;
        }
        $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
        $branding = array_merge((array) ($settings['branding'] ?? []), (array) ($view['branding'] ?? []));
        $colors = array_merge((array) ($settings['colors'] ?? []), (array) ($view['colors'] ?? []));
        $watermark = array_merge((array) ($settings['watermark'] ?? []), (array) ($view['watermark'] ?? []));
        $preset = FB_Settings::normalize_background_preset($colors['background_preset'] ?? '');
        $view['_fb_sales_tax_visual'] = [
            'brand_text' => self::first_text([$branding['text'] ?? '', $view['seller']['name'] ?? '']),
            'brand_align' => ($branding['align'] ?? '') === 'center' ? 'center' : 'left',
            'colors' => FB_Settings::background_preset_composition($preset),
            'watermark_text' => !empty($watermark['enabled']) && ($watermark['type'] ?? '') === 'text' && empty($view['_fb_preview_disable_template_watermark'])
                ? trim(wp_strip_all_tags((string) ($watermark['text'] ?? ''))) : '',
        ];
        return $view;
    }

    private static function snapshot_contract($snapshot): array
    {
        if (!is_array($snapshot) || ($snapshot['coverage_status'] ?? '') !== 'complete') {
            return ['ok' => false, 'error_code' => 'missing_document_i18n_snapshot'];
        }
        $hash = strtolower(trim((string) ($snapshot['message_contract_sha256'] ?? '')));
        $messages = isset($snapshot['resolved_messages']) && is_array($snapshot['resolved_messages'])
            ? $snapshot['resolved_messages']
            : [];
        $validation = FB_Document_Message_Contract::validate_historical_messages($hash, $messages);
        $profile = isset($snapshot['format_profile']) && is_array($snapshot['format_profile'])
            ? $snapshot['format_profile']
            : [];
        foreach ([
            'schema_version', 'date_pattern', 'decimal_separator', 'thousands_separator',
            'currency_pattern', 'currency_spacing', 'percent_pattern', 'decimals',
        ] as $key) {
            if (!array_key_exists($key, $profile)) {
                return ['ok' => false, 'error_code' => 'incomplete_document_format_profile'];
            }
        }
        $requested = FB_Document_Locale_Context::normalize_locale((string) ($snapshot['requested_locale'] ?? ''));
        $effective = FB_Document_Locale_Context::normalize_locale((string) ($snapshot['effective_locale'] ?? ''));
        $html_lang = (string) ($snapshot['html_lang'] ?? '');
        $direction = (string) ($snapshot['text_direction'] ?? '');
        if (
            empty($validation['ok']) || $requested === '' || $effective === ''
            || !preg_match('/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,16}){0,2}$/', $html_lang)
            || !in_array($direction, ['ltr', 'rtl'], true)
            || (int) $profile['schema_version'] <= 0
            || (int) $profile['decimals'] < 0 || (int) $profile['decimals'] > 8
        ) {
            return ['ok' => false, 'error_code' => 'invalid_document_i18n_snapshot'];
        }

        return ['ok' => true, 'error_code' => '', 'snapshot' => $snapshot];
    }

    private static function build_render_items(array $view, string $fallback_description): array
    {
        $render_items = [];
        foreach ((array) ($view['items'] ?? ($view['lines'] ?? [])) as $item) {
            $item_view = (array) $item;
            $item_view['_fb_display_name'] = self::fit_primary_line(self::first_text([
                $item_view['name'] ?? '', $item_view['description'] ?? '',
            ], $fallback_description));
            $item_view['_fb_quantity_display'] = $item_view['qty'] ?? ($item_view['cantidad'] ?? '');
            if (!empty($item_view['unit_price_text'])) {
                $item_view['_fb_unit_price_display'] = (string) $item_view['unit_price_text'];
            } elseif (isset($item_view['unit_price'])) {
                $item_view['_fb_unit_price_display'] = self::display_fallback($item_view['unit_price']);
            } elseif (!empty($item_view['subtotal_text'])) {
                $item_view['_fb_unit_price_display'] = (string) $item_view['subtotal_text'];
            } else {
                $item_view['_fb_unit_price_display'] = self::display_fallback($item_view['subtotal'] ?? '');
            }
            $item_view['_fb_line_total_display'] = !empty($item_view['total_text'])
                ? (string) $item_view['total_text']
                : self::display_fallback($item_view['total'] ?? ($item_view['importe_bruto'] ?? ($item_view['total_linea'] ?? '')));
            $render_items[] = $item_view;
        }

        return $render_items;
    }

    private static function fit_primary_line($value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $value)));
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            $value = mb_strlen($value) > 60 ? rtrim(mb_substr($value, 0, 57)) . '...' : $value;
        } else {
            $value = strlen($value) > 60 ? rtrim(substr($value, 0, 57)) . '...' : $value;
        }
        if ($value === '') {
            return '';
        }

        $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($characters)) {
            $characters = str_split($value);
        }
        $width = 0.0;
        foreach ($characters as $character) {
            $width += self::glyph_width($character);
        }
        if ($width <= 33.0) {
            return $value;
        }

        $source = substr($value, -3) === '...' ? array_slice($characters, 0, -3) : $characters;
        $available = 33.0 - (3 * self::glyph_width('.'));
        $fitted = [];
        $used = 0.0;
        foreach ($source as $character) {
            $character_width = self::glyph_width($character);
            if ($used + $character_width > $available) {
                break;
            }
            $fitted[] = $character;
            $used += $character_width;
        }

        return rtrim(implode('', $fitted)) . '...';
    }

    private static function glyph_width(string $character): float
    {
        if ($character === ' ') return 0.32;
        if (strpos(".,:;!|'`", $character) !== false) return 0.30;
        if (strpos('ijltrfI1[]()', $character) !== false) return 0.40;
        if (strpos('mwMW@%&', $character) !== false) return 1.30;
        if (preg_match('/[A-ZÁÉÍÓÚÜÑ]/u', $character)) return 0.72;
        if (preg_match('/[0-9]/', $character)) return 0.64;
        if (preg_match('/[a-záéíóúüñ]/u', $character)) return 0.60;
        return 0.85;
    }

    private static function build_tax_presentation_rows(array $tax_breakdown, callable $format, array $profile, array $messages): array
    {
        $rows = [];
        foreach ($tax_breakdown as $source_index => $tax_line) {
            $tax_line = is_array($tax_line) ? $tax_line : [];
            $tax_amount = self::normalize_display_amount($tax_line['amount'] ?? ($tax_line['tax_amount_text'] ?? null));
            if ($tax_amount === null || abs($tax_amount) < 0.00001) continue;
            $tax_rate = isset($tax_line['rate']) && is_numeric($tax_line['rate']) ? (float) $tax_line['rate'] : null;
            if ($tax_rate === null && isset($tax_line['label']) && is_string($tax_line['label']) && preg_match('/(\d+(?:[,.]\d+)?)\s*%/', $tax_line['label'], $matches)) {
                $tax_rate = (float) str_replace(',', '.', $matches[1]);
            }
            $tax_base = self::normalize_display_amount($tax_line['base'] ?? ($tax_line['base_text'] ?? null));
            $base_text = isset($tax_line['base_text']) && is_string($tax_line['base_text']) ? trim($tax_line['base_text']) : '';
            if ($base_text === '') $base_text = $tax_base !== null ? $format($tax_base) : '-';
            $amount_text = isset($tax_line['tax_amount_text']) && is_string($tax_line['tax_amount_text']) ? trim($tax_line['tax_amount_text']) : '';
            if ($amount_text === '') $amount_text = $format($tax_amount);
            $tax_total = $tax_base !== null ? $tax_base + $tax_amount : null;
            $rows[] = [
                'label' => $tax_rate !== null ? $messages['tax.rate'] : $messages['tax.generic'],
                'rate' => $tax_rate,
                'rate_text' => $tax_rate !== null ? self::format_percent($tax_rate, $profile) : $messages['tax.generic'],
                'base_text' => $base_text,
                'amount_text' => $amount_text,
                'total_text' => $tax_total !== null ? $format($tax_total) : '-',
                '_fb_source_index' => (int) $source_index,
            ];
        }
        usort($rows, static function (array $left, array $right): int {
            $left_rate = is_numeric($left['rate']) ? (float) $left['rate'] : 9999.0;
            $right_rate = is_numeric($right['rate']) ? (float) $right['rate'] : 9999.0;
            if ($left_rate !== $right_rate) return $left_rate < $right_rate ? -1 : 1;
            return ((int) $left['_fb_source_index']) <=> ((int) $right['_fb_source_index']);
        });
        foreach ($rows as &$row) unset($row['_fb_source_index']);
        unset($row);
        return $rows;
    }

    private static function format_date(string $source, string $pattern): string
    {
        $timestamp = strtotime($source);
        if ($timestamp === false) return $source;
        return function_exists('wp_date') ? wp_date($pattern, $timestamp) : gmdate($pattern, $timestamp);
    }

    private static function format_money_text($amount, string $currency, array $profile): string
    {
        $formatted = number_format((float) $amount, (int) $profile['decimals'], (string) $profile['decimal_separator'], (string) $profile['thousands_separator']);
        $symbol = function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol($currency) : self::get_currency_symbol($currency);
        $symbol = html_entity_decode((string) $symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($symbol === '') return $formatted;
        return strtr((string) $profile['currency_pattern'], [
            '{amount}' => $formatted, '{space}' => (string) $profile['currency_spacing'], '{symbol}' => $symbol,
        ]);
    }

    private static function format_percent(float $rate, array $profile): string
    {
        $value = number_format($rate, 2, (string) $profile['decimal_separator'], '');
        $value = rtrim(rtrim($value, '0'), (string) $profile['decimal_separator']);
        return str_replace('{value}', $value, (string) $profile['percent_pattern']);
    }

    private static function normalize_display_amount($value)
    {
        if (is_numeric($value)) return (float) $value;
        if (!is_string($value)) return null;
        $clean = preg_replace('/[^0-9,.-]/', '', trim($value));
        if ($clean === '' || in_array($clean, ['-', '.', ','], true)) return null;
        if (strpos($clean, ',') !== false && strpos($clean, '.') !== false) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } else {
            $clean = str_replace(',', '.', $clean);
        }
        return is_numeric($clean) ? (float) $clean : null;
    }

    private static function has_visible_tax_line(array $tax_line): bool
    {
        if (!empty($tax_line['empty_row'])) return false;
        foreach (['base', 'base_text', 'amount', 'cuota', 'tax_amount_text', 'total', 'total_text'] as $key) {
            if (array_key_exists($key, $tax_line) && self::has_visible_amount($tax_line[$key])) return true;
        }
        return false;
    }

    private static function has_visible_amount($amount): bool
    {
        $normalized = self::normalize_display_amount($amount);
        return $normalized !== null && abs($normalized) > 0.00001;
    }

    private static function build_grand_total_display(array $view): string
    {
        $totals = isset($view['totals']) && is_array($view['totals']) ? $view['totals'] : [];
        return !empty($totals['grand_total_text']) ? (string) $totals['grand_total_text'] : self::display_fallback($totals['total'] ?? ($totals['total_factura'] ?? ''));
    }

    private static function display_fallback($value): string
    {
        return $value === null || $value === '' ? '-' : (string) $value;
    }

    private static function get_default_currency(): string
    {
        if (function_exists('get_woocommerce_currency')) return (string) get_woocommerce_currency();
        $currency = (string) get_option('woocommerce_currency', 'EUR');
        return $currency !== '' ? $currency : 'EUR';
    }

    private static function get_currency_symbol(string $currency): string
    {
        $symbols = ['EUR' => '€', 'USD' => '$', 'GBP' => '£'];
        $currency = strtoupper($currency);
        return $symbols[$currency] ?? $currency;
    }

    private static function first_text(array $values, string $fallback = ''): string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') return trim($value);
            if (is_numeric($value)) return (string) $value;
        }
        return $fallback;
    }
}
