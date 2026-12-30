<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Own, non-autoloaded operations. Expiring proofs remain disposable cache. */
final class FB_Onboarding_Store
{
    private const PREFIX = 'dacar_fb_onboarding_v2_';
    public static function read(string $state): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $state)) { return null; }
        $record = get_option(self::PREFIX . hash('sha256', $state), null);
        if (!is_array($record)) { return null; }
        if (isset($record['link_sealed'])) {
            $link = self::open($record['link_sealed']);
            if ($link === null) { return null; }
            $record['link'] = $link; unset($record['link_sealed']);
        }
        return $record;
    }
    public static function save(string $state, array $record): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $state)) { return false; }
        if (isset($record['link'])) { $record['link_sealed'] = self::seal($record['link']); unset($record['link']); }
        $key = self::PREFIX . hash('sha256', $state);
        return update_option($key, $record, false) || get_option($key, null) === $record;
    }
    public static function seal(array $record): string
    {
        $iv = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($iv . sodium_crypto_secretbox(wp_json_encode($record), $iv, hash('sha256', wp_salt('auth') . '|fb-return-v2', true)));
    }
    public static function open(string $sealed): ?array
    {
        $raw = base64_decode($sealed, true);
        if (!is_string($raw) || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) { return null; }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), hash('sha256', wp_salt('auth') . '|fb-return-v2', true));
        $data = is_string($plain) ? json_decode($plain, true) : null;
        return is_array($data) ? $data : null;
    }
    public static function cleanup(): void
    {
        global $wpdb;
        // A bounded rotating sweep avoids unbounded work on an admin request.
        $cursor = (string) get_option('dacar_fb_onboarding_cleanup_cursor', '');
        $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name>%s ORDER BY option_name LIMIT 25", $wpdb->esc_like(self::PREFIX) . '%', $cursor));
        foreach ($names ?: [] as $name) {
            $row = get_option($name, []);
            if (($row['expires'] ?? 0) + 7 * DAY_IN_SECONDS <= time()) { delete_option($name); }
            elseif (($row['expires'] ?? 0) <= time() && ($row['status'] ?? '') !== 'expired') {
                update_option($name, ['status' => 'expired', 'expires' => $row['expires'], 'actor' => $row['actor'] ?? 0], false);
            }
        }
        update_option('dacar_fb_onboarding_cleanup_cursor', count($names ?: []) === 25 ? end($names) : '', false);
    }
}
