<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Common boundary: availability is never a purchased right. No module autoload. */
final class FB_Module_Access
{
    public const BILLING_CAPABILITIES = [
        'document.normal_invoice', 'document.normal_recapitulativa', 'document.rectificativa',
        'pdf.regenerate_single', 'pdf.manual_resend_email', 'pdf.invoice_filters',
        'pdf.global_listing', 'pdf.bulk_regenerate', 'pdf.retry_failed', 'pdf.zip_selected',
        'pdf.zip_filtered', 'pdf.manifest_csv', 'pdf.logs_visible', 'pdf.logs_export',
        'pdf.version_download', 'pdf.version_restore',
    ];

    public static function billing_ready(): bool
    {
        return class_exists(FB_Billing_Module::class, false) && FB_Billing_Module::ready();
    }

    public static function billing(string $capability): bool
    {
        return self::billing_ready() && FB_Billing_Module::allows($capability);
    }

    public static function billing_capability(string $capability): bool
    {
        return in_array($capability, self::BILLING_CAPABILITIES, true);
    }
}
