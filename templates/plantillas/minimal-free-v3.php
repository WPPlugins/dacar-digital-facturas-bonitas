<?php
/**
 * @fbui-template: normal
 * @slug: minimal-free-v3
 * @locale: es_ES
 * @fb-layout: a4-v3
 * @render_mode: local_dompdf
 * @supports_pagination: false
 * @pagination_mode: none
 * @orientation: portrait
 * @build_time: 2026-04-26T00:00:00Z
 */
if (!defined('ABSPATH')) {
    exit;
}

$dacar_fb_settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : array();
$dacar_fb_payload = is_array($dacar_fb_payload ?? null) ? $dacar_fb_payload : array();
$dacar_fb_local_i18n = $dacar_fb_payload['_fb_local_i18n'] ?? null;
if ($dacar_fb_local_i18n !== null) { \DacarDigital\FacturasBonitas\FB_Local_Document_I18n::validate($dacar_fb_local_i18n); }
$dacar_fb_label = $dacar_fb_local_i18n !== null ? $dacar_fb_local_i18n['source_context']['messages'] : array(
    'document.title.generic_invoice' => __('Factura', 'dacar-digital-facturas-bonitas'),
    'document.title.courtesy' => __('Comprobante de cortesía', 'dacar-digital-facturas-bonitas'),
    'document.reference.reference' => __('Referencia', 'dacar-digital-facturas-bonitas'),
    'document.reference.number' => __('Número', 'dacar-digital-facturas-bonitas'),
    'document.grand_total.courtesy' => __('Importe del pedido', 'dacar-digital-facturas-bonitas'),
    'document.grand_total.invoice' => __('Total factura', 'dacar-digital-facturas-bonitas'),
    'footer.courtesy' => __('Comprobante creado con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas'),
    'footer.invoice' => __('Factura creada con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas'),
    'tax.generic' => __('Impuestos', 'dacar-digital-facturas-bonitas'),
    'footer.non_fiscal_notice' => __('Documento sin validez fiscal — no es una factura', 'dacar-digital-facturas-bonitas'),
    'document.date' => __('Fecha', 'dacar-digital-facturas-bonitas'),
    'party.issuer' => __('Emisor', 'dacar-digital-facturas-bonitas'),
    'party.tax_id.seller' => __('NIF', 'dacar-digital-facturas-bonitas'),
    'party.address' => __('Dirección', 'dacar-digital-facturas-bonitas'),
    'party.location' => __('Ubicación', 'dacar-digital-facturas-bonitas'),
    'party.email' => __('Email', 'dacar-digital-facturas-bonitas'),
    'party.customer' => __('Cliente', 'dacar-digital-facturas-bonitas'),
    'party.tax_id.customer' => __('Tax ID', 'dacar-digital-facturas-bonitas'),
    'item.description' => __('Descripción', 'dacar-digital-facturas-bonitas'),
    'item.quantity' => __('Cant.', 'dacar-digital-facturas-bonitas'),
    'item.unit_price' => __('Precio', 'dacar-digital-facturas-bonitas'),
    'common.total' => __('Total', 'dacar-digital-facturas-bonitas'),
    'tax.rate' => __('IVA', 'dacar-digital-facturas-bonitas'),
    'tax.taxable_base' => __('Base imponible', 'dacar-digital-facturas-bonitas'),
    'tax.amount' => __('Cuota IVA', 'dacar-digital-facturas-bonitas'),
);


$dacar_fb_seller = (array) ($dacar_fb_payload['seller'] ?? array());
$dacar_fb_buyer = (array) ($dacar_fb_payload['buyer'] ?? array());
$dacar_fb_document = (array) ($dacar_fb_payload['document'] ?? array());
$dacar_fb_doc = (array) ($dacar_fb_payload['doc'] ?? array());
$dacar_fb_items = (array) ($dacar_fb_payload['items'] ?? ($dacar_fb_payload['lines'] ?? array()));
$totals = (array) ($dacar_fb_payload['totals'] ?? array());
$dacar_fb_tax_breakdown = (array) ($dacar_fb_payload['tax_breakdown'] ?? array());
$dacar_fb_footer = (array) ($dacar_fb_payload['footer'] ?? array());
$dacar_fb_legal = (array) ($dacar_fb_payload['legal'] ?? array());
$dacar_fb_branding = (array) ($dacar_fb_payload['branding'] ?? array());
$dacar_fb_settings_watermark = isset($dacar_fb_settings['watermark']) && is_array($dacar_fb_settings['watermark']) ? $dacar_fb_settings['watermark'] : array();
$dacar_fb_payload_watermark = isset($dacar_fb_payload['watermark']) && is_array($dacar_fb_payload['watermark']) ? $dacar_fb_payload['watermark'] : array();
$dacar_fb_watermark = array_merge($dacar_fb_settings_watermark, $dacar_fb_payload_watermark);
$dacar_fb_settings_colors = isset($dacar_fb_settings['colors']) && is_array($dacar_fb_settings['colors']) ? $dacar_fb_settings['colors'] : array();
$dacar_fb_payload_colors = isset($dacar_fb_payload['colors']) && is_array($dacar_fb_payload['colors']) ? $dacar_fb_payload['colors'] : array();
$dacar_fb_colors = array_merge($dacar_fb_settings_colors, $dacar_fb_payload_colors);

$dacar_fb_first_text = static function (array $values, string $fallback = ''): string {
    foreach ($values as $value) {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }
        if (is_numeric($value)) {
            return (string) $value;
        }
    }
    return $fallback;
};

$dacar_fb_hex_color = static function ($value, string $fallback): string {
    if (!is_string($value)) {
        return $fallback;
    }

    $value = strtoupper(trim($value));

    return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : $fallback;
};

