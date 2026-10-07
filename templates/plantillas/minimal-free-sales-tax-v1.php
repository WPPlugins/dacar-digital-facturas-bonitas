<?php
/**
 * @fbui-template: normal
 * @slug: minimal-free-sales-tax-v1
 * @locale: runtime_snapshot
 * @render_mode: local_dompdf
 * @supports_pagination: false
 * @pagination_mode: none
 * @orientation: portrait
 */
if (!defined('ABSPATH')) exit;
$payload = is_array($payload ?? null) ? $payload : [];
$identity = (array) ($payload['_fb_visual_identity'] ?? []);
if (
    ($identity['effective_family_id'] ?? '') !== 'sales_tax'
    || ($identity['template_slug'] ?? '') !== 'minimal-free-sales-tax-v1'
    || (int) ($identity['template_version'] ?? 0) !== 1
    || ($identity['fiscal_vocabulary_profile'] ?? '') !== 'sales_tax'
    || ($payload['_fb_document_type'] ?? '') !== 'courtesy_document'
    || !isset($payload['_fb_sales_tax_visual'], $payload['_fb_render_items'], $payload['_fb_summary_rows'], $payload['_fb_labels'])
) return;
$labels = $payload['_fb_labels'];
$visual = $payload['_fb_sales_tax_visual'];
$colors = $visual['colors'];
// Normal-flow reserve for this A4 layout, using its measured Dompdf row heights.
// Translation wrapping is covered by the 277–287mm footer band, not locale rules.
$party_rows = max(
    count($payload['_fb_party_rows']['seller']) + (!empty($payload['seller']['name']) ? 1 : 0),
    count($payload['_fb_party_rows']['buyer']) + (!empty($payload['buyer']['name']) ? 1 : 0)
);
$tax_rows = count($payload['_fb_tax_rows']);
$footer_reserve_mm = $tax_rows > 4 ? 0 : max(0, 277.8 - (
    109.926 + 7.175 * count($payload['_fb_render_items']) + 6.075 * $party_rows
    + 6.775 * count($payload['_fb_summary_rows']) + 6.343 * $tax_rows
    + ($tax_rows > 0 ? 6.542 : 0)
));
?><!doctype html>
<html lang="<?php echo esc_attr($payload['_fb_document_html_lang']); ?>" dir="<?php echo esc_attr($payload['_fb_document_text_direction']); ?>">
<head>
<meta charset="utf-8">
<style>
@page { size: A4 portrait; margin: 10mm 12mm 12mm 12mm; }
html { background: <?php echo esc_html($colors['page_background']); ?>; }
body { margin: 0; font-family: "DejaVu Sans", sans-serif; font-size: 9pt; line-height: 1.4; color: #222222; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.fbst-document { position: relative; }
.fbst-brand { font-size: 18pt; font-weight: 700; margin-bottom: 2mm; text-align: <?php echo esc_attr($visual['brand_align']); ?>; }
.fbst-header { text-align: right; margin-bottom: 4mm; }
.fbst-title { font-size: 18pt; font-weight: 700; margin-bottom: 3mm; }
.fbst-meta { color: <?php echo esc_html($colors['soft_text']); ?>; margin: 1mm 0; }
.fbst-parties { margin-bottom: 4mm; page-break-inside: avoid; }
.fbst-party { width: 50%; border: 0.2mm solid <?php echo esc_html($colors['party_border']); ?>; padding: 3mm; vertical-align: top; }
.fbst-party-title { color: <?php echo esc_html($colors['muted_text']); ?>; font-size: 8pt; margin-bottom: 2mm; }
.fbst-party-name { font-weight: 700; margin-bottom: 2mm; }
.fbst-party-row { font-size: 8.5pt; margin: 0.7mm 0; overflow-wrap: break-word; }
.fbst-lines th { padding: 2mm 1.5mm; border-bottom: 0.2mm solid <?php echo esc_html($colors['header_rule']); ?>; font-size: 9pt; }
.fbst-lines td { padding: 0.8mm 1.5mm; border-bottom: 0.2mm solid <?php echo esc_html($colors['row_rule']); ?>; font-size: 8.5pt; }
.fbst-desc { width: 59%; text-align: left; }
.fbst-qty { width: 8%; text-align: right; }
.fbst-price { width: 16%; text-align: right; }
.fbst-total { width: 17%; text-align: right; }
.fbst-name { font-size: 8pt; font-weight: 600; white-space: nowrap; }
.fbst-qty, .fbst-price, .fbst-total { white-space: nowrap; }
.fbst-closing { margin-top: 3mm; page-break-inside: avoid; }
.fbst-summary-space { width: 25%; }
.fbst-summary-main { width: 75%; }
.fbst-tax th, .fbst-tax td { padding: 0.8mm 1mm; font-size: 7.5pt; text-align: right; }
.fbst-tax th { color: <?php echo esc_html($colors['soft_text']); ?>; border-bottom: 0.2mm solid <?php echo esc_html($colors['header_rule']); ?>; }
.fbst-tax th:first-child, .fbst-tax td:first-child { text-align: left; width: 26%; }
.fbst-tax th:nth-child(2), .fbst-tax th:nth-child(3) { width: 37%; }
.fbst-tax td { white-space: nowrap; }
.fbst-totals { margin-top: 2mm; }
.fbst-totals td { font-size: 8.5pt; padding: 0.7mm 0; text-align: right; }
.fbst-summary-label { width: 73%; padding-right: 4mm !important; color: <?php echo esc_html($colors['soft_text']); ?>; }
.fbst-grand td { border-top: 0.3mm solid #222222; font-size: 11pt; font-weight: 700; padding-top: 2mm; }
.fbst-footer { margin-top: 4mm; padding-top: 3mm; border-top: 0.2mm solid <?php echo esc_html($colors['footer_rule']); ?>; color: <?php echo esc_html($colors['muted_text']); ?>; font-size: 7pt; white-space: nowrap; }
.fbst-non-fiscal-notice { display: inline; color: #b42318; font-size: 7pt; font-weight: 400; text-transform: none; white-space: nowrap; }
.fbst-watermark { position: absolute; top: 155mm; left: 8mm; width: 170mm; text-align: center; color: <?php echo esc_html($colors['watermark']); ?>; font-size: 48pt; font-weight: 700; transform: rotate(-18deg); z-index: -1; }
</style>
</head>
<body>
<div class="fbst-document" data-fb-template="minimal-free-sales-tax-v1">
<?php if ($visual['watermark_text'] !== ''): ?><div class="fbst-watermark"><?php echo esc_html($visual['watermark_text']); ?></div><?php endif; ?>
<div class="fbst-brand"><?php echo esc_html($visual['brand_text']); ?></div>
<div class="fbst-header">
    <div class="fbst-title"><?php echo esc_html($payload['_fb_document_label']); ?></div>
    <div class="fbst-meta"><?php echo esc_html($payload['_fb_document_reference_label']); ?>: <strong><?php echo esc_html($payload['_fb_document_number']); ?></strong></div>
    <div class="fbst-meta"><?php echo esc_html($labels['document.date']); ?>: <strong><?php echo esc_html($payload['_fb_document_date_display']); ?></strong></div>
</div>
<table class="fbst-parties"><tr>
<?php foreach (['seller' => 'party.issuer', 'buyer' => 'party.customer'] as $party => $title): ?>
    <td class="fbst-party">
        <div class="fbst-party-title"><?php echo esc_html($labels[$title]); ?></div>
        <?php if (!empty($payload[$party]['name'])): ?><div class="fbst-party-name"><?php echo esc_html($payload[$party]['name']); ?></div><?php endif; ?>
        <?php foreach ($payload['_fb_party_rows'][$party] as $row): ?>
        <div class="fbst-party-row"><?php if ($row['label'] !== ''): ?><?php echo esc_html($row['label']); ?>: <?php endif; ?><strong><?php echo esc_html($row['value']); ?></strong></div>
        <?php endforeach; ?>
    </td>
<?php endforeach; ?>
</tr></table>
<table class="fbst-lines">
    <thead><tr>
        <th class="fbst-desc"><?php echo esc_html($labels['item.description']); ?></th>
        <th class="fbst-qty"><?php echo esc_html($labels['item.quantity']); ?></th>
        <th class="fbst-price"><?php echo esc_html($labels['item.unit_price']); ?></th>
        <th class="fbst-total"><?php echo esc_html($labels['common.total']); ?></th>
    </tr></thead>
    <tbody>
    <?php foreach ($payload['_fb_render_items'] as $item): ?>
    <tr>
        <td class="fbst-desc"><div class="fbst-name"><?php echo esc_html($item['_fb_display_name']); ?></div></td>
        <td class="fbst-qty"><?php echo esc_html($item['_fb_quantity_display']); ?></td>
        <td class="fbst-price"><?php echo esc_html($item['_fb_unit_price_display']); ?></td>
        <td class="fbst-total"><?php echo esc_html($item['_fb_line_total_display']); ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<div aria-hidden="true" style="height: <?php echo esc_attr(number_format($footer_reserve_mm, 3, '.', '')); ?>mm;"></div>
<div class="fbst-closing">
<table><tr><td class="fbst-summary-space"></td><td class="fbst-summary-main">
    <?php if ($payload['_fb_tax_rows']): ?>
    <table class="fbst-tax">
        <thead><tr><th><?php echo esc_html($labels['tax.sales_tax.rate']); ?></th><th><?php echo esc_html($labels['tax.sales_tax.taxable_subtotal']); ?></th><th><?php echo esc_html($labels['tax.sales_tax.amount']); ?></th></tr></thead>
        <tbody>
        <?php foreach ($payload['_fb_tax_rows'] as $tax): ?>
        <tr><td><?php echo esc_html($tax['rate_text'] !== '' ? $tax['rate_text'] : $tax['label']); ?></td><td><?php echo esc_html($tax['base_text']); ?></td><td><?php echo esc_html($tax['amount_text']); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
    <table class="fbst-totals">
        <?php foreach ($payload['_fb_summary_rows'] as $row): ?>
        <tr data-fb-total="<?php echo esc_attr($row['key']); ?>"><td class="fbst-summary-label"><?php echo esc_html($row['label']); ?></td><td><?php echo esc_html($row['value']); ?></td></tr>
        <?php endforeach; ?>
        <tr class="fbst-grand"><td class="fbst-summary-label"><?php echo esc_html($payload['_fb_document_grand_total_label']); ?></td><td><?php echo esc_html($payload['_fb_grand_total_display']); ?></td></tr>
    </table>
</td></tr></table>
<div class="fbst-footer"><?php echo esc_html($payload['_fb_document_footer_text']); ?> <span class="fbst-non-fiscal-notice">· <?php echo esc_html($payload['_fb_document_non_fiscal_notice']); ?></span></div>
</div>
</div>
</body>
</html>
