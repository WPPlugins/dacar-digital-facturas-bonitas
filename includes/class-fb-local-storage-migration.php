<?php
/**
 * One-time migration for local WordPress storage identities.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Local_Storage_Migration
{
    public const TARGET_VERSION = 1;
    public const MARKER_OPTION = 'dacar_fb_local_storage_migration_version';

    private const OPTIONS = [
        'fb_document_mode_state_v1' => 'dacar_fb_document_mode_state_v1',
        'fb_free_numbering_config_v1' => 'dacar_fb_free_numbering_config_v1',
        'fb_settings' => 'dacar_fb_settings',
    ];

    private const CRON_HOOKS = [
        'fb_retry_invoice_generation' => 'dacar_fb_retry_invoice_generation',
    ];

    public static function run(): bool
    {
        if ((int) get_option(self::MARKER_OPTION, 0) >= self::TARGET_VERSION) {
            return true;
        }

        if (!self::preflight_options() || !self::preflight_cron()) {
            return false;
        }

        if (!self::migrate_options()) {
            return false;
        }

        if (!self::migrate_cron()) {
            return false;
        }

        return self::complete_marker();
    }

    private static function preflight_options(): bool
    {
        foreach (self::OPTIONS as $legacy => $current) {
            $old = self::read_option($legacy);
            $new = self::read_option($current);

            if ($old['exists'] && $new['exists']) {
                if (self::is_settings_pair($legacy, $current)) {
                    $legacy_canonical = self::canonicalize_settings($old['value']);
                    $current_canonical = self::canonicalize_settings($new['value']);
                    if ($legacy_canonical === null || $legacy_canonical !== $current_canonical) {
                        return false;
                    }
                } elseif ($old['value'] !== $new['value']) {
                    return false;
                }
            }

            if (
                $old['exists']
                && $new['exists']
                && !self::autoload_compatible($legacy, $current)
            ) {
                return false;
            }
        }

        return true;
    }

    private static function migrate_options(): bool
    {
        foreach (self::OPTIONS as $legacy => $current) {
            if (!self::migrate_option($legacy, $current)) {
                return false;
            }
        }

        return true;
    }

    private static function migrate_option(string $legacy, string $current): bool
    {
        if (self::is_settings_pair($legacy, $current)) {
            return self::migrate_settings_option($legacy, $current);
        }

        $old = self::read_option($legacy);
        $new = self::read_option($current);

        if (!$old['exists']) {
            return true;
        }

        if ($new['exists'] && $old['value'] !== $new['value']) {
            return false;
        }

        $legacy_autoload = self::is_autoloaded($legacy);

        if (!$new['exists']) {
            $added = add_option($current, $old['value'], '', $legacy_autoload);
            $new = self::read_option($current);

            // A concurrent request may have added the same value first.
            if (!$added && (!$new['exists'] || $new['value'] !== $old['value'])) {
                return false;
            }
        }

        if (!self::ensure_autoload($current, $legacy_autoload)) {
            return false;
        }

        $verified = self::read_option($current);
        if (!$verified['exists'] || $verified['value'] !== $old['value']) {
            return false;
        }

        delete_option($legacy);

        $after = self::read_option($current);
        return $after['exists'] && $after['value'] === $old['value'];
    }

    private static function migrate_settings_option(string $legacy, string $current): bool
    {
        $old = self::read_option($legacy);
        $new = self::read_option($current);

        if (!$old['exists']) {
            return true;
        }

        $legacy_canonical = self::canonicalize_settings($old['value']);
        if ($legacy_canonical === null) {
            return false;
        }

        $target = $legacy_canonical;
        if ($new['exists']) {
            $current_canonical = self::canonicalize_settings($new['value']);
            if ($current_canonical === null || $legacy_canonical !== $current_canonical) {
                return false;
            }
            $target = $current_canonical;
        }

        $legacy_autoload = self::is_autoloaded($legacy);

        if (!$new['exists']) {
            $added = add_option($current, $target, '', $legacy_autoload);
            $new = self::read_option($current);

            // A concurrent request may have created a canonically equivalent value.
            if (!$added) {
                if (!$new['exists']) {
                    return false;
                }
                $concurrent_canonical = self::canonicalize_settings($new['value']);
                if ($concurrent_canonical === null || $concurrent_canonical !== $target) {
                    return false;
                }
            }
        }

        $new = self::read_option($current);
        if (!$new['exists']) {
            return false;
        }

        if ($new['value'] !== $target) {
            update_option($current, $target, $legacy_autoload);
            $new = self::read_option($current);
            if (!$new['exists'] || $new['value'] !== $target) {
                return false;
            }
        }

        if (!self::ensure_autoload($current, $legacy_autoload)) {
            return false;
        }

        $verified = self::read_option($current);
        if (!$verified['exists'] || $verified['value'] !== $target) {
            return false;
        }

        delete_option($legacy);

        $after = self::read_option($current);
        return $after['exists'] && $after['value'] === $target;
    }

    private static function is_settings_pair(string $legacy, string $current): bool
    {
        return $legacy === 'fb_settings' && $current === FB_Settings::OPTION_KEY;
    }

    private static function canonicalize_settings($value): ?array
    {
        if (!class_exists(FB_Settings::class)) {
            return null;
        }

        return FB_Settings::sanitize($value, FB_Settings::get_defaults());
    }

    private static function preflight_cron(): bool
    {
        foreach (self::CRON_HOOKS as $legacy => $current) {
            $old_events = self::cron_events($legacy);
            $new_events = self::cron_events($current);

            foreach ($old_events as $old_event) {
                foreach ($new_events as $new_event) {
                    if (
                        self::same_args($old_event['args'], $new_event['args'])
                        && !self::same_event($old_event, $new_event)
                    ) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    private static function migrate_cron(): bool
    {
        foreach (self::CRON_HOOKS as $legacy => $current) {
            foreach (self::cron_events($legacy) as $event) {
                $existing = self::find_event($current, $event['args']);

                if ($existing !== null && !self::same_event($event, $existing)) {
                    return false;
                }

                if ($existing === null && !self::schedule_event($current, $event)) {
                    $existing = self::find_event($current, $event['args']);
                    if ($existing === null || !self::same_event($event, $existing)) {
                        return false;
                    }
                }

                $verified = self::find_event($current, $event['args']);
                if ($verified === null || !self::same_event($event, $verified)) {
                    return false;
                }

                wp_unschedule_event($event['timestamp'], $legacy, $event['args']);
                if (self::find_exact_event($legacy, $event) !== null) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function schedule_event(string $hook, array $event): bool
    {
        if ($event['schedule'] === '') {
            $result = wp_schedule_single_event($event['timestamp'], $hook, $event['args']);
        } else {
            if (!function_exists('wp_schedule_event')) {
                return false;
            }
            $result = wp_schedule_event(
                $event['timestamp'],
                $event['schedule'],
                $hook,
                $event['args']
            );
        }

        return $result !== false && !(function_exists('is_wp_error') && is_wp_error($result));
    }

    private static function cron_events(string $hook): array
    {
        if (!function_exists('_get_cron_array')) {
            return [];
        }

        $cron = _get_cron_array();
        if (!is_array($cron)) {
            return [];
        }

        $events = [];
        foreach ($cron as $timestamp => $hooks) {
            if (!isset($hooks[$hook]) || !is_array($hooks[$hook])) {
                continue;
            }
            foreach ($hooks[$hook] as $details) {
                $events[] = [
                    'timestamp' => (int) $timestamp,
                    'schedule' => isset($details['schedule']) ? (string) $details['schedule'] : '',
                    'args' => isset($details['args']) && is_array($details['args']) ? $details['args'] : [],
                    'interval' => isset($details['interval']) ? (int) $details['interval'] : 0,
                ];
            }
        }

        return $events;
    }

    private static function find_event(string $hook, array $args): ?array
    {
        foreach (self::cron_events($hook) as $event) {
            if (self::same_args($event['args'], $args)) {
                return $event;
            }
        }

        return null;
    }

    private static function find_exact_event(string $hook, array $expected): ?array
    {
        foreach (self::cron_events($hook) as $event) {
            if (self::same_event($event, $expected)) {
                return $event;
            }
        }

        return null;
    }

    private static function same_event(array $left, array $right): bool
    {
        return $left['timestamp'] === $right['timestamp']
            && $left['schedule'] === $right['schedule']
            && $left['interval'] === $right['interval']
            && self::same_args($left['args'], $right['args']);
    }

    private static function same_args(array $left, array $right): bool
    {
        return serialize($left) === serialize($right);
    }

    private static function complete_marker(): bool
    {
        $state = self::read_option(self::MARKER_OPTION);
        if ($state['exists'] && (int) $state['value'] >= self::TARGET_VERSION) {
            return true;
        }

        if ($state['exists']) {
            update_option(self::MARKER_OPTION, self::TARGET_VERSION, false);
        } else {
            add_option(self::MARKER_OPTION, self::TARGET_VERSION, '', false);
        }

        return (int) get_option(self::MARKER_OPTION, 0) >= self::TARGET_VERSION
            && !self::is_autoloaded(self::MARKER_OPTION);
    }

    private static function read_option(string $name): array
    {
        $missing = new \stdClass();
        $value = get_option($name, $missing);

        return [
            'exists' => $value !== $missing,
            'value' => $value,
        ];
    }

    private static function autoload_compatible(string $legacy, string $current): bool
    {
        $old = self::read_option($legacy);
        $new = self::read_option($current);
        if (!$old['exists'] || !$new['exists']) {
            return true;
        }

        return self::is_autoloaded($legacy) === self::is_autoloaded($current)
            || function_exists('wp_set_option_autoload');
    }

    private static function ensure_autoload(string $name, bool $autoload): bool
    {
        if (self::is_autoloaded($name) === $autoload) {
            return true;
        }

        if (!function_exists('wp_set_option_autoload')) {
            return false;
        }

        return wp_set_option_autoload($name, $autoload);
    }

    private static function is_autoloaded(string $name): bool
    {
        if (!function_exists('wp_load_alloptions')) {
            return false;
        }

        $alloptions = wp_load_alloptions();
        return is_array($alloptions) && array_key_exists($name, $alloptions);
    }
}