$dacar_fb_short_text = static function ($value, int $max = 76): string {
    $value = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $value)));
    if ($value === '' || $max < 4) {
        return $value;
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($value) > $max ? rtrim(mb_substr($value, 0, $max - 3)) . '...' : $value;
    }
    return strlen($value) > $max ? rtrim(substr($value, 0, $max - 3)) . '...' : $value;
};

$dacar_fb_money = static function ($value): string {
    if ($value === null || $value === '') {
        return '-';
    }
    return (string) $value;
};

$dacar_fb_format_money_amount = static function ($value) use ($dacar_fb_payload, $dacar_fb_local_i18n): string {
    if ($dacar_fb_local_i18n !== null) { return \DacarDigital\FacturasBonitas\FB_Local_Document_I18n::money($value, $dacar_fb_local_i18n); }
    if (!is_numeric($value)) {
        return '-';
    }

    $currency = is_string($dacar_fb_payload['currency'] ?? '') ? (string) $dacar_fb_payload['currency'] : '';
    if ($currency === '' && function_exists('get_woocommerce_currency')) {
        $currency = (string) get_woocommerce_currency();
    }

    if (
        function_exists('wc_get_price_decimals')
        && function_exists('wc_get_price_decimal_separator')
        && function_exists('wc_get_price_thousand_separator')
        && function_exists('get_woocommerce_currency_symbol')
    ) {
        $symbol = html_entity_decode((string) get_woocommerce_currency_symbol($currency), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $formatted = number_format(
            (float) $value,
            (int) wc_get_price_decimals(),
            (string) wc_get_price_decimal_separator(),
            (string) wc_get_price_thousand_separator()
        );

        return $symbol !== '' ? $formatted . ' ' . $symbol : $formatted;
    }

    $symbol = strtoupper($currency) === 'EUR' || $currency === '' ? '€' : strtoupper($currency);

    return number_format((float) $value, 2, ',', '.') . ($symbol !== '' ? ' ' . $symbol : '');
};

$dacar_fb_join_location = static function (array $data): string {
    $parts = array();
    foreach (array('postcode', 'city', 'state', 'country') as $key) {
        if (!empty($data[$key]) && is_string($data[$key])) {
            $parts[] = trim($data[$key]);
        }
    }
    return trim(implode(' ', array_unique($parts)));
};

$dacar_fb_doc_label = $dacar_fb_first_text(array($dacar_fb_document['document_label'] ?? '', $dacar_fb_doc['label'] ?? ''), $dacar_fb_label['document.title.generic_invoice']);
$dacar_fb_doc_number = $dacar_fb_first_text(array($dacar_fb_document['full_number'] ?? '', $dacar_fb_doc['number'] ?? '', $dacar_fb_payload['number'] ?? '', $dacar_fb_payload['id'] ?? ''), '-');
$dacar_fb_doc_date = $dacar_fb_first_text(array($dacar_fb_document['issue_date'] ?? '', $dacar_fb_doc['date'] ?? '', $dacar_fb_payload['date'] ?? ''), '-');
$dacar_fb_doc_date_display = $dacar_fb_doc_date;
$dacar_fb_doc_date_timestamp = strtotime($dacar_fb_doc_date);
if ($dacar_fb_doc_date_timestamp !== false) {
    $dacar_fb_doc_date_display = function_exists('wp_date')
        ? wp_date('d/m/Y', $dacar_fb_doc_date_timestamp)
        : gmdate('d/m/Y', $dacar_fb_doc_date_timestamp);
}
if ($dacar_fb_local_i18n !== null && $dacar_fb_doc_date !== '-') {
    $dacar_fb_zone = new \DateTimeZone($dacar_fb_local_i18n['source_context']['timezone']);
    try { $dacar_fb_doc_date_display = (new \DateTimeImmutable($dacar_fb_doc_date, $dacar_fb_zone))->setTimezone($dacar_fb_zone)->format($dacar_fb_local_i18n['display_profile']['date_pattern']); }
    catch (\Exception $error) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The previous exception is a diagnostic cause. The outer message is a fixed error code.
        throw new \RuntimeException('local_i18n_date_invalid', 0, $error);
    }
}
$dacar_fb_doc_operation_description = $dacar_fb_first_text(array($dacar_fb_document['operation_description'] ?? '', $dacar_fb_payload['notes'] ?? ''), '');
$dacar_fb_document_type = strtolower($dacar_fb_first_text(array($dacar_fb_document['document_type'] ?? '', $dacar_fb_document['type'] ?? '', $dacar_fb_doc['document_type'] ?? '', $dacar_fb_doc['type'] ?? ''), ''));
$dacar_fb_is_simplified = $dacar_fb_document_type === 'simplified_invoice';
$dacar_fb_is_courtesy_document = $dacar_fb_document_type === 'courtesy_document';
if ($dacar_fb_is_courtesy_document) {
    $dacar_fb_doc_label = $dacar_fb_label['document.title.courtesy'];
}
$dacar_fb_document_reference_label = $dacar_fb_is_courtesy_document
    ? $dacar_fb_label['document.reference.reference']
    : $dacar_fb_label['document.reference.number'];
$dacar_fb_grand_total_label = $dacar_fb_is_courtesy_document ? $dacar_fb_label['document.grand_total.courtesy'] : $dacar_fb_label['document.grand_total.invoice'];
// Free remains simplified, but uses the normal visual structure for parties.
$dacar_fb_use_normal_visual_base = true;

