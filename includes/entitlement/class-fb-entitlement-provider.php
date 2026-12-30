<?php
/**
 * Entitlement/cache provider facade for premium capability gating.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Entitlement_Provider
{
    private const BLOCKING_STATUSES = ['suspended', 'quarantined', 'revoked'];
    private const ECONOMIC_FREE_STATUSES = ['past_due', 'cancelled', 'expired'];

    public static function effective_entitlement(): array
    {
        $entitlement = self::raw_entitlement();
        if (!self::is_well_formed_entitlement($entitlement)) {
            return [];
        }
        $state = self::connection_state_for($entitlement);
        return self::apply_connection_state($entitlement, $state);
    }

    private static function apply_connection_state(array $entitlement, string $state): array
    {
        if (in_array($state, ['blocked', 'degraded', 'free'], true)) {
            $entitlement['capabilities'] = [];
            $entitlement['connection_state'] = $state;
            return $entitlement;
        }
        if ($state === 'grace') {
            $entitlement = self::without_cloud_render($entitlement);
        }
        $entitlement['connection_state'] = $state;
        return $entitlement;
    }

    public static function capabilities(): array
    {
        $entitlement = self::effective_entitlement();
        return isset($entitlement['capabilities']) && is_array($entitlement['capabilities'])
            ? $entitlement['capabilities']
            : [];
    }

    /**
     * Resolves transport only. Document type remains FB_Document_Policy's job.
     */
    public static function document_lane(): array
    {
        $state = self::connection_state();
        if ($state === 'free') {
            return ['lane' => 'local_free', 'reason' => 'free_local'];
        }
        if ($state !== 'active') {
            return [
                'lane' => 'blocked',
                'reason' => $state === 'grace' ? 'offline_grace' : 'premium_authority_unavailable',
            ];
        }

        $entitlement = self::effective_entitlement();
        if (!self::is_well_formed_entitlement($entitlement)) {
            return ['lane' => 'blocked', 'reason' => 'premium_authority_unavailable'];
        }

        if (($entitlement['effective']['source'] ?? '') === 'free_visual_license_v1' && ($entitlement['entitlement_version'] ?? '') !== 'fb-free-visual-v2') {
            return ['lane' => 'blocked', 'reason' => 'fb_cloud_integration_pending'];
        }

        $status = self::license_status($entitlement);
        if ($status !== 'active') {
            return ['lane' => 'blocked', 'reason' => 'premium_authority_unavailable'];
        }

        $capabilities = $entitlement['capabilities'];
        if (($capabilities['render.cloud_enabled'] ?? null) !== true) {
            return ['lane' => 'blocked', 'reason' => 'premium_cloud_disabled'];
        }

        return ['lane' => 'remote_premium', 'reason' => 'premium_cloud_enabled'];
    }

    /** Signed observation; the server still authorizes every reservation. */
    public static function render_consumption(): array
    {
        $e = self::effective_entitlement();
        if (($e['entitlement_version'] ?? '') !== 'fb-free-visual-v2') { return ['status' => 'unavailable']; }
        $c = $e['render']['consumption'] ?? null;
        if (!self::valid_render_consumption($c)) { return ['status' => 'unavailable']; }
        return ['status' => 'observed', 'available' => $c['included_remaining'] + $c['bonus_remaining'], 'balance' => $c];
    }

    public static function valid_render_consumption($c): bool
    {
        if (!is_array($c) || ($c['model'] ?? '') !== 'fb-account-v1') { return false; }
        foreach (['included_remaining', 'included_reserved', 'bonus_remaining', 'reserved', 'consumed'] as $key) {
            if (!isset($c[$key]) || !is_int($c[$key]) || $c[$key] < 0) { return false; }
        }
        if ($c['included_remaining'] + $c['included_reserved'] > 10) { return false; }
        $start = strtotime((string) ($c['period_start'] ?? ''));
        $end = strtotime((string) ($c['period_end'] ?? ''));
        return $start !== false && $end !== false && $end > $start;
    }

    public static function connection_state(): string
    {
        $entitlement = self::raw_entitlement();
        if (self::is_well_formed_entitlement($entitlement)) {
            return self::connection_state_for($entitlement);
        }
        if ((class_exists(FB_Entitlement_Store::class) && FB_Entitlement_Store::premium_seen()) ||
            (class_exists(FB_Connection_Credentials_Store::class) && FB_Connection_Credentials_Store::has_credentials())) {
            return 'degraded';
        }
        return 'free';
    }

    /**
     * Returns an allowlisted presentation code. It never returns remote text,
     * identifiers or entitlement material.
     */
    public static function display_connection_status(): array
    {
        $entitlement = self::raw_entitlement();
        if (!self::is_well_formed_entitlement($entitlement)) {
            $state = self::connection_state();
            return $state === 'free'
                ? ['code' => 'free', 'severity' => 'info']
                : ['code' => 'state_unavailable', 'severity' => 'error'];
        }
        return self::display_connection_status_for($entitlement);
    }

    public static function refresh_if_available(): array
    {
        if (class_exists(FB_Connection_Credentials_Store::class) &&
            FB_Connection_Credentials_Store::has_credentials() &&
            class_exists(FB_Entitlement_Store::class) &&
            FB_Entitlement_Store::due()) {
            self::refresh(false);
        }
        return self::effective_entitlement();
    }

    public static function refresh(bool $force = false): array
    {
        if (!class_exists(FB_Connection_Credentials_Store::class) ||
            !FB_Connection_Credentials_Store::has_credentials() ||
            !class_exists(FB_Entitlement_Store::class)) {
            return self::effective_entitlement();
        }
        if (!$force && !FB_Entitlement_Store::due()) {
            return self::effective_entitlement();
        }
        if (!class_exists(FB_Cerebro_Client::class)) {
            FB_Entitlement_Store::save_error('entitlement_client_unavailable');
            return self::effective_entitlement();
        }
        $refresh = FB_Cerebro_Client::fetch_entitlement($force);
        $entitlement = self::effective_entitlement();
        if (!empty($refresh['ok']) && ($entitlement['connection_state'] ?? '') === 'active') {
            FB_Minimal_Recovery::schedule();
        }
        return $entitlement;
    }

    public static function cron_refresh(): void
    {
        self::refresh(true);
    }

    public static function is_well_formed_entitlement(array $entitlement): bool
    {
        if (($entitlement['ok'] ?? false) !== true ||
            empty($entitlement['license']) || !is_array($entitlement['license']) ||
            empty($entitlement['site']) || !is_array($entitlement['site']) ||
            empty($entitlement['entitlement_expires_at']) ||
            empty($entitlement['entitlement_grace_until']) ||
            !isset($entitlement['capabilities']) || !is_array($entitlement['capabilities'])) {
            return false;
        }
        return self::license_status($entitlement) !== '' &&
            strtotime((string) $entitlement['entitlement_expires_at']) !== false &&
            strtotime((string) $entitlement['entitlement_grace_until']) !== false;
    }

    private static function raw_entitlement(): array
    {
        return class_exists(FB_Entitlement_Store::class) ? FB_Entitlement_Store::cached() : [];
    }

    private static function connection_state_for(array $entitlement): string
    {
        $status = self::license_status($entitlement);
        if (in_array($status, self::BLOCKING_STATUSES, true)) {
            return 'blocked';
        }
        if (in_array($status, self::ECONOMIC_FREE_STATUSES, true)) {
            // A verified economic end of Premium returns to this plugin's local Free.
            // Missing/invalid authority and technical failures stay degraded.
            return 'free';
        }
        $expires = strtotime((string) $entitlement['entitlement_expires_at']);
        $grace = strtotime((string) $entitlement['entitlement_grace_until']);
        $now = time();
        if ($status === 'grace') {
            return $grace !== false && $grace >= $now ? 'grace' : 'degraded';
        }
        if ($status !== 'active') {
            return 'degraded';
        }
        if ($expires !== false && $expires >= $now) {
            return 'active';
        }
        if ($grace !== false && $grace >= $now) {
            return 'grace';
        }
        return 'degraded';
    }

    private static function display_connection_status_for(array $entitlement): array
    {
        $status = self::license_status($entitlement);
        $state = self::connection_state_for($entitlement);
        $status_map = [
            'revoked' => ['code' => 'license_revoked', 'severity' => 'error'],
            'suspended' => ['code' => 'license_suspended', 'severity' => 'error'],
            'quarantined' => ['code' => 'license_quarantined', 'severity' => 'warning'],
            'past_due' => ['code' => 'payment_past_due', 'severity' => 'warning'],
            'cancelled' => ['code' => 'license_cancelled', 'severity' => 'error'],
            'expired' => ['code' => 'license_expired', 'severity' => 'error'],
        ];
        if (isset($status_map[$status])) {
            return $status_map[$status];
        }
        if ($state === 'grace') {
            return ['code' => 'premium_grace', 'severity' => 'warning'];
        }
        if ($state !== 'active') {
            return ['code' => 'state_unavailable', 'severity' => 'error'];
        }
        if ($status === 'active') {
            return ['code' => 'premium_connected', 'severity' => 'success'];
        }
        return ['code' => 'state_unavailable', 'severity' => 'error'];
    }

    private static function without_cloud_render(array $entitlement): array
    {
        if (isset($entitlement['capabilities']['render.cloud_enabled'])) {
            $entitlement['capabilities']['render.cloud_enabled'] = false;
        }
        if (isset($entitlement['render']) && is_array($entitlement['render'])) {
            $entitlement['render']['cloud_enabled'] = false;
            $entitlement['render']['cloud_disabled_reason'] = 'offline_grace';
        }
        return $entitlement;
    }

    private static function license_status(array $entitlement): string
    {
        $status = $entitlement['license']['status'] ?? '';
        $status = is_scalar($status) ? strtolower(trim((string) $status)) : '';
        // Interpret previously signed legacy entitlements within their existing validity window.
        if ($status === 'trialing' && ($entitlement['effective']['source'] ?? '') !== 'free_visual_license_v1') {
            return 'active';
        }
        return $status;
    }
}
