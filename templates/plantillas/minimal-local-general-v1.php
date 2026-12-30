<?php
/** Local general family v1. Composition adapted from published Free 0.4.1; contract v2 only. */
if (!defined('ABSPATH')) { exit; }
if (!isset($payload['_fb_local_visual'], $payload['_fb_render_items'])) { throw new \RuntimeException('local_contract_view_missing'); }
$dacar_fb_seller = $payload['seller']; $dacar_fb_buyer = $payload['buyer'];
$dacar_fb_visual = $payload['_fb_local_visual']; $dacar_fb_background_composition = $dacar_fb_visual['colors'];
$dacar_fb_brand_name = $dacar_fb_visual['brand_text']; $dacar_fb_logo_align = $dacar_fb_visual['brand_align']; $dacar_fb_logo_text_size = '18pt';
$dacar_fb_color_bg = $dacar_fb_background_composition['page_background']; $dacar_fb_color_text = '#222222';
$dacar_fb_color_muted = $dacar_fb_background_composition['muted_text']; $dacar_fb_color_soft = $dacar_fb_background_composition['soft_text'];
$dacar_fb_color_party_border = $dacar_fb_background_composition['party_border']; $dacar_fb_color_header_line = $dacar_fb_background_composition['header_rule'];
$dacar_fb_color_row_line = $dacar_fb_background_composition['row_rule']; $dacar_fb_color_footer_line = $dacar_fb_background_composition['footer_rule'];
$dacar_fb_watermark_text = $dacar_fb_visual['watermark_text']; $dacar_fb_watermark_enabled = $dacar_fb_watermark_text !== '';
$dacar_fb_watermark_size = ((function_exists('mb_strlen') ? mb_strlen($dacar_fb_watermark_text) : strlen($dacar_fb_watermark_text)) > 15 ? '32pt' : '48pt'); $dacar_fb_watermark_angle_value = -18; $dacar_fb_watermark_color = $dacar_fb_background_composition['watermark']; $dacar_fb_watermark_top = '155mm';
$dacar_fb_render_items = $payload['_fb_render_items']; $dacar_fb_tax_rows = $payload['_fb_tax_rows'];
$dacar_fb_doc_label = $payload['_fb_document_label']; $dacar_fb_doc_number = $payload['_fb_document_number'];
$dacar_fb_doc_date_display = $payload['_fb_document_date_display']; $dacar_fb_labels = $payload['_fb_labels'];
$dacar_fb_is_courtesy_document = $payload['_fb_is_courtesy_document'];
$dacar_fb_document_reference_label = $payload['_fb_document_reference_label'];
$dacar_fb_grand_total_label = $payload['_fb_document_grand_total_label'];
$dacar_fb_document_non_fiscal_notice = $payload['_fb_document_non_fiscal_notice'];
$dacar_fb_document_html_lang = $payload['_fb_document_html_lang']; $dacar_fb_document_text_direction = $payload['_fb_document_text_direction'];
$dacar_fb_footer_output_text = $payload['_fb_document_footer_text'];
$dacar_fb_is_authorized_bonitas_preview = false; $dacar_fb_preview_document_classes = ''; $dacar_fb_preview_logo_class = ''; $dacar_fb_preview_spacer_class = '';
// Reserve only ordinary short layouts. Long fields flow naturally instead of being clipped.
$dacar_fb_party_rows = max(count($payload['_fb_party_rows']['seller']), count($payload['_fb_party_rows']['buyer']));
$dacar_fb_long_text = false;
foreach ([$dacar_fb_seller, $dacar_fb_buyer] as $dacar_fb_party) { foreach ($dacar_fb_party as $dacar_fb_value) { if (is_string($dacar_fb_value) && strlen($dacar_fb_value) > 65) { $dacar_fb_long_text = true; } } }
foreach ($dacar_fb_render_items as $dacar_fb_spacing_line) { if (strlen($dacar_fb_spacing_line['_fb_display_name']) > 50) { $dacar_fb_long_text = true; } }
$dacar_fb_bottom_spacer_mm = $dacar_fb_long_text ? 0 : max(0, 90 - 12 * count($dacar_fb_render_items) - 5 * max(0, $dacar_fb_party_rows - 4) - 5 * max(0, count($dacar_fb_tax_rows) - 3));
$dacar_fb_join_location = static function(array $data): string { return implode(' ', array_filter(array_map(static function($k) use($data) {return (string)($data[$k] ?? '');}, ['postcode','city','state','country']))); };
?><!doctype html>
<html lang="<?php echo esc_attr($dacar_fb_document_html_lang); ?>" dir="<?php echo esc_attr($dacar_fb_document_text_direction); ?>"<?php if ($dacar_fb_preview_document_classes !== '') : ?> class="<?php echo esc_attr($dacar_fb_preview_document_classes); ?>"<?php endif; ?>>
<head>
<meta charset="utf-8">
<?php if ($dacar_fb_is_authorized_bonitas_preview) : ?><?php wp_enqueue_style('dacar-fb-bonitas-preview'); wp_print_styles('dacar-fb-bonitas-preview'); ?>
<?php else : ?><style>
    @page {
        size: A4 portrait;
        margin: 10mm 12mm 12mm 12mm;
    }

    html {
        background: <?php echo esc_html($dacar_fb_color_bg); ?>;
    }
    .fb-local-page-background { position: fixed; top: -10mm; left: -12mm; width: 210mm; height: 297mm; background: <?php echo esc_html($dacar_fb_color_bg); ?>; z-index: -100; }

    body {
        margin: 0;
        padding: 0;
        background: <?php echo esc_html($dacar_fb_color_bg); ?>;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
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
        background: <?php echo esc_html($dacar_fb_color_bg); ?>;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        overflow: visible;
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
        white-space: normal;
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
        white-space: normal;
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
        position: static;
        width: 100%;
        margin-bottom: 7mm;
        page-break-inside: auto;
        table-layout: fixed;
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
        padding: 2mm 1.5mm;
        border-bottom: 0.2mm solid <?php echo esc_html($dacar_fb_color_row_line); ?>;
        vertical-align: top;
    }

    .fbv3-lines tr {
        page-break-inside: avoid;
    }

    .fbv3-desc {
        width: 60%;
        overflow: visible;
    }

    .fbv3-num {
        width: 10%;
        text-align: right;
        white-space: normal;
    }

    .fbv3-price {
        width: 15%;
        text-align: right;
        white-space: normal;
    }

    .fbv3-total {
        width: 15%;
        text-align: right;
        white-space: normal;
    }

    .fbv3-line-name {
        font-weight: 600;
        color: <?php echo esc_html($dacar_fb_color_text); ?>;
        font-size: 8pt;
        overflow: visible;
        text-overflow: ellipsis;
        white-space: normal;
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
        color: <?php echo esc_html($dacar_fb_color_muted); ?>;
        font-size: 8pt;
        padding-right: 8mm;
    }

    .fbv3-information {
        width: 100%;
    }

    .fbv3-information td {
        padding: 1.2mm 0;
        font-size: 8pt;
    }

    .fbv3-information td:last-child {
        text-align: right;
        padding-left: 2mm;
        white-space: normal;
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
        white-space: normal;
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
        white-space: normal;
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
<?php endif; ?></head>
<body>
<div class="fb-local-page-background"></div>
<div class="fb-invoice fbv3-invoice" data-fb-template="minimal-free-v3">
    <?php if ($dacar_fb_watermark_enabled): ?>
        <div class="fbv3-watermark"><?php echo esc_html($dacar_fb_watermark_text); ?></div>
    <?php endif; ?>
    <table class="fbv3-top">
        <tr>
            <td class="fbv3-brand fbv3-logo-cell<?php echo esc_attr($dacar_fb_preview_logo_class); ?>" colspan="2"<?php if (!$dacar_fb_is_authorized_bonitas_preview) : ?> style="text-align: <?php echo esc_attr($dacar_fb_logo_align); ?>;"<?php endif; ?>>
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
                <div class="fbv3-meta"><?php echo esc_html($dacar_fb_document_reference_label); ?>: <strong><?php echo esc_html($dacar_fb_doc_number); ?></strong></div>
                <div class="fbv3-meta"><?php echo esc_html($dacar_fb_labels['document.date']); ?>: <strong><?php echo esc_html($dacar_fb_doc_date_display); ?></strong></div>
            </td>
        </tr>
    </table>

    <table class="fbv3-parties"><tr>
    <?php foreach (['seller' => 'party.issuer', 'buyer' => 'party.customer'] as $dacar_fb_party => $title): ?>
        <td class="fbv3-party" style="word-wrap: break-word;">
            <div class="fbv3-party-title"><?php echo esc_html($dacar_fb_labels[$title]); ?></div>
            <div class="fbv3-party-name"><?php echo esc_html($payload[$dacar_fb_party]['name'] ?? ''); ?></div>
            <?php foreach ($payload['_fb_party_rows'][$dacar_fb_party] as $dacar_fb_row): ?>
            <p class="fbv3-kv"><?php if ($dacar_fb_row['label'] !== ''): ?><?php echo esc_html($dacar_fb_row['label']); ?>: <?php endif; ?><strong><?php echo esc_html($dacar_fb_row['value']); ?></strong></p>
            <?php endforeach; ?>
        </td>
    <?php endforeach; ?>
    </tr></table>

    <table class="fbv3-lines">
        <thead>
            <tr>
                <th class="fbv3-desc"><?php echo esc_html($dacar_fb_labels['item.description']); ?></th>
                <th class="fbv3-num"><?php echo esc_html($dacar_fb_labels['item.quantity']); ?></th>
                <th class="fbv3-price"><?php echo esc_html($dacar_fb_labels['item.unit_price']); ?></th>
                <th class="fbv3-total"><?php echo esc_html($dacar_fb_labels['common.total']); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($dacar_fb_render_items as $dacar_fb_line): ?>
                <?php
                $dacar_fb_line_name = (string) $dacar_fb_line['_fb_display_name'];
                ?>
                <tr>
                    <td class="fbv3-desc" style="word-wrap: break-word;">
                        <div class="fbv3-line-name"><?php echo esc_html($dacar_fb_line_name); ?></div>
                    </td>
                    <td class="fbv3-num"><?php echo esc_html($dacar_fb_line['_fb_quantity_display']); ?></td>
                    <td class="fbv3-price">
                        <?php
                        echo esc_html($dacar_fb_line['_fb_unit_price_display']);
                        ?>
                    </td>
                    <td class="fbv3-total">
                        <?php echo esc_html($dacar_fb_line['_fb_line_total_display']); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <table class="fbv3-bottom-spacer">
        <tr><td<?php if ($dacar_fb_is_authorized_bonitas_preview) : ?> class="<?php echo esc_attr($dacar_fb_preview_spacer_class); ?>"<?php else : ?> style="height: <?php echo (int) $dacar_fb_bottom_spacer_mm; ?>mm;"<?php endif; ?>>&nbsp;</td></tr>
    </table>

    <div class="fbv3-closing">
        <table class="fbv3-summary">
            <tr>
                <td class="fbv3-summary-left">
                    <?php if (!empty($payload['_fb_europe_information_rows'])) : ?>
                        <table class="fbv3-information">
                            <?php foreach ($payload['_fb_europe_information_rows'] as $dacar_fb_information_row) : ?>
                                <tr><td><?php echo esc_html($dacar_fb_information_row['label']); ?></td><td><?php echo esc_html($dacar_fb_information_row['value']); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    <?php else : ?>&nbsp;<?php endif; ?>
                </td>
                <td class="fbv3-summary-right">
                    <table class="fbv3-tax-summary">
                        <thead>
                            <tr>
                                <th><?php echo esc_html($dacar_fb_labels['tax.rate']); ?></th>
                                <th><?php echo esc_html($dacar_fb_labels['tax.taxable_base']); ?></th>
                                <th><?php echo esc_html($dacar_fb_labels['tax.amount']); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dacar_fb_tax_rows as $dacar_fb_tax_row): ?>
                                <tr>
                                    <td><?php echo esc_html($dacar_fb_tax_row['rate_text']); ?></td>
                                    <td><?php echo esc_html($dacar_fb_tax_row['base_text']); ?></td>
                                    <td><?php echo esc_html($dacar_fb_tax_row['amount_text']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="fbv3-tax-grand">
                                <td class="fbv3-tax-grand-label" colspan="2"><?php echo esc_html($dacar_fb_grand_total_label); ?></td>
                                <td><?php echo esc_html($payload['_fb_grand_total_display']); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <div class="fbv3-footer"<?php if ($dacar_fb_is_courtesy_document): ?> style="white-space: normal;"<?php endif; ?>><?php echo esc_html($dacar_fb_footer_output_text); ?><?php if ($dacar_fb_is_courtesy_document): ?> <span class="fbv3-non-fiscal-notice" style="display: inline; margin: 0; padding: 0; color: #b42318; font-size: 7pt; font-weight: 400; line-height: 1; text-transform: none; white-space: normal;">· <?php echo esc_html($dacar_fb_document_non_fiscal_notice); ?></span><?php endif; ?></div>
    </div>
</div>
</body>
</html>