$dacar_fb_brand_name = $dacar_fb_first_text(array($dacar_fb_branding['text'] ?? '', $dacar_fb_seller['name'] ?? ''), '');
$dacar_fb_logo_mode_raw = $dacar_fb_branding['logo_mode'] ?? 'text';
$dacar_fb_logo_mode = is_string($dacar_fb_logo_mode_raw) ? $dacar_fb_logo_mode_raw : 'text';
$dacar_fb_logo_url = '';
if ($dacar_fb_logo_mode === 'image') {
    $dacar_fb_logo_url = $dacar_fb_first_text(array($dacar_fb_branding['logo']['url_pdf'] ?? '', $dacar_fb_branding['logo']['url'] ?? ''), '');
}
$dacar_fb_logo_align_raw = $dacar_fb_branding['align'] ?? 'left';
$dacar_fb_logo_align = is_string($dacar_fb_logo_align_raw) ? strtolower(trim($dacar_fb_logo_align_raw)) : 'left';
if (!in_array($dacar_fb_logo_align, array('left', 'center'), true)) {
    $dacar_fb_logo_align = 'center';
}
$dacar_fb_logo_text_size_raw = $dacar_fb_branding['logo_text_size'] ?? 'm';
$dacar_fb_logo_text_size_raw = is_string($dacar_fb_logo_text_size_raw) ? strtolower(trim($dacar_fb_logo_text_size_raw)) : 'm';
if ($dacar_fb_logo_text_size_raw === 'xl') {
    $dacar_fb_logo_text_size_raw = 'l';
}
$dacar_fb_logo_text_size_map = array(
    's' => '16pt',
    'm' => '18pt',
    'l' => '22pt',
);
$dacar_fb_logo_text_size = $dacar_fb_logo_text_size_map[$dacar_fb_logo_text_size_raw] ?? $dacar_fb_logo_text_size_map['m'];
$dacar_fb_brand_name_length = function_exists('mb_strlen') ? mb_strlen($dacar_fb_brand_name, 'UTF-8') : strlen($dacar_fb_brand_name);
if ($dacar_fb_brand_name_length > 28) {
    $dacar_fb_logo_text_size = '13pt';
} elseif ($dacar_fb_brand_name_length > 22) {
    $dacar_fb_logo_text_size = '15pt';
} elseif ($dacar_fb_brand_name_length > 16 && $dacar_fb_logo_text_size === '22pt') {
    $dacar_fb_logo_text_size = '18pt';
}
$dacar_fb_color_bg = $dacar_fb_hex_color($dacar_fb_colors['bg_main'] ?? ($dacar_fb_colors['bg_main_raw'] ?? '#FFFFFF'), '#FFFFFF');
$dacar_fb_color_text = $dacar_fb_hex_color($dacar_fb_colors['text_main'] ?? '#222222', '#222222');
$dacar_fb_color_muted = '#666666';
$dacar_fb_color_soft = '#555555';
$dacar_fb_color_party_border = '#E0E0E0';
$dacar_fb_color_header_line = '#D8D8D8';
$dacar_fb_color_row_line = '#EEEEEE';
$dacar_fb_color_footer_line = '#DEDEDE';
if ($dacar_fb_color_bg !== '#FFFFFF') {
    $dacar_fb_color_muted = '#5A6470';
    $dacar_fb_color_soft = '#46515C';
    $dacar_fb_color_party_border = '#D3ECFA';
    $dacar_fb_color_header_line = '#C4E4F6';
    $dacar_fb_color_row_line = '#BFE0F2';
    $dacar_fb_color_footer_line = '#C8E6F7';
}
$dacar_fb_watermark_type = is_string($dacar_fb_watermark['type'] ?? '') ? strtolower(trim($dacar_fb_watermark['type'])) : 'text';
$dacar_fb_watermark_text = is_string($dacar_fb_watermark['text'] ?? '') ? trim(wp_strip_all_tags($dacar_fb_watermark['text'])) : '';
$dacar_fb_watermark_enabled = !empty($dacar_fb_watermark['enabled']) && $dacar_fb_watermark_type === 'text' && $dacar_fb_watermark_text !== '';
if (!empty($dacar_fb_payload['_fb_preview_disable_template_watermark'])) {
    $dacar_fb_watermark_enabled = false;
}
$dacar_fb_watermark_size_value = isset($dacar_fb_watermark['size']) && is_numeric($dacar_fb_watermark['size']) ? (int) $dacar_fb_watermark['size'] : 48;
if ($dacar_fb_watermark_size_value < 18) {
    $dacar_fb_watermark_size_value = 18;
}
if ($dacar_fb_watermark_size_value > 72) {
    $dacar_fb_watermark_size_value = 72;
}
$dacar_fb_watermark_size = $dacar_fb_watermark_size_value . 'pt';
$dacar_fb_watermark_angle_value = isset($dacar_fb_watermark['angle']) && is_numeric($dacar_fb_watermark['angle']) ? (int) $dacar_fb_watermark['angle'] : -18;
if ($dacar_fb_watermark_angle_value < -45) {
    $dacar_fb_watermark_angle_value = -45;
}
if ($dacar_fb_watermark_angle_value > 45) {
    $dacar_fb_watermark_angle_value = 45;
}
$dacar_fb_watermark_color = $dacar_fb_color_bg === '#FFFFFF' ? '#F1F2F4' : '#F2FAFE';
$dacar_fb_render_context_value = isset($render_context) && is_string($render_context) ? strtolower($render_context) : '';
$dacar_fb_render_mode_raw = $dacar_fb_payload['_fb_render_mode'] ?? '';
$dacar_fb_render_mode_value = is_string($dacar_fb_render_mode_raw) ? strtolower($dacar_fb_render_mode_raw) : '';
$dacar_fb_is_pdf_render = $dacar_fb_render_context_value === 'pdf' || $dacar_fb_render_mode_value === 'local_dompdf';
$dacar_fb_watermark_top = $dacar_fb_is_pdf_render ? '180mm' : '145mm';

