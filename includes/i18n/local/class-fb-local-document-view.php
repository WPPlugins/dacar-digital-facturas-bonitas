<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Explicit local projection; no quota/rate reconstruction or live visual settings. */
final class FB_Local_Document_View
{
    public static function project(array $payload, array $record): array
    {
        FB_Local_Document_Contract::validate($record);
        FB_Local_Document_Contract::validate_payload($payload, $record);
        $i18n = $record['i18n']; $f = $i18n['display_profile']; $m = $i18n['source_context']['messages'];
        $money = static function ($value) use ($i18n): string { return FB_Local_Document_I18n::money($value, $i18n); };
        $view = $payload; $type = $record['document_type']; $courtesy = $type === 'courtesy_document';
        if ($type === 'generic_invoice' || ($courtesy && $record['country'] !== 'ES')) {
            $m['tax.rate'] = $m['tax.generic']; $m['tax.amount'] = $m['tax.generic'];
        }
        $view['_fb_labels'] = $m;
        $view['_fb_document_type'] = $type;
        $view['_fb_is_courtesy_document'] = $courtesy;
        $view['_fb_document_label'] = $m[$courtesy ? 'document.title.courtesy' : ($type === 'simplified_invoice' ? 'document.title.simplified_invoice' : 'document.title.generic_invoice')];
        $view['_fb_document_number'] = (string) ($payload['document']['full_number'] ?? $payload['doc']['number'] ?? '');
        $date = new \DateTimeImmutable($payload['date'], new \DateTimeZone('UTC'));
        $view['_fb_document_date_display'] = $date->setTimezone(new \DateTimeZone($i18n['source_context']['timezone']))->format($f['date_pattern']);
        $view['_fb_document_reference_label'] = $m[$courtesy ? 'document.reference.reference' : 'document.reference.number'];
        $view['_fb_document_grand_total_label'] = $m[$courtesy ? 'document.grand_total.courtesy' : 'document.grand_total.invoice'];
        $view['_fb_document_footer_text'] = $m[$courtesy ? 'footer.courtesy' : 'footer.invoice'];
        $view['_fb_document_non_fiscal_notice'] = $m['footer.non_fiscal_notice'];
        $view['_fb_document_html_lang'] = $f['html_lang'];
        $view['_fb_document_text_direction'] = $f['text_direction'];
        $view['_fb_render_items'] = [];
        foreach ($payload['items'] as $item) {
            $item['_fb_display_name'] = (string) ($item['description'] ?? $item['name'] ?? $m['item.fallback_description']);
            $item['_fb_quantity_display'] = str_replace('.', $f['decimal_separator'], (string) $item['qty']);
            $item['_fb_unit_price_display'] = $money($item['unit_price']);
            $item['_fb_line_total_display'] = $money($item['total']);
            $view['_fb_render_items'][] = $item;
        }
        $view['_fb_tax_rows'] = [];
        foreach ($payload['tax_breakdown'] ?? [] as $tax) {
            // One row per source rate ID, including applied zero. Never index by percentage.
            $rate = rtrim(rtrim(number_format((float) $tax['rate'], 4, $f['decimal_separator'], ''), '0'), $f['decimal_separator']);
            $rate = str_replace('{value}', $rate, $f['percent_pattern']);
            $label = trim((string) ($tax['label'] ?? ''));
            $view['_fb_tax_rows'][] = [
                'rate_id' => $tax['rate_id'] ?? null, 'label' => $label,
                'rate_text' => $label !== '' ? $label : $rate,
                'base_text' => $money($tax['base']), 'amount_text' => $money($tax['amount']),
            ];
        }
        $totals = $payload['totals'];
        $view['_fb_grand_total_display'] = $money($totals['total']);
        $gross = $type === 'simplified_invoice' || (($payload['items'][0]['pricing_basis'] ?? '') === 'tax_included');
        $information = [];
        foreach (['discount', 'shipping'] as $key) {
            if (!isset($totals[$key . '_tax']) || !is_numeric($totals[$key . '_tax'])) { throw new \RuntimeException('local_contract_numeric_authority_missing'); }
            $amount = (float) $totals[$key] + ($gross ? (float) $totals[$key . '_tax'] : 0);
            if ($amount != 0.0) { $information[] = ['key' => $key, 'label' => $m['common.' . $key], 'value' => $money($amount)]; }
        }
        foreach ($payload['fees'] ?? [] as $fee) {
            $amount = (float) $fee['total'] + ($gross ? (float) $fee['tax'] : 0);
            $information[] = ['key' => 'fee', 'label' => (string) $fee['name'], 'value' => $money($amount)];
        }
        $view['_fb_europe_information_rows'] = $information;
        // Sales-tax summary is a net subtotal plus net adjustments and tax.
        // Gross information belongs only beside gross product detail.
        $net_information = [];
        foreach (['discount', 'shipping'] as $key) {
            if ((float) $totals[$key] != 0.0) {
                $net_information[] = ['key' => $key, 'label' => $m['common.' . $key], 'value' => $money($totals[$key])];
            }
        }
        foreach ($payload['fees'] ?? [] as $fee) {
            $net_information[] = ['key' => 'fee', 'label' => (string) $fee['name'], 'value' => $money($fee['total'])];
        }
        $view['_fb_summary_rows'] = array_merge([
            ['key' => 'subtotal', 'label' => $m['common.subtotal.net'], 'value' => $money($totals['subtotal'])],
        ], $net_information, [['key' => 'tax', 'label' => $m['tax.sales_tax.amount'], 'value' => $money($totals['tax'])]]);
        $view['_fb_party_rows'] = [];
        foreach (['seller', 'buyer'] as $party) {
            $data = $payload[$party]; $rows = []; $seen = [];
            foreach (['company' => '', 'vat' => 'party.tax_id.seller', 'tax_id' => 'party.tax_id.customer', 'address' => 'party.address', 'address_2' => '', 'email' => 'party.email', 'phone' => ''] as $key => $label) {
                $value = trim((string) ($data[$key] ?? ''));
                if ($value === '' || (in_array($key, ['vat', 'tax_id'], true) && in_array($value, $seen, true))) { continue; }
                if (in_array($key, ['vat', 'tax_id'], true)) { $seen[] = $value; }
                $rows[] = ['label' => $label === '' ? '' : $m[$label], 'value' => $value];
            }
            $location = [];
            foreach (['postcode', 'city', 'state', 'country'] as $key) { if (!empty($data[$key])) { $location[] = (string) $data[$key]; } }
            if ($location) { $rows[] = ['label' => $m['party.location'], 'value' => implode(' ', $location)]; }
            $view['_fb_party_rows'][$party] = $rows;
        }
        $visual = $record['visual'];
        $colors = ['page_background' => $visual['background'], 'muted_text' => '#666666', 'soft_text' => '#555555',
            'party_border' => '#E0E0E0', 'header_rule' => '#D8D8D8', 'row_rule' => '#EEEEEE', 'footer_rule' => '#DEDEDE',
            'watermark' => $visual['background'] === '#FFFFFF' ? '#F1F2F4' : '#96C2DC'];
        $view['_fb_local_visual'] = $visual + ['colors' => $colors];
        $view['_fb_sales_tax_visual'] = $view['_fb_local_visual'];
        $view['_fb_visual_identity'] = ['effective_family_id' => $record['family'], 'template_slug' => $record['template']['slug'],
            'template_version' => 1, 'fiscal_vocabulary_profile' => $record['family']];
        return $view;
    }
}
