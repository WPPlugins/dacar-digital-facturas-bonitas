<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Silent owner-aware gate for fiscal, document-mode and visual remote state. */
final class FB_Document_State_Coordinator
{
    public const OPTION = 'dacar_fb_document_state_coordination_v1';
    public const LOCK_OPTION = 'dacar_fb_document_state_coordination_lock_v1';
    private const READY_TTL = 300;
    private const RETRY_BACKOFF = 60;
    private const LOCK_TTL = 60;

    public static function init(): void
    {
        if (function_exists('add_action')) {
            add_action('admin_init', [__CLASS__, 'bootstrap'], 1);
        }
    }

    public static function bootstrap(): void
    {
        if (!class_exists(FB_Connection_Credentials_Store::class)
            || !FB_Connection_Credentials_Store::has_credentials()) {
            return;
        }
        if (class_exists(FB_Document_Mode_State::class)
            && FB_Document_Mode_State::authority() !== 'premium') {
            return;
        }
        if (class_exists(FB_Reconnect_Store::class) && FB_Reconnect_Store::has()) {
            if (class_exists(FB_Reconnect_Lifecycle::class)) {
                FB_Reconnect_Lifecycle::resume();
            }
            return;
        }
        self::ensure_ready(false);
    }

    public static function ensure_ready(bool $force = false, bool $with_lock = true): array
    {
        if (!class_exists(FB_Connection_Credentials_Store::class)
            || !FB_Connection_Credentials_Store::has_credentials()
            || !class_exists(FB_Owner_Context::class)) {
            return self::error('fb_document_state_credentials_missing');
        }
        // Pending local setup is not a transport failure. Do not start a retry backoff.
        if (class_exists(FB_Settings::class) && !FB_Settings::issuer_ready()) {
            return self::error('fb_issuer_incomplete');
        }
        $owner = FB_Owner_Context::fingerprint();
        if ($owner === '') {
            return self::error('fb_document_state_owner_unavailable');
        }
        $state = self::state();
        $updated = isset($state['updated_at']) ? strtotime((string) $state['updated_at']) : false;
        if (!$force
            && ($state['status'] ?? '') === 'ready'
            && ($state['numbering_contract'] ?? 0) === 1
            && FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')
            && $updated !== false
            && $updated >= time() - self::READY_TTL
            && self::derived_states_ready()) {
            return ['ok' => true, 'status' => 'ready'];
        }
        if (!$force
            && ($state['status'] ?? '') === 'unavailable'
            && FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')
            && $updated !== false
            && $updated >= time() - self::RETRY_BACKOFF
            && !self::visual_rejection_resolved($state)) {
            return self::error((string) ($state['last_error_code'] ?? 'fb_document_state_unavailable'));
        }

        $locked = false;
        if ($with_lock) {
            $locked = self::acquire_lock();
            if (!$locked) {
                return self::error('fb_document_state_busy');
            }
        }
        try {
            $settings = class_exists(FB_Settings::class) ? FB_Settings::get() : [];
            if (!is_array($settings) || $settings === []) {
                return self::remember_error('fb_document_state_settings_unavailable', $owner);
            }

            if (!class_exists(FB_Billing_Settings_Sync::class)) {
                return self::remember_error('fb_billing_settings_builder_unavailable', $owner);
            }
            $allow_adoption = $force
                || !FB_Owner_Context::matches($state['owner_fingerprint'] ?? '')
                || empty($state['adoption_exhausted']);
            $billing = FB_Billing_Settings_Sync::refresh_for_current_owner($settings, $allow_adoption);
            if (empty($billing['ok'])) {
                $billing_code = (string) ($billing['error_code'] ?? 'fb_billing_settings_sync_failed');
                return self::remember_error(
                    $billing_code,
                    $owner,
                    $billing_code === 'fb_reconnect_state_lineage_not_found'
                        || (($billing['status'] ?? '') === 'remote_missing' && !$allow_adoption)
                );
            }

            if (!class_exists(FB_Document_Mode_State::class)) {
                return self::remember_error('fb_document_mode_unavailable', $owner);
            }
            $mode = ($force || FB_Document_Mode_State::should_refresh())
                ? FB_Document_Mode_State::refresh()
                : FB_Document_Mode_State::effective();
            if (empty($mode['ok'])) {
                return self::remember_error((string) ($mode['error_code'] ?? 'fb_document_mode_unavailable'), $owner);
            }

            $projection = $mode['projection'] ?? $mode['data'] ?? [];
            $transfer = FB_Numbering_Transfer::sync($settings, $projection);
            if (empty($transfer['ok'])) {
                return self::remember_error((string) $transfer['error_code'], $owner);
            }

            if (class_exists(FB_Bonitas_Visual_Sync_State::class)) {
                $visual = FB_Bonitas_Visual_Sync_State::reconcile_owner($settings);
                if (empty($visual['ok'])) {
                    return self::remember_error((string) ($visual['error_code'] ?? 'fb_visual_unavailable'), $owner);
                }
            }

            self::write_state([
                'status' => 'ready',
                'numbering_contract' => 1,
                'owner_fingerprint' => $owner,
                'last_error_code' => '',
                'adoption_exhausted' => false,
                'updated_at' => gmdate('c'),
            ]);
            return ['ok' => true, 'status' => 'ready'];
        } finally {
            if ($locked) {
                self::release_lock();
            }
        }
    }