$dacar_fb_footer_mode = isset($dacar_fb_footer['mode']) ? (string) $dacar_fb_footer['mode'] : 'default';
$dacar_fb_footer_text_raw = $dacar_fb_footer['text'] ?? '';
$dacar_fb_footer_url_raw = $dacar_fb_footer['url'] ?? '';
$dacar_fb_footer_text = is_string($dacar_fb_footer_text_raw) ? trim($dacar_fb_footer_text_raw) : '';
$dacar_fb_footer_url = is_string($dacar_fb_footer_url_raw) ? trim($dacar_fb_footer_url_raw) : '';
$dacar_fb_legal_text_raw = $dacar_fb_legal['text'] ?? '';
$dacar_fb_legal_text = is_string($dacar_fb_legal_text_raw) ? trim($dacar_fb_legal_text_raw) : '';
$dacar_fb_default_footer_text = $dacar_fb_is_courtesy_document
    ? $dacar_fb_label['footer.courtesy']
    : $dacar_fb_label['footer.invoice'];
$dacar_fb_footer_output_text = '';
$dacar_fb_footer_output_url = '';
if ($dacar_fb_footer_mode === 'custom' && $dacar_fb_footer_text !== '') {
    $dacar_fb_footer_output_text = $dacar_fb_footer_text;
    $dacar_fb_footer_output_url = $dacar_fb_footer_url;
} elseif ($dacar_fb_footer_mode === 'default') {
    $dacar_fb_footer_output_text = $dacar_fb_footer_text !== '' ? $dacar_fb_footer_text : $dacar_fb_default_footer_text;
    $dacar_fb_footer_output_url = $dacar_fb_footer_url;
}
if ($dacar_fb_footer_output_text === '' && $dacar_fb_legal_text !== '') {
    $dacar_fb_footer_output_text = $dacar_fb_legal_text;
}

$dacar_fb_normalize_amount = static function ($value) use ($dacar_fb_local_i18n) {
    if (is_numeric($value)) {
        return (float) $value;
    }
    if ($dacar_fb_local_i18n !== null) { throw new \RuntimeException('local_i18n_numeric_authority_missing'); }
    if (!is_string($value)) {
        return null;
    }
    $clean = preg_replace('/[^0-9,.-]/', '', trim($value));
    if ($clean === '' || $clean === '-' || $clean === '.' || $clean === ',') {
        return null;
    }
    if (strpos($clean, ',') !== false && strpos($clean, '.') !== false) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    } else {
        $clean = str_replace(',', '.', $clean);
    }
    return is_numeric($clean) ? (float) $clean : null;
};

$dacar_fb_subtotal_amount = $dacar_fb_normalize_amount($totals['subtotal'] ?? ($totals['subtotal_text'] ?? null));
$dacar_fb_tax_amount = $dacar_fb_normalize_amount($totals['tax'] ?? ($totals['tax_text'] ?? null));
$dacar_fb_shipping_amount = $dacar_fb_normalize_amount($totals['shipping'] ?? ($totals['shipping_text'] ?? null));
$dacar_fb_discount_amount = $dacar_fb_normalize_amount($totals['discount'] ?? ($totals['discount_text'] ?? null));

$dacar_fb_format_tax_rate = static function ($dacar_fb_rate) use ($dacar_fb_local_i18n): string {
    if (!is_numeric($dacar_fb_rate)) {
        return '';
    }

    $separator = $dacar_fb_local_i18n !== null ? $dacar_fb_local_i18n['display_profile']['decimal_separator'] : ',';
    return rtrim(rtrim(number_format((float) $dacar_fb_rate, 2, $separator, ''), '0'), $separator);
};

