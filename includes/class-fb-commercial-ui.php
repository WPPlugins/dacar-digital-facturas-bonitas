<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Read-only presentation of verified authority; never a spending decision. */
final class FB_Commercial_UI
{
    public static function refresh(): void
    {
        static $attempted = false;
        if ($attempted || !current_user_can('manage_options')) { return; }
        $attempted = true;
        if (!class_exists(FB_Connection_Credentials_Store::class)
            || !FB_Connection_Credentials_Store::has_credentials()
            || !class_exists(FB_Entitlement_Store::class)) { return; }
        // Existing transport lock serializes requests; no refresh loop on errors.
        $state = FB_Entitlement_Store::state();
        if ((int) ($state['last_attempt_at'] ?? 0) <= time() - 60) {
            FB_Entitlement_Provider::refresh(true);
        }
    }

    public static function snapshot(): array
    {
        $state = FB_Entitlement_Provider::connection_state();
        $e = FB_Entitlement_Provider::effective_entitlement();
        $new = ($e['effective']['source'] ?? '') === 'free_visual_license_v1';
        $billing = $state === 'free' ? 'free' : 'unavailable';
        if ($state === 'active' || $state === 'grace') {
            $candidate = $e['effective']['billing_level'] ?? '';
            if (in_array($candidate, ['free', 'basic', 'pro'], true)) { $billing = $candidate; }
        }
        $observation = FB_Entitlement_Provider::render_consumption();
        $sync = FB_Entitlement_Store::state();
        $balance = null;
        $c = $observation['balance'] ?? [];
        // A verified snapshot may belong to yesterday's month. Do not spend or
        // display it as today's allowance, even while its signature is valid.
        if ($state === 'active' && $new && ($observation['status'] ?? '') === 'observed'
            && empty($sync['last_error_code'])
            && strtotime((string) ($c['period_start'] ?? '')) <= time()
            && strtotime((string) ($c['period_end'] ?? '')) > time()) {
            $balance = $c;
        }
        return ['connection' => $state, 'new_model' => $new, 'billing' => $billing,
            'balance' => $balance, 'observed_at' => $e['entitlement_issued_at'] ?? '',
            'visual' => $state === 'active' && $new,
            'final_enabled' => $state === 'active' && ($e['capabilities']['render.cloud_enabled'] ?? false) === true];
    }

    public static function numbering_notice(): string
    {
        if (!FB_Numbering_Series_Store::has_transfer_intent()) {
            return '';
        }
        if (FB_Entitlement_Provider::connection_state() === 'active'
            && empty(FB_Entitlement_Store::state()['last_error_code'])) {
            return _x('This store uses DACAR Digital for numbering, including for new Minimal PDFs. Minimal PDFs do not use renders.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        }
        return _x('This store uses DACAR Digital for numbering. Restore the connection before issuing new documents. You can still download PDFs already stored on this site.', 'plugin interface', 'dacar-digital-facturas-bonitas');
    }

    public static function date_utc($value): string
    {
        if (!is_string($value) || $value === '') { return '—'; }
        $ts = strtotime($value);
        return $ts === false ? '—' : gmdate('Y-m-d H:i', $ts) . ' UTC';
    }

    public static function render(): void
    {
        if (!current_user_can('manage_options')) { return; }
        self::refresh();
        $commercial = self::snapshot();
        include DACAR_FACTURAS_BONITAS_PATH . 'admin/views/partials/commercial-status.php';
    }

    public static function regeneration_notice(): string
    {
        return _x('A new cloud PDF uses one render when completed. Downloads and recovery of the same operation use no additional renders. The saved document design is preserved.', 'plugin interface', 'dacar-digital-facturas-bonitas');
    }
}
