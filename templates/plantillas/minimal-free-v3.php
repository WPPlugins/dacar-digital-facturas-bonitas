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

$settings = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class) ? \DacarDigital\FacturasBonitas\FB_Settings::get() : array();
$payload = is_array($payload ?? null) ? $payload : array();

$seller = (array) ($payload['seller'] ?? array());
$buyer = (array) ($payload['buyer'] ?? array());
$document = (array) ($payload['document'] ?? array());
$doc = (array) ($payload['doc'] ?? array());
$items = (array) ($payload['items'] ?? ($payload['lines'] ?? array()));
$totals = (array) ($payload['totals'] ?? array());
$tax_breakdown = (array) ($payload['tax_breakdown'] ?? array());
$settings_branding = isset($settings['branding']) && is_array($settings['branding']) ? $settings['branding'] : array();
$payload_branding = isset($payload['branding']) && is_array($payload['branding']) ? $payload['branding'] : array();
$settings_watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : array();
$payload_watermark = isset($payload['watermark']) && is_array($payload['watermark']) ? $payload['watermark'] : array();
$watermark = array_merge($settings_watermark, $payload_watermark);
$settings_colors = isset($settings['colors']) && is_array($settings['colors']) ? $settings['colors'] : array();
$payload_colors = isset($payload['colors']) && is_array($payload['colors']) ? $payload['colors'] : array();
$is_authorized_bonitas_preview = isset($dacar_fb_is_bonitas_preview) && $dacar_fb_is_bonitas_preview === true;
$branding = $is_authorized_bonitas_preview ? $payload_branding : $settings_branding;
$background_preset_source = $is_authorized_bonitas_preview
    ? ($payload_colors['background_preset'] ?? '')
    : ($settings_colors['background_preset'] ?? '');
if (class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class)) {
    $background_preset = \DacarDigital\FacturasBonitas\FB_Settings::normalize_background_preset($background_preset_source);
    $background_composition = \DacarDigital\FacturasBonitas\FB_Settings::background_preset_composition($background_preset);
} else {
    $background_preset = 'paper_white';
    $background_composition = array(
        'page_background' => '#FFFFFF',
        'muted_text' => '#666666',
        'soft_text' => '#555555',
        'party_border' => '#E0E0E0',
        'header_rule' => '#D8D8D8',
        'row_rule' => '#EEEEEE',
        'footer_rule' => '#DEDEDE',
        'watermark' => '#F1F2F4',
    );
}

$first_text = static function (array $values, string $fallback = ''): string {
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

$short_text = static function ($value, int $max = 76): string {
    $value = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $value)));
    if ($value === '' || $max < 4) {
        return $value;
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($value) > $max ? rtrim(mb_substr($value, 0, $max - 3)) . '...' : $value;
    }
    return strlen($value) > $max ? rtrim(substr($value, 0, $max - 3)) . '...' : $value;
};

$money = static function ($value): string {
    if ($value === null || $value === '') {
        return '-';
    }
    return (string) $value;
};