$dacar_fb_tax_rows = array();
if (!empty($dacar_fb_tax_breakdown)) {
    foreach ($dacar_fb_tax_breakdown as $dacar_fb_tax_line) {
        $dacar_fb_tax_line = (array) $dacar_fb_tax_line;
        $dacar_fb_tax_amount_line = $dacar_fb_normalize_amount($dacar_fb_tax_line['amount'] ?? ($dacar_fb_tax_line['tax_amount_text'] ?? null));
        if ($dacar_fb_tax_amount_line === null || abs($dacar_fb_tax_amount_line) < 0.00001) {
            continue;
        }

        $dacar_fb_tax_rate = isset($dacar_fb_tax_line['rate']) && is_numeric($dacar_fb_tax_line['rate']) ? (float) $dacar_fb_tax_line['rate'] : null;
        $dacar_fb_tax_label_raw = $dacar_fb_tax_line['label'] ?? '';
        $dacar_fb_tax_label = is_string($dacar_fb_tax_label_raw) ? trim($dacar_fb_tax_label_raw) : '';
        if ($dacar_fb_tax_rate === null && preg_match('/(\d+(?:[,.]\d+)?)\s*%/', $dacar_fb_tax_label, $matches)) {
            $dacar_fb_tax_rate = (float) str_replace(',', '.', $matches[1]);
        }
        if ($dacar_fb_tax_label === '' && $dacar_fb_tax_rate !== null) {
            $dacar_fb_tax_label = 'IVA ' . $dacar_fb_format_tax_rate($dacar_fb_tax_rate) . '%';
        }
        if ($dacar_fb_tax_label === '') {
            $dacar_fb_tax_label = $dacar_fb_label['tax.generic'];
        }

        $dacar_fb_tax_rate_text = $dacar_fb_tax_rate !== null ? $dacar_fb_format_tax_rate($dacar_fb_tax_rate) . '%' : $dacar_fb_tax_label;

        $dacar_fb_tax_base_line = $dacar_fb_normalize_amount($dacar_fb_tax_line['base'] ?? ($dacar_fb_tax_line['base_text'] ?? null));
        if ($dacar_fb_tax_base_line === null && $dacar_fb_tax_rate !== null && $dacar_fb_tax_rate > 0.0) {
            $dacar_fb_tax_base_line = round($dacar_fb_tax_amount_line / ($dacar_fb_tax_rate / 100), 2);
        }

        $dacar_fb_tax_base_text_raw = $dacar_fb_tax_line['base_text'] ?? '';
        $dacar_fb_tax_base_text = is_string($dacar_fb_tax_base_text_raw) ? trim($dacar_fb_tax_base_text_raw) : '';
        if ($dacar_fb_tax_base_text === '') {
            $dacar_fb_tax_base_text = $dacar_fb_tax_base_line !== null ? $dacar_fb_format_money_amount($dacar_fb_tax_base_line) : '-';
        }

        $dacar_fb_tax_amount_text_raw = $dacar_fb_tax_line['tax_amount_text'] ?? '';
        $dacar_fb_tax_amount_text = is_string($dacar_fb_tax_amount_text_raw) ? trim($dacar_fb_tax_amount_text_raw) : '';
        if ($dacar_fb_tax_amount_text === '') {
            $dacar_fb_tax_amount_text = $dacar_fb_format_money_amount($dacar_fb_tax_amount_line);
        }

        $dacar_fb_tax_total_line = $dacar_fb_tax_base_line !== null ? $dacar_fb_tax_base_line + $dacar_fb_tax_amount_line : null;
        $dacar_fb_tax_total_text = $dacar_fb_tax_total_line !== null ? $dacar_fb_format_money_amount($dacar_fb_tax_total_line) : '-';

        $dacar_fb_tax_rows[] = array(
            'label' => $dacar_fb_tax_label,
            'rate' => $dacar_fb_tax_rate,
            'rate_text' => $dacar_fb_tax_rate_text,
            'base_text' => $dacar_fb_tax_base_text,
            'amount_text' => $dacar_fb_tax_amount_text,
            'total_text' => $dacar_fb_tax_total_text,
        );
    }
}
if (count($dacar_fb_tax_rows) > 1) {
    usort($dacar_fb_tax_rows, static function (array $a, array $b): int {
        $rate_a = is_numeric($a['rate']) ? (float) $a['rate'] : 9999;
        $rate_b = is_numeric($b['rate']) ? (float) $b['rate'] : 9999;
        if ($rate_a === $rate_b) {
            return strcmp((string) $a['label'], (string) $b['label']);
        }
        return $rate_a < $rate_b ? -1 : 1;
    });
}

$dacar_fb_standard_tax_rows = array(
    4 => null,
    10 => null,
    21 => null,
);
$dacar_fb_extra_tax_rows = array();
foreach ($dacar_fb_tax_rows as $dacar_fb_tax_row) {
    $dacar_fb_rate = isset($dacar_fb_tax_row['rate']) && is_numeric($dacar_fb_tax_row['rate']) ? (float) $dacar_fb_tax_row['rate'] : null;
    $dacar_fb_matched_standard_rate = null;
    foreach (array_keys($dacar_fb_standard_tax_rows) as $dacar_fb_standard_rate) {
        if ($dacar_fb_rate !== null && abs($dacar_fb_rate - (float) $dacar_fb_standard_rate) < 0.001) {
            $dacar_fb_matched_standard_rate = $dacar_fb_standard_rate;
            break;
        }
    }

    if ($dacar_fb_matched_standard_rate !== null) {
        $dacar_fb_standard_tax_rows[$dacar_fb_matched_standard_rate] = $dacar_fb_tax_row;
        continue;
    }

    $dacar_fb_extra_tax_rows[] = $dacar_fb_tax_row;
}

$dacar_fb_fixed_tax_rows = array();
foreach ($dacar_fb_standard_tax_rows as $dacar_fb_standard_rate => $dacar_fb_tax_row) {
    if (!is_array($dacar_fb_tax_row)) {
        continue;
    }

    $dacar_fb_fixed_tax_rows[] = $dacar_fb_tax_row;
}

foreach ($dacar_fb_extra_tax_rows as $dacar_fb_tax_row) {
    $dacar_fb_fixed_tax_rows[] = $dacar_fb_tax_row;
}

$dacar_fb_tax_rows = $dacar_fb_fixed_tax_rows;