    public static function state(): array
    {
        $state = function_exists('get_option') ? get_option(self::OPTION, []) : [];
        return is_array($state) ? $state : [];
    }

    private static function remember_error(string $code, string $owner, bool $adoption_exhausted = false): array
    {
        self::write_state([
            'status' => 'unavailable',
            'owner_fingerprint' => $owner,
            'last_error_code' => sanitize_key($code),
            'adoption_exhausted' => $adoption_exhausted,
            'updated_at' => gmdate('c'),
        ]);
        return self::error($code);
    }

    private static function write_state(array $state): void
    {
        if (function_exists('update_option')) {
            update_option(self::OPTION, $state, false);
        }
    }

    private static function derived_states_ready(): bool
    {
        $billing = class_exists(FB_Billing_Settings_Sync::class)
            ? FB_Billing_Settings_Sync::state()
            : [];
        $mode = class_exists(FB_Document_Mode_State::class)
            ? FB_Document_Mode_State::state()
            : [];
        // A cached sync for the same owner may still describe a previous issuer.
        $current = FB_Billing_Settings_Payload::build();
        if (empty($current['ok'])
            || $current['local_config_hash'] !== ($billing['remote_config_hash'] ?? '')
            || ($billing['status'] ?? '') !== 'synced'
            || !FB_Owner_Context::matches($billing['owner_fingerprint'] ?? '')
            || ($mode['status'] ?? '') !== 'confirmed'
            || !FB_Owner_Context::matches($mode['owner_fingerprint'] ?? '')) {
            return false;
        }
        if (class_exists(FB_Bonitas_Visual_Sync_State::class)) {
            $visual = FB_Bonitas_Visual_Sync_State::read();
            return ($visual['sync_status'] ?? '') === 'synced'
                && FB_Owner_Context::matches($visual['owner_fingerprint'] ?? '');
        }
        return true;
    }

    /** Recheck a rejected visual state after a confirmed save, without admitting directly. */
    private static function visual_rejection_resolved(array $state): bool
    {
        if (($state['last_error_code'] ?? '') !== 'fb_visual_local_dirty'
            || !self::derived_states_ready()
            || !class_exists(FB_Settings::class)
            || !class_exists(FB_Bonitas_Visual_Sync_State::class)
            || (class_exists(FB_Bonitas_Visual_Draft::class) && FB_Bonitas_Visual_Draft::read() !== [])) {
            return false;
        }
        $visual = FB_Bonitas_Visual_Sync_State::read();
        if ($visual['last_synced_config_hash'] === ''
            || $visual['last_synced_visual_config_ref'] === ''
            || $visual['last_synced_draft_fingerprint'] === '') {
            return false;
        }
        $fingerprint = FB_Bonitas_Visual_Sync_State::fingerprint(FB_Settings::get());
        return $fingerprint !== ''
            && hash_equals($visual['last_synced_draft_fingerprint'], $fingerprint);
    }

    private static function acquire_lock(): bool
    {
        if (!function_exists('add_option')) {
            return false;
        }
        $now = time();
        if (add_option(self::LOCK_OPTION, $now, '', false)) {
            return true;
        }
        $held = (int) get_option(self::LOCK_OPTION, 0);
        if ($held > 0 && $held < $now - self::LOCK_TTL) {
            delete_option(self::LOCK_OPTION);
            return add_option(self::LOCK_OPTION, $now, '', false);
        }
        return false;
    }

    private static function release_lock(): void
    {
        if (function_exists('delete_option')) {
            delete_option(self::LOCK_OPTION);
        }
    }

    private static function error(string $code): array
    {
        return ['ok' => false, 'error_code' => sanitize_key($code)];
    }
}