$format_money_amount = static function ($value) use ($payload): string {
    if (!is_numeric($value)) {
        return '-';
    }

    $currency = is_string($payload['currency'] ?? '') ? (string) $payload['currency'] : '';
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

$join_location = static function (array $data): string {
    $parts = array();
    foreach (array('postcode', 'city', 'state', 'country') as $key) {
        if (!empty($data[$key]) && is_string($data[$key])) {
            $parts[] = trim($data[$key]);
        }
    }
    return trim(implode(' ', array_unique($parts)));
};

$doc_label = $first_text(array($document['document_label'] ?? '', $doc['label'] ?? ''), __('Factura', 'dacar-digital-facturas-bonitas'));
$doc_number = $first_text(array($document['full_number'] ?? '', $doc['number'] ?? '', $payload['number'] ?? '', $payload['id'] ?? ''), '-');
$doc_date = $first_text(array($document['issue_date'] ?? '', $doc['date'] ?? '', $payload['date'] ?? ''), '-');
$dacar_fb_doc_date_display = $doc_date;
$dacar_fb_doc_date_timestamp = strtotime($doc_date);
if ($dacar_fb_doc_date_timestamp !== false) {
    $dacar_fb_doc_date_display = function_exists('wp_date')
        ? wp_date('d/m/Y', $dacar_fb_doc_date_timestamp)
        : gmdate('d/m/Y', $dacar_fb_doc_date_timestamp);
}
$doc_operation_description = $first_text(array($document['operation_description'] ?? '', $payload['notes'] ?? ''), '');
$document_type = strtolower($first_text(array($document['document_type'] ?? '', $document['type'] ?? '', $doc['document_type'] ?? '', $doc['type'] ?? ''), ''));
$is_simplified = $document_type === 'simplified_invoice';
$dacar_fb_is_courtesy_document = $document_type === 'courtesy_document';
if ($dacar_fb_is_courtesy_document) {
    $doc_label = __('Comprobante de cortesía', 'dacar-digital-facturas-bonitas');
}
$dacar_fb_document_reference_label = $dacar_fb_is_courtesy_document
    ? __('Referencia', 'dacar-digital-facturas-bonitas')
    : __('Número', 'dacar-digital-facturas-bonitas');
$dacar_fb_grand_total_label = $dacar_fb_is_courtesy_document ? __('Importe del pedido', 'dacar-digital-facturas-bonitas') : __('Total factura', 'dacar-digital-facturas-bonitas');
// Free remains simplified, but uses the normal visual structure for parties.
$use_normal_visual_base = true;

$brand_name = $first_text(array($branding['text'] ?? '', $seller['name'] ?? ''), '');
$logo_align_raw = $branding['align'] ?? 'left';
$logo_align = is_string($logo_align_raw) ? strtolower(trim($logo_align_raw)) : 'left';
if (!in_array($logo_align, array('left', 'center'), true)) {
    $logo_align = 'left';
}
$logo_text_size = '18pt';
$fb_color_bg = $background_composition['page_background'];
$fb_color_text = class_exists(\DacarDigital\FacturasBonitas\FB_Settings::class)
    ? \DacarDigital\FacturasBonitas\FB_Settings::COLOR_TEXT_CARBON
    : '#222222';
$fb_color_muted = $background_composition['muted_text'];
$fb_color_soft = $background_composition['soft_text'];
$fb_color_party_border = $background_composition['party_border'];
$fb_color_header_line = $background_composition['header_rule'];
$fb_color_row_line = $background_composition['row_rule'];
$fb_color_footer_line = $background_composition['footer_rule'];
$watermark_type = is_string($watermark['type'] ?? '') ? strtolower(trim($watermark['type'])) : 'text';
$watermark_text = is_string($watermark['text'] ?? '') ? trim(wp_strip_all_tags($watermark['text'])) : '';
$watermark_enabled = !empty($watermark['enabled']) && $watermark_type === 'text' && $watermark_text !== '';
if (!empty($payload['_fb_preview_disable_template_watermark'])) {
    $watermark_enabled = false;
}
$watermark_size = '48pt';
$watermark_angle_value = -18;
$watermark_color = $background_composition['watermark'];
$render_context_value = isset($render_context) && is_string($render_context) ? strtolower($render_context) : '';
$render_mode_raw = $payload['_fb_render_mode'] ?? '';
$render_mode_value = is_string($render_mode_raw) ? strtolower($render_mode_raw) : '';
$is_pdf_render = $render_context_value === 'pdf' || $render_mode_value === 'local_dompdf';
$watermark_top = $is_pdf_render ? '180mm' : '145mm';

$dacar_fb_footer_output_text = $dacar_fb_is_courtesy_document
    ? __('Comprobante creado con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas')
    : __('Factura creada con Facturas Bonitas by Dacar Digital', 'dacar-digital-facturas-bonitas');

$normalize_amount = static function ($value) {
    if (is_numeric($value)) {
        return (float) $value;
    }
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

$subtotal_amount = $normalize_amount($totals['subtotal'] ?? ($totals['subtotal_text'] ?? null));
$tax_amount = $normalize_amount($totals['tax'] ?? ($totals['tax_text'] ?? null));
$shipping_amount = $normalize_amount($totals['shipping'] ?? ($totals['shipping_text'] ?? null));
$discount_amount = $normalize_amount($totals['discount'] ?? ($totals['discount_text'] ?? null));

$format_tax_rate = static function ($rate): string {
    if (!is_numeric($rate)) {
        return '';
    }

    return rtrim(rtrim(number_format((float) $rate, 2, ',', ''), '0'), ',');
};

$tax_rows = array();
if (!empty($tax_breakdown)) {
    foreach ($tax_breakdown as $tax_line) {
        $tax_line = (array) $tax_line;
        $tax_amount_line = $normalize_amount($tax_line['amount'] ?? ($tax_line['tax_amount_text'] ?? null));
        if ($tax_amount_line === null || abs($tax_amount_line) < 0.00001) {
            continue;
        }

        $tax_rate = isset($tax_line['rate']) && is_numeric($tax_line['rate']) ? (float) $tax_line['rate'] : null;
        $tax_label_raw = $tax_line['label'] ?? '';
        $tax_label = is_string($tax_label_raw) ? trim($tax_label_raw) : '';
        if ($tax_rate === null && preg_match('/(\d+(?:[,.]\d+)?)\s*%/', $tax_label, $matches)) {
            $tax_rate = (float) str_replace(',', '.', $matches[1]);
        }
        if ($tax_label === '' && $tax_rate !== null) {
            $tax_label = 'IVA ' . $format_tax_rate($tax_rate) . '%';
        }
        if ($tax_label === '') {
            $tax_label = __('Impuestos', 'dacar-digital-facturas-bonitas');
        }

        $tax_rate_text = $tax_rate !== null ? $format_tax_rate($tax_rate) . '%' : $tax_label;

        $tax_base_line = $normalize_amount($tax_line['base'] ?? ($tax_line['base_text'] ?? null));

        $tax_base_text_raw = $tax_line['base_text'] ?? '';
        $tax_base_text = is_string($tax_base_text_raw) ? trim($tax_base_text_raw) : '';
        if ($tax_base_text === '') {
            $tax_base_text = $tax_base_line !== null ? $format_money_amount($tax_base_line) : '-';
        }

        $tax_amount_text_raw = $tax_line['tax_amount_text'] ?? '';
        $tax_amount_text = is_string($tax_amount_text_raw) ? trim($tax_amount_text_raw) : '';
        if ($tax_amount_text === '') {
            $tax_amount_text = $format_money_amount($tax_amount_line);
        }

        $tax_total_line = $tax_base_line !== null ? $tax_base_line + $tax_amount_line : null;
        $tax_total_text = $tax_total_line !== null ? $format_money_amount($tax_total_line) : '-';

        $tax_rows[] = array(
            'label' => $tax_label,
            'rate' => $tax_rate,
            'rate_text' => $tax_rate_text,
            'base_text' => $tax_base_text,
            'amount_text' => $tax_amount_text,
            'total_text' => $tax_total_text,
        );
    }
}
if (count($tax_rows) > 1) {
    usort($tax_rows, static function (array $a, array $b): int {
        $rate_a = is_numeric($a['rate']) ? (float) $a['rate'] : 9999;
        $rate_b = is_numeric($b['rate']) ? (float) $b['rate'] : 9999;
        if ($rate_a === $rate_b) {
            return strcmp((string) $a['label'], (string) $b['label']);
        }
        return $rate_a < $rate_b ? -1 : 1;
    });
}

$standard_tax_rows = array(
    4 => null,
    10 => null,
    21 => null,
);
$extra_tax_rows = array();
foreach ($tax_rows as $tax_row) {
    $rate = isset($tax_row['rate']) && is_numeric($tax_row['rate']) ? (float) $tax_row['rate'] : null;
    $matched_standard_rate = null;
    foreach (array_keys($standard_tax_rows) as $standard_rate) {
        if ($rate !== null && abs($rate - (float) $standard_rate) < 0.001) {
            $matched_standard_rate = $standard_rate;
            break;
        }
    }

    if ($matched_standard_rate !== null) {
        $standard_tax_rows[$matched_standard_rate] = $tax_row;
        continue;
    }

    $extra_tax_rows[] = $tax_row;
}

$fixed_tax_rows = array();
foreach ($standard_tax_rows as $standard_rate => $tax_row) {
    if (!is_array($tax_row)) {
        continue;
    }

    $fixed_tax_rows[] = $tax_row;
}

foreach ($extra_tax_rows as $tax_row) {
    $fixed_tax_rows[] = $tax_row;
}

$tax_rows = $fixed_tax_rows;

$dacar_fb_display_width = static function (string $value): int {
    if (function_exists('mb_strwidth')) {
        return (int) mb_strwidth($value, 'UTF-8');
    }
    if (function_exists('mb_strlen')) {
        return (int) mb_strlen($value);
    }
    return strlen($value);
};

$dacar_fb_render_items = array();
$dacar_fb_visual_line_count = 0;
foreach ($items as $dacar_fb_line) {
    $dacar_fb_line = (array) $dacar_fb_line;
    $dacar_fb_line_name = $short_text($first_text(array($dacar_fb_line['name'] ?? '', $dacar_fb_line['description'] ?? ''), ''), 76);
    $dacar_fb_line_description = $short_text($first_text(array($dacar_fb_line['description'] ?? ''), ''), 90);
    $dacar_fb_show_description = ($dacar_fb_line_description !== '' && $dacar_fb_line_description !== $dacar_fb_line_name);

    // Keep the existing discrete spacer, but budget for the text lines that
    // Dompdf can actually render instead of counting only product rows.
    $dacar_fb_name_visual_lines = max(1, (int) ceil($dacar_fb_display_width($dacar_fb_line_name) / 48));
    $dacar_fb_description_visual_lines = $dacar_fb_show_description
        ? max(1, (int) ceil($dacar_fb_display_width($dacar_fb_line_description) / 56))
        : 0;

    $dacar_fb_line['_fb_display_name'] = $dacar_fb_line_name;
    $dacar_fb_line['_fb_display_description'] = $dacar_fb_line_description;
    $dacar_fb_line['_fb_show_description'] = $dacar_fb_show_description;
    $dacar_fb_render_items[] = $dacar_fb_line;
    $dacar_fb_visual_line_count += $dacar_fb_name_visual_lines + $dacar_fb_description_visual_lines;
}

$dacar_fb_visual_line_count = max(1, $dacar_fb_visual_line_count);
$spacer_by_lines = array(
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
$bottom_spacer_mm = isset($spacer_by_lines[$dacar_fb_visual_line_count]) ? (int) $spacer_by_lines[$dacar_fb_visual_line_count] : 0;
$bottom_spacer_mm = max(0, $bottom_spacer_mm - 9);
if ($dacar_fb_is_courtesy_document) {
    // Preserve the same one-page vertical budget after adding the fixed
    // non-fiscal notice to the courtesy-document header.
    $bottom_spacer_mm = max(0, $bottom_spacer_mm - 12);
}
$dacar_fb_preview_document_classes = $is_authorized_bonitas_preview
    ? 'dacar-fb-preview-document dacar-fb-preview-preset-' . str_replace('_', '-', $background_preset)
    : '';
$dacar_fb_preview_logo_class = $is_authorized_bonitas_preview ? ' dacar-fb-preview-logo-' . $logo_align : '';
$dacar_fb_preview_spacer_class = $is_authorized_bonitas_preview ? 'dacar-fb-preview-spacer-' . $bottom_spacer_mm : '';
?><!doctype html>
<html lang="es"<?php if ($dacar_fb_preview_document_classes !== '') : ?> class="<?php echo esc_attr($dacar_fb_preview_document_classes); ?>"<?php endif; ?>>
<head>
<meta charset="utf-8">
<?php if ($is_authorized_bonitas_preview) : ?><?php wp_enqueue_style('dacar-fb-bonitas-preview'); wp_print_styles('dacar-fb-bonitas-preview'); ?>
<?php else : ?><style>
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
        background: <?php echo esc_html($fb_color_bg); ?>;
        color: <?php echo esc_html($fb_color_text); ?>;
        font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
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
        background: <?php echo esc_html($fb_color_bg); ?>;
        color: <?php echo esc_html($fb_color_text); ?>;
        overflow: hidden;
    }

    .fbv3-watermark {
        position: absolute;
        left: 0;
        top: <?php echo esc_html($watermark_top); ?>;
        width: 100%;
        text-align: center;
        color: <?php echo esc_html($watermark_color); ?>;
        font-size: <?php echo esc_html($watermark_size); ?>;
        line-height: 1;
        font-weight: 700;
        text-transform: uppercase;
        white-space: nowrap;
        z-index: 0;
        transform: rotate(<?php echo (int) $watermark_angle_value; ?>deg);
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
        font-size: <?php echo esc_html($logo_text_size); ?>;
        line-height: 1;
        font-weight: 700;
        white-space: nowrap;
    }

    .fbv3-title {
        font-size: 17pt;
        line-height: 1.05;
        font-weight: 700;
        margin-bottom: 3mm;
    }

    .fbv3-meta {
        font-size: 8.8pt;
        color: <?php echo esc_html($fb_color_soft); ?>;
    }

    .fbv3-meta strong {
        color: <?php echo esc_html($fb_color_text); ?>;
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
        color: <?php echo esc_html($fb_color_muted); ?>;
        text-align: right;
    }

    .fbv3-parties {
        width: 100%;
        margin-bottom: 10mm;
    }

    .fbv3-party {
        width: 50%;
        vertical-align: top;
        border: 0.2mm solid <?php echo esc_html($fb_color_party_border); ?>;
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
        color: <?php echo esc_html($fb_color_muted); ?>;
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
        color: <?php echo esc_html($fb_color_soft); ?>;
        overflow-wrap: anywhere;
    }

    .fbv3-kv strong {
        color: <?php echo esc_html($fb_color_text); ?>;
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
        border-bottom: 0.25mm solid <?php echo esc_html($fb_color_header_line); ?>;
        font-size: 9pt;
        color: <?php echo esc_html($fb_color_text); ?>;
        text-align: left;
    }

    .fbv3-lines td {
        padding: 2.8mm 1.5mm;
        border-bottom: 0.2mm solid <?php echo esc_html($fb_color_row_line); ?>;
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
        color: <?php echo esc_html($fb_color_text); ?>;
    }

    .fbv3-line-note {
        margin-top: 0.8mm;
        color: <?php echo esc_html($fb_color_muted); ?>;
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

    .fbv3-closing {
        page-break-inside: avoid;
    }

    .fbv3-summary-left {
        width: 38%;
        vertical-align: top;
        color: <?php echo esc_html($fb_color_muted); ?>;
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
        color: <?php echo esc_html($fb_color_soft); ?>;
        font-weight: 600;
        border-bottom: 0.2mm solid <?php echo esc_html($fb_color_header_line); ?>;
    }

    .fbv3-tax-summary th:first-child,
    .fbv3-tax-summary td:first-child {
        text-align: left;
    }

    .fbv3-tax-summary .fbv3-tax-grand td {
        border-top: 0.3mm solid <?php echo esc_html($fb_color_text); ?>;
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
        color: <?php echo esc_html($fb_color_soft); ?>;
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
        border-top: 0.3mm solid <?php echo esc_html($fb_color_text); ?>;
        padding-top: 2.2mm;
        font-size: 11pt;
    }

    .fbv3-footer {
        margin-top: 8mm;
        padding-top: 3mm;
        border-top: 0.2mm solid <?php echo esc_html($fb_color_footer_line); ?>;
        color: <?php echo esc_html($fb_color_muted); ?>;
        font-size: 8pt;
        page-break-inside: avoid;
        overflow-wrap: anywhere;
    }
</style>
<?php endif; ?></head>
<body>
<div class="fb-invoice fbv3-invoice" data-fb-template="minimal-free-v3">
    <?php if ($watermark_enabled): ?>
        <div class="fbv3-watermark"><?php echo esc_html($watermark_text); ?></div>
    <?php endif; ?>
    <table class="fbv3-top">
        <tr>
            <td class="fbv3-brand fbv3-logo-cell<?php echo esc_attr($dacar_fb_preview_logo_class); ?>" colspan="2"<?php if (!$is_authorized_bonitas_preview) : ?> style="text-align: <?php echo esc_attr($logo_align); ?>;"<?php endif; ?>>
                <?php if ($brand_name !== ''): ?>
                    <div class="fbv3-logo-text"><?php echo esc_html($brand_name); ?></div>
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
                <div class="fbv3-title"><?php echo esc_html($doc_label); ?></div>
                <?php if ($dacar_fb_is_courtesy_document): ?>
                    <div class="fbv3-non-fiscal-notice"><?php echo esc_html__('Documento sin validez fiscal — no es una factura', 'dacar-digital-facturas-bonitas'); ?></div>
                <?php endif; ?>
                <div class="fbv3-meta"><?php echo esc_html($dacar_fb_document_reference_label); ?>: <strong><?php echo esc_html($doc_number); ?></strong></div>
                <div class="fbv3-meta"><?php echo esc_html__('Fecha', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($dacar_fb_doc_date_display); ?></strong></div>
            </td>
        </tr>
    </table>

    <table class="fbv3-parties">
        <tr>
            <td class="fbv3-party<?php echo (!$use_normal_visual_base && $is_simplified) ? ' fbv3-party-full' : ''; ?>"<?php echo (!$use_normal_visual_base && $is_simplified) ? ' colspan="2"' : ''; ?>>
                <div class="fbv3-party-title"><?php echo esc_html__('Emisor', 'dacar-digital-facturas-bonitas'); ?></div>
                <div class="fbv3-party-name"><?php echo esc_html($seller['name'] ?? ''); ?></div>
                <?php if (!empty($seller['vat'])): ?><p class="fbv3-kv"><?php echo esc_html__('NIF', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($seller['vat']); ?></strong></p><?php endif; ?>
                <?php if (!empty($seller['address'])): ?><p class="fbv3-kv"><?php echo esc_html__('Dirección', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($seller['address']); ?></strong></p><?php endif; ?>
                <?php $seller_location = $join_location($seller); ?>
                <?php if ($seller_location !== ''): ?><p class="fbv3-kv"><?php echo esc_html__('Ubicación', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($seller_location); ?></strong></p><?php endif; ?>
                <?php if (!empty($seller['email'])): ?><p class="fbv3-kv"><?php echo esc_html__('Email', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($seller['email']); ?></strong></p><?php endif; ?>
            </td>
            <?php if ($use_normal_visual_base || !$is_simplified): ?>
                <td class="fbv3-party">
                    <div class="fbv3-party-title"><?php echo esc_html__('Cliente', 'dacar-digital-facturas-bonitas'); ?></div>
                    <?php if (!empty($buyer['vat'])): ?><p class="fbv3-kv"><?php echo esc_html__('NIF', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($buyer['vat']); ?></strong></p><?php endif; ?>
                    <?php if (!empty($buyer['tax_id'])): ?><p class="fbv3-kv"><?php echo esc_html__('Tax ID', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($buyer['tax_id']); ?></strong></p><?php endif; ?>
                    <?php if (!empty($buyer['address'])): ?><p class="fbv3-kv"><?php echo esc_html__('Dirección', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($buyer['address']); ?></strong></p><?php endif; ?>
                    <?php $buyer_location = $join_location($buyer); ?>
                    <?php if ($buyer_location !== ''): ?><p class="fbv3-kv"><?php echo esc_html__('Ubicación', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($buyer_location); ?></strong></p><?php endif; ?>
                    <?php if (!empty($buyer['email'])): ?><p class="fbv3-kv"><?php echo esc_html__('Email', 'dacar-digital-facturas-bonitas'); ?>: <strong><?php echo esc_html($buyer['email']); ?></strong></p><?php endif; ?>
                </td>
            <?php endif; ?>
        </tr>
    </table>

    <table class="fbv3-lines">
        <thead>
            <tr>
                <th class="fbv3-desc"><?php echo esc_html__('Descripción', 'dacar-digital-facturas-bonitas'); ?></th>
                <th class="fbv3-num"><?php echo esc_html__('Cant.', 'dacar-digital-facturas-bonitas'); ?></th>
                <th class="fbv3-price"><?php echo esc_html__('Precio', 'dacar-digital-facturas-bonitas'); ?></th>
                <th class="fbv3-total"><?php echo esc_html__('Total', 'dacar-digital-facturas-bonitas'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($dacar_fb_render_items as $dacar_fb_line): ?>
                <?php
                $dacar_fb_line_name = (string) $dacar_fb_line['_fb_display_name'];
                $dacar_fb_line_description = (string) $dacar_fb_line['_fb_display_description'];
                $dacar_fb_show_description = (bool) $dacar_fb_line['_fb_show_description'];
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
                            echo esc_html($money($dacar_fb_line['unit_price']));
                        } elseif (!empty($dacar_fb_line['subtotal_text'])) {
                            echo esc_html($dacar_fb_line['subtotal_text']);
                        } else {
                            echo esc_html($money($dacar_fb_line['subtotal'] ?? ''));
                        }
                        ?>
                    </td>
                    <td class="fbv3-total">
                        <?php echo esc_html(!empty($dacar_fb_line['total_text']) ? $dacar_fb_line['total_text'] : $money($dacar_fb_line['total'] ?? ($dacar_fb_line['importe_bruto'] ?? ($dacar_fb_line['total_linea'] ?? '')))); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <table class="fbv3-bottom-spacer">
        <tr><td<?php if ($is_authorized_bonitas_preview) : ?> class="<?php echo esc_attr($dacar_fb_preview_spacer_class); ?>"<?php else : ?> style="height: <?php echo (int) $bottom_spacer_mm; ?>mm;"<?php endif; ?>>&nbsp;</td></tr>
    </table>

    <div class="fbv3-closing">
        <table class="fbv3-summary">
            <tr>
                <td class="fbv3-summary-left">&nbsp;</td>
                <td class="fbv3-summary-right">
                    <table class="fbv3-tax-summary">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__('IVA', 'dacar-digital-facturas-bonitas'); ?></th>
                                <th><?php echo esc_html__('Base imponible', 'dacar-digital-facturas-bonitas'); ?></th>
                                <th><?php echo esc_html__('Cuota IVA', 'dacar-digital-facturas-bonitas'); ?></th>
                                <th><?php echo esc_html__('Total', 'dacar-digital-facturas-bonitas'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tax_rows as $tax_row): ?>
                                <tr>
                                    <td><?php echo esc_html($tax_row['rate_text']); ?></td>
                                    <td><?php echo esc_html($tax_row['base_text']); ?></td>
                                    <td><?php echo esc_html($tax_row['amount_text']); ?></td>
                                    <td><?php echo esc_html($tax_row['total_text']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="fbv3-tax-grand">
                                <td class="fbv3-tax-grand-label" colspan="3"><?php echo esc_html($dacar_fb_grand_total_label); ?></td>
                                <td><?php echo esc_html(!empty($totals['grand_total_text']) ? $totals['grand_total_text'] : $money($totals['total'] ?? ($totals['total_factura'] ?? ''))); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <div class="fbv3-footer"><?php echo esc_html($dacar_fb_footer_output_text); ?></div>
    </div>
</div>
</body>
</html>