$dacar_fb_line_count = max(1, count($dacar_fb_items));
$dacar_fb_spacer_by_lines = array(
    1 => 108,
    2 => 96,
    3 => 84,
    4 => 72,
    5 => 60,
    6 => 48,
    7 => 36,
    8 => 24,
    9 => 12,
);
$dacar_fb_bottom_spacer_mm = isset($dacar_fb_spacer_by_lines[$dacar_fb_line_count]) ? (int) $dacar_fb_spacer_by_lines[$dacar_fb_line_count] : 0;
?><!doctype html>
<html lang="<?php echo $dacar_fb_local_i18n !== null ? esc_attr($dacar_fb_local_i18n['display_profile']['html_lang']) : 'es'; ?>"<?php if ($dacar_fb_local_i18n !== null): ?> dir="<?php echo esc_attr($dacar_fb_local_i18n['display_profile']['text_direction']); ?>"<?php endif; ?>>
<head>
<meta charset="utf-8">
<style>
    @page {
        size: A4 portrait;
        margin: 10mm 12mm 12mm 12mm;
    }

    html {
        margin: 0;
        padding: 0;
        background: #f3f4f6;
    }

    body {
        margin: 0;
        padding: 0;
        background: <?php echo esc_html($dacar_fb_color_bg); ?>;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
        font-size: 9.5pt;
        line-height: 1.28;
        box-sizing: border-box;
    }

    .fbv3-invoice,
    .fbv3-invoice * {
        box-sizing: border-box;
    }

    .fbv3-invoice {
        position: relative;
        width: 100%;
        max-width: 186mm;
        min-height: 260mm;
        margin: 0 auto;
        background: <?php echo esc_html($dacar_fb_color_bg); ?>;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        overflow: hidden;
    }

    .fbv3-watermark {
        position: absolute;
        left: 0;
        top: <?php echo esc_html($dacar_fb_watermark_top); ?>;
        width: 100%;
        text-align: center;
        color: <?php echo esc_html($dacar_fb_watermark_color); ?>;
        font-size: <?php echo esc_html($dacar_fb_watermark_size); ?>;
        line-height: 1;
        font-weight: 700;
        text-transform: uppercase;
        white-space: nowrap;
        z-index: 0;
        transform: rotate(<?php echo (int) $dacar_fb_watermark_angle_value; ?>deg);
        transform-origin: center center;
    }

    .fbv3-top,
    .fbv3-parties,
    .fbv3-lines,
    .fbv3-bottom-spacer,
    .fbv3-summary,
    .fbv3-footer {
        position: relative;
        z-index: 2;
    }

    table {
        border-collapse: collapse;
        border-spacing: 0;
    }

    .fbv3-top {
        width: 100%;
        margin-bottom: 8mm;
    }

    .fbv3-brand {
        width: 48%;
        vertical-align: top;
    }

    .fbv3-logo-cell {
        width: 100%;
        padding-top: 6mm;
        padding-bottom: 0;
    }

    .fbv3-doc-spacer {
        width: 48%;
    }

    .fbv3-doc {
        width: 52%;
        vertical-align: top;
        text-align: right;
    }

    .fbv3-logo-text {
        font-size: <?php echo esc_html($dacar_fb_logo_text_size); ?>;
        line-height: 1;
        font-weight: 700;
        white-space: nowrap;
    }

    .fbv3-logo-img {
        max-width: 46mm;
        max-height: 18mm;
    }

    .fbv3-title {
        font-size: 17pt;
        line-height: 1.05;
        font-weight: 700;
        margin-bottom: 3mm;
    }

    .fbv3-meta {
        font-size: 8.8pt;
        color: <?php echo esc_html($dacar_fb_color_soft); ?>;
    }

    .fbv3-meta strong {
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        font-weight: 700;
    }

    .fbv3-non-fiscal-notice {
        margin-bottom: 2.5mm;
        color: #b42318;
        font-size: 8.8pt;
        font-weight: 700;
        line-height: 1.25;
        text-transform: uppercase;
    }

    .fbv3-operation {
        margin-top: 2mm;
        font-size: 8pt;
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        text-align: right;
    }

    .fbv3-parties {
        width: 100%;
        margin-bottom: 10mm;
    }

    .fbv3-party {
        width: 50%;
        vertical-align: top;
        border: 0.2mm solid <?php echo esc_html($dacar_fb_color_party_border); ?>;
        padding: 4mm;
    }

    .fbv3-party-full {
        width: 100%;
    }

    .fbv3-party + .fbv3-party {
        border-left: 0;
    }

    .fbv3-party-title {
        font-size: 8pt;
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        text-transform: uppercase;
        letter-spacing: 0;
        margin-bottom: 2mm;
    }

    .fbv3-party-name {
        font-weight: 700;
        font-size: 10pt;
        margin-bottom: 1.5mm;
    }

    .fbv3-kv {
        margin: 0 0 0.8mm 0;
        color: <?php echo esc_html($dacar_fb_color_soft); ?>;
        overflow-wrap: anywhere;
    }

    .fbv3-kv strong {
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        font-weight: 600;
    }

    .fbv3-lines {
        width: 100%;
        margin-bottom: 7mm;
        page-break-inside: auto;
    }

    .fbv3-lines thead {
        display: table-header-group;
    }

    .fbv3-lines th {
        padding: 0 1.5mm 2.5mm 1.5mm;
        border-bottom: 0.25mm solid <?php echo esc_html($dacar_fb_color_header_line); ?>;
        font-size: 9pt;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        text-align: left;
    }

    .fbv3-lines td {
        padding: 2.8mm 1.5mm;
        border-bottom: 0.2mm solid <?php echo esc_html($dacar_fb_color_row_line); ?>;
        vertical-align: top;
    }

    .fbv3-lines tr {
        page-break-inside: avoid;
    }

    .fbv3-desc {
        width: auto;
        overflow-wrap: anywhere;
    }

    .fbv3-num {
        width: 19mm;
        text-align: right;
        white-space: nowrap;
    }

    .fbv3-price {
        width: 25mm;
        text-align: right;
        white-space: nowrap;
    }

    .fbv3-total {
        width: 27mm;
        text-align: right;
        white-space: nowrap;
    }

    .fbv3-line-name {
        font-weight: 600;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
    }

    .fbv3-line-note {
        margin-top: 0.8mm;
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        font-size: 8pt;
    }

    .fbv3-bottom-spacer {
        width: 100%;
    }

    .fbv3-bottom-spacer td {
        font-size: 1pt;
        line-height: 1pt;
    }

    .fbv3-summary {
        width: 100%;
        page-break-inside: avoid;
        margin-top: 3mm;
    }

    .fbv3-summary-left {
        width: 38%;
        vertical-align: top;
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        font-size: 8pt;
        padding-right: 8mm;
    }

    .fbv3-summary-right {
        width: 62%;
        vertical-align: top;
    }

    .fbv3-tax-summary {
        width: 100%;
        border-collapse: collapse;
        page-break-inside: avoid;
    }

    .fbv3-tax-summary th,
    .fbv3-tax-summary td {
        padding: 1.2mm 0;
        font-size: 8.5pt;
        text-align: right;
        white-space: nowrap;
    }

    .fbv3-tax-summary th {
        color: <?php echo esc_html($dacar_fb_color_soft); ?>;
        font-weight: 600;
        border-bottom: 0.2mm solid <?php echo esc_html($dacar_fb_color_header_line); ?>;
    }

    .fbv3-tax-summary th:first-child,
    .fbv3-tax-summary td:first-child {
        text-align: left;
    }

    .fbv3-tax-summary .fbv3-tax-grand td {
        border-top: 0.3mm solid <?php echo esc_html($dacar_fb_color_text); ?>;
        padding-top: 2mm;
        font-size: 10.5pt;
        font-weight: 700;
    }

    .fbv3-tax-summary .fbv3-tax-grand-label {
        text-align: right;
        padding-right: 5mm;
    }

    .fbv3-totals {
        width: 100%;
    }

    .fbv3-totals td {
        padding: 1.5mm 0;
        font-size: 9.5pt;
    }

    .fbv3-totals .k {
        color: <?php echo esc_html($dacar_fb_color_soft); ?>;
        text-align: right;
        padding-right: 5mm;
    }

    .fbv3-totals .v {
        width: 32mm;
        text-align: right;
        font-weight: 700;
        white-space: nowrap;
    }

    .fbv3-totals .grand td {
        border-top: 0.3mm solid <?php echo esc_html($dacar_fb_color_text); ?>;
        padding-top: 2.2mm;
        font-size: 11pt;
    }

    .fbv3-footer {
        margin-top: 8mm;
        padding-top: 3mm;
        border-top: 0.2mm solid <?php echo esc_html($dacar_fb_color_footer_line); ?>;
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        font-size: 8pt;
        page-break-inside: avoid;
        overflow-wrap: anywhere;
    }
