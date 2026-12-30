<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Editor-only visual changes. The document renderer never reads this option.
 */
final class FB_Bonitas_Visual_Draft
{
    public const OPTION_KEY = 'dacar_fb_bonitas_visual_draft';

    public static function read(): array
    {
        $value = function_exists('get_option') ? get_option(self::OPTION_KEY, []) : [];
        if (!is_array($value) || (int) ($value['schema_version'] ?? 0) !== 1 || !is_array($value['visual'] ?? null)) {
            return [];
        }
        $visual = array_intersect_key($value['visual'], array_flip(FB_Settings::visual_keys()));
        if ($visual === []) {
            return [];
        }
        $base = is_string($value['base_config_hash'] ?? null) ? $value['base_config_hash'] : '';
        return [
            'schema_version' => 1,
            'visual' => $visual,
            'base_config_hash' => preg_match('/^sha256:[a-f0-9]{64}$/', $base) ? $base : '',
            'fingerprint' => is_string($value['fingerprint'] ?? null) ? $value['fingerprint'] : '',
            'origin' => ($value['origin'] ?? '') === 'legacy_ambiguous' ? 'legacy_ambiguous' : 'editor',
        ];
    }

    public static function overlay(array $active, array $draft): array
    {
        $visual = is_array($draft['visual'] ?? null) ? $draft['visual'] : [];
        return array_replace($active, array_intersect_key($visual, array_flip(FB_Settings::visual_keys())));
    }

    public static function save(array $settings, string $base_hash, string $origin = 'editor'): bool
    {
        if ($base_hash !== '' && !preg_match('/^sha256:[a-f0-9]{64}$/', $base_hash)) {
            return false;
        }
        $visual = array_intersect_key($settings, array_flip(FB_Settings::visual_keys()));
        if ($visual === []) {
            return false;
        }
        $fingerprint = FB_Bonitas_Visual_Sync_State::fingerprint($settings);
        if ($fingerprint === '') {
            return false;
        }
        $record = [
            'schema_version' => 1,
            'visual' => $visual,
            'base_config_hash' => $base_hash,
            'fingerprint' => $fingerprint,
            'origin' => $origin === 'legacy_ambiguous' ? 'legacy_ambiguous' : 'editor',
            'saved_at' => function_exists('current_time') ? current_time('c', true) : gmdate('c'),
        ];
        if (!function_exists('update_option')) {
            return false;
        }
        update_option(self::OPTION_KEY, $record, false);
        $saved = self::read();
        return ($saved['fingerprint'] ?? '') === $fingerprint
            && ($saved['base_config_hash'] ?? '') === $base_hash;
    }

    public static function clear_if_fingerprint(string $fingerprint): bool
    {
        $draft = self::read();
        if ($draft === []) {
            return true;
        }
        if ($fingerprint === '' || !hash_equals((string) $draft['fingerprint'], $fingerprint)) {
            return false;
        }
        if (!function_exists('delete_option')) {
            return false;
        }
        delete_option(self::OPTION_KEY);
        return self::read() === [];
    }
}
