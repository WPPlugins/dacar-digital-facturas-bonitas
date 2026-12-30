<?php
/**
 * Cache durable y estado de sincronizacion del entitlement.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Entitlement_Store
{
    public const OPTION_CACHE = 'dacar_fb_entitlement_cache_v2';
    public const OPTION_STATE = 'dacar_fb_entitlement_sync_state_v2';
    public const LEGACY_OPTION_CACHE = 'fb_entitlement_cache_v1';
    private const OPTION_LOCK = 'dacar_fb_entitlement_refresh_lock_v2';
    public const CRON_HOOK = 'dacar_fb_entitlement_refresh_event';
    private const REFRESH_INTERVAL = 43200;
    private const LOCK_TTL = 120;

    public static function save(array $envelope, array $expected = []): bool
    {
        $expected = $expected !== [] ? $expected : self::expected_identity();
        $verified = class_exists(FB_Entitlement_Verifier::class)
            ? FB_Entitlement_Verifier::verify($envelope, $expected)
            : ['ok' => false];
        if (empty($verified['ok'])) {
            return false;
        }
        $entitlement = $verified['entitlement'];
        $saved = (bool) update_option(self::OPTION_CACHE, $envelope, false);
        update_option(self::OPTION_STATE, [
            'premium_seen' => true,
            'last_attempt_at' => time(),
            'last_success_at' => time(),
            'last_error_code' => '',
        ], false);
        delete_option(self::LEGACY_OPTION_CACHE);
        self::schedule_next($entitlement);
        return $saved || get_option(self::OPTION_CACHE, []) === $envelope;
    }

    public static function save_error(string $code, string $message = ''): void
    {
        $state = self::state();
        $state['last_attempt_at'] = time();
        $state['last_error_code'] = function_exists('sanitize_key') ? sanitize_key($code) : $code;
        $state['premium_seen'] = !empty($state['premium_seen']) || FB_Connection_Credentials_Store::has_credentials();
        update_option(self::OPTION_STATE, $state, false);
        self::schedule_next(self::cached(), 900);
    }

    public static function clear(): void
    {
        delete_option(self::OPTION_CACHE);
        delete_option(self::LEGACY_OPTION_CACHE);
        delete_option(self::OPTION_STATE);
        delete_option(self::OPTION_LOCK);
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::CRON_HOOK);
        }
    }

    public static function cached(): array
    {
        if (!class_exists(FB_Connection_Credentials_Store::class) || !FB_Connection_Credentials_Store::has_credentials()) {
            return [];
        }
        $verified = self::verify_envelope(self::raw_envelope());
        return !empty($verified['ok']) && is_array($verified['entitlement']) ? $verified['entitlement'] : [];
    }

    public static function verified_envelope(): array
    {
        $envelope = self::raw_envelope();
        $verified = self::verify_envelope($envelope);
        return !empty($verified['ok']) ? $envelope : [];
    }

    public static function restore_verified(array $envelope): bool
    {
        return self::save($envelope);
    }

    public static function state(): array
    {
        $value = get_option(self::OPTION_STATE, []);
        return is_array($value) ? $value : [];
    }

    public static function premium_seen(): bool
    {
        return !empty(self::state()['premium_seen']);
    }

    public static function due(): bool
    {
        $state = self::state();
        $last = (int) ($state['last_attempt_at'] ?? 0);
        $cached = self::cached();
        $expires = isset($cached['entitlement_expires_at']) ? strtotime((string) $cached['entitlement_expires_at']) : false;
        $now = time();
        if (self::short_authority($cached)) {
            return $last <= $now - 10 && $expires !== false && $expires <= $now + 30;
        }
        return $last < $now - self::REFRESH_INTERVAL ||
            ($expires !== false && $expires <= $now + 1800);
    }

    public static function acquire_lock(): bool
    {
        $now = time();
        if (add_option(self::OPTION_LOCK, $now, '', false)) {
            return true;
        }
        $held = (int) get_option(self::OPTION_LOCK, 0);
        if ($held > 0 && $held < $now - self::LOCK_TTL) {
            delete_option(self::OPTION_LOCK);
            return add_option(self::OPTION_LOCK, $now, '', false);
        }
        return false;
    }

    public static function release_lock(): void
    {
        delete_option(self::OPTION_LOCK);
    }

    public static function schedule_next(array $entitlement = [], int $delay = self::REFRESH_INTERVAL): void
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_single_event')) {
            return;
        }
        $now = time();
        $shortAuthority = self::short_authority($entitlement);
        $target = $now + max(300, $delay);
        if (!empty($entitlement['entitlement_expires_at'])) {
            $expires = strtotime((string) $entitlement['entitlement_expires_at']);
            if ($expires !== false && (!$shortAuthority || $delay === self::REFRESH_INTERVAL)) {
                $target = min($target, $shortAuthority
                    ? max($now + 10, $expires - 30)
                    : max($now + 300, $expires - 1800));
            }
        }
        $existing = wp_next_scheduled(self::CRON_HOOK);
        if ($existing && $existing <= $target + ($shortAuthority ? 0 : 60)) {
            return;
        }
        if ($existing && function_exists('wp_unschedule_event')) {
            wp_unschedule_event($existing, self::CRON_HOOK);
        }
        wp_schedule_single_event($target, self::CRON_HOOK);
    }

    private static function short_authority(array $entitlement): bool
    {
        $ttl = (int) ($entitlement['cache']['ttl_seconds'] ?? -1);
        return $ttl >= 0 && $ttl <= 300 && (int) ($entitlement['cache']['offline_grace_seconds'] ?? -1) === 0;
    }

    private static function raw_envelope(): array
    {
        $value = get_option(self::OPTION_CACHE, []);
        return is_array($value) ? $value : [];
    }

    private static function verify_envelope(array $envelope): array
    {
        if ($envelope === [] || !class_exists(FB_Entitlement_Verifier::class)) {
            return ['ok' => false];
        }
        return FB_Entitlement_Verifier::verify($envelope, self::expected_identity());
    }

    private static function expected_identity(): array
    {
        if (!class_exists(FB_Connection_Credentials_Store::class)) {
            return [];
        }
        return [
            'license_id' => FB_Connection_Credentials_Store::license_id(),
            'installation_id' => FB_Connection_Credentials_Store::installation_id(),
            'site_id' => FB_Connection_Credentials_Store::site_id(),
            'domain' => FB_Connection_Credentials_Store::current_domain(),
            'environment' => FB_Connection_Credentials_Store::current_environment(),
        ];
    }
}