</style>
</head>
<body>
<div class="fb-invoice fbv3-invoice" data-fb-template="minimal-free-v3">
    <?php if ($dacar_fb_watermark_enabled): ?>
        <div class="fbv3-watermark"><?php echo esc_html($dacar_fb_watermark_text); ?></div>
    <?php endif; ?>
    <table class="fbv3-top">
        <tr>
            <td class="fbv3-brand fbv3-logo-cell" colspan="2" style="text-align: <?php echo esc_attr($dacar_fb_logo_align); ?>;">
                <?php if ($dacar_fb_brand_name !== ''): ?>
                    <div class="fbv3-logo-text"><?php echo esc_html($dacar_fb_brand_name); ?></div>
                <?php else: ?>
                    &nbsp;
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <td class="fbv3-doc-spacer">
                &nbsp;
            </td>
            <td class="fbv3-doc">
                <div class="fbv3-title"><?php echo esc_html($dacar_fb_doc_label); ?></div>
                <?php if ($dacar_fb_is_courtesy_document): ?>
                    <div class="fbv3-non-fiscal-notice"><?php echo esc_html($dacar_fb_label['footer.non_fiscal_notice']); ?></div>
                <?php endif; ?>
                <div class="fbv3-meta"><?php echo esc_html($dacar_fb_document_reference_label); ?>: <strong><?php echo esc_html($dacar_fb_doc_number); ?></strong></div>
                <div class="fbv3-meta"><?php echo esc_html($dacar_fb_label['document.date']); ?>: <strong><?php echo esc_html($dacar_fb_doc_date_display); ?></strong></div>
            </td>
        </tr>
    </table>

    <table class="fbv3-parties">
        <tr>
            <td class="fbv3-party<?php echo (!$dacar_fb_use_normal_visual_base && $dacar_fb_is_simplified) ? ' fbv3-party-full' : ''; ?>"<?php echo (!$dacar_fb_use_normal_visual_base && $dacar_fb_is_simplified) ? ' colspan="2"' : ''; ?>>
                <div class="fbv3-party-title"><?php echo esc_html($dacar_fb_label['party.issuer']); ?></div>
                <div class="fbv3-party-name"><?php echo esc_html($dacar_fb_seller['name'] ?? ''); ?></div>
                <?php if (!empty($dacar_fb_seller['vat'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.tax_id.seller']); ?>: <strong><?php echo esc_html($dacar_fb_seller['vat']); ?></strong></p><?php endif; ?>
                <?php if (!empty($dacar_fb_seller['address'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.address']); ?>: <strong><?php echo esc_html($dacar_fb_seller['address']); ?></strong></p><?php endif; ?>
                <?php $dacar_fb_seller_location = $dacar_fb_join_location($dacar_fb_seller); ?>
                <?php if ($dacar_fb_seller_location !== ''): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.location']); ?>: <strong><?php echo esc_html($dacar_fb_seller_location); ?></strong></p><?php endif; ?>
                <?php if (!empty($dacar_fb_seller['email'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.email']); ?>: <strong><?php echo esc_html($dacar_fb_seller['email']); ?></strong></p><?php endif; ?>
            </td>
            <?php if ($dacar_fb_use_normal_visual_base || !$dacar_fb_is_simplified): ?>
                <td class="fbv3-party">
                    <div class="fbv3-party-title"><?php echo esc_html($dacar_fb_label['party.customer']); ?></div>
                    <?php if (!empty($dacar_fb_buyer['vat'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.tax_id.seller']); ?>: <strong><?php echo esc_html($dacar_fb_buyer['vat']); ?></strong></p><?php endif; ?>
                    <?php if (!empty($dacar_fb_buyer['tax_id'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.tax_id.customer']); ?>: <strong><?php echo esc_html($dacar_fb_buyer['tax_id']); ?></strong></p><?php endif; ?>
                    <?php if (!empty($dacar_fb_buyer['address'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.address']); ?>: <strong><?php echo esc_html($dacar_fb_buyer['address']); ?></strong></p><?php endif; ?>
                    <?php $dacar_fb_buyer_location = $dacar_fb_join_location($dacar_fb_buyer); ?>
                    <?php if ($dacar_fb_buyer_location !== ''): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.location']); ?>: <strong><?php echo esc_html($dacar_fb_buyer_location); ?></strong></p><?php endif; ?>
                    <?php if (!empty($dacar_fb_buyer['email'])): ?><p class="fbv3-kv"><?php echo esc_html($dacar_fb_label['party.email']); ?>: <strong><?php echo esc_html($dacar_fb_buyer['email']); ?></strong></p><?php endif; ?>
                </td>
            <?php endif; ?>
        </tr>
    </table>

    <table class="fbv3-lines">
        <thead>
            <tr>
                <th class="fbv3-desc"><?php echo esc_html($dacar_fb_label['item.description']); ?></th>
                <th class="fbv3-num"><?php echo esc_html($dacar_fb_label['item.quantity']); ?></th>
                <th class="fbv3-price"><?php echo esc_html($dacar_fb_label['item.unit_price']); ?></th>
                <th class="fbv3-total"><?php echo esc_html($dacar_fb_label['common.total']); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($dacar_fb_items as $dacar_fb_line): ?>
                <?php
                $dacar_fb_line = (array) $dacar_fb_line;
                $dacar_fb_line_name = $dacar_fb_short_text($dacar_fb_first_text(array($dacar_fb_line['name'] ?? '', $dacar_fb_line['description'] ?? ''), ''), 76);
                $dacar_fb_line_description = $dacar_fb_short_text($dacar_fb_first_text(array($dacar_fb_line['description'] ?? ''), ''), 90);
                $dacar_fb_show_description = ($dacar_fb_line_description !== '' && $dacar_fb_line_description !== $dacar_fb_line_name);
                ?>
                <tr>
                    <td class="fbv3-desc">
                        <div class="fbv3-line-name"><?php echo esc_html($dacar_fb_line_name); ?></div>
                        <?php if ($dacar_fb_show_description): ?>
                            <div class="fbv3-line-note"><?php echo esc_html($dacar_fb_line_description); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="fbv3-num"><?php echo esc_html($dacar_fb_line['qty'] ?? ($dacar_fb_line['cantidad'] ?? '')); ?></td>
                    <td class="fbv3-price">
                        <?php
                        if (!empty($dacar_fb_line['unit_price_text'])) {
                            echo esc_html($dacar_fb_line['unit_price_text']);
                        } elseif (isset($dacar_fb_line['unit_price'])) {
                            echo esc_html($dacar_fb_money($dacar_fb_line['unit_price']));
                        } elseif (!empty($dacar_fb_line['subtotal_text'])) {
                            echo esc_html($dacar_fb_line['subtotal_text']);
                        } else {
                            echo esc_html($dacar_fb_money($dacar_fb_line['subtotal'] ?? ''));
                        }
                        ?>
                    </td>
                    <td class="fbv3-total">
                        <?php echo esc_html(!empty($dacar_fb_line['total_text']) ? $dacar_fb_line['total_text'] : $dacar_fb_money($dacar_fb_line['total'] ?? ($dacar_fb_line['importe_bruto'] ?? ($dacar_fb_line['total_linea'] ?? '')))); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <table class="fbv3-bottom-spacer">
        <tr><td style="height: <?php echo (int) $dacar_fb_bottom_spacer_mm; ?>mm;">&nbsp;</td></tr>
    </table>

    <table class="fbv3-summary">
        <tr>
            <td class="fbv3-summary-left">&nbsp;</td>
            <td class="fbv3-summary-right">
                <table class="fbv3-tax-summary">
                    <thead>
                        <tr>
                            <th><?php echo esc_html($dacar_fb_label['tax.rate']); ?></th>
                            <th><?php echo esc_html($dacar_fb_label['tax.taxable_base']); ?></th>
                            <th><?php echo esc_html($dacar_fb_label['tax.amount']); ?></th>
                            <th><?php echo esc_html($dacar_fb_label['common.total']); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dacar_fb_tax_rows as $dacar_fb_tax_row): ?>
                            <tr>
                                <td><?php echo esc_html($dacar_fb_tax_row['rate_text']); ?></td>
                                <td><?php echo esc_html($dacar_fb_tax_row['base_text']); ?></td>
                                <td><?php echo esc_html($dacar_fb_tax_row['amount_text']); ?></td>
                                <td><?php echo esc_html($dacar_fb_tax_row['total_text']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fbv3-tax-grand">
                            <td class="fbv3-tax-grand-label" colspan="3"><?php echo esc_html($dacar_fb_grand_total_label); ?></td>
                            <td><?php echo esc_html(!empty($totals['grand_total_text']) ? $totals['grand_total_text'] : $dacar_fb_money($totals['total'] ?? ($totals['total_factura'] ?? ''))); ?></td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <?php if ($dacar_fb_footer_output_text !== ''): ?>
        <div class="fbv3-footer">
            <?php if ($dacar_fb_footer_output_url !== ''): ?>
                <a href="<?php echo esc_url($dacar_fb_footer_output_url); ?>" style="color:inherit;text-decoration:underline;"><?php echo nl2br(esc_html($dacar_fb_footer_output_text)); ?></a>
            <?php else: ?>
                <?php echo nl2br(esc_html($dacar_fb_footer_output_text)); ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
