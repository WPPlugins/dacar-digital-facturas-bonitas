<?php
/**
 * Verifies the signed Premium entitlement before it becomes local authority.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Entitlement_Verifier
{
    private const SCHEMA = 'fb_entitlement_envelope_v1';
    private const ALG = 'RS256';
    private const MAX_PAYLOAD_BYTES = 262144;
    private const MAX_SIGNATURE_BYTES = 1024;
    private const MAX_CAPABILITIES = 512;
    private const MAX_LIMITS = 256;
    private const JSON_DEPTH = 32;

    public static function verify(array $envelope, array $expected, ?array $keyring = null): array
    {
        $keys = array_keys($envelope);
        sort($keys);
        $required = ['alg', 'kid', 'payload', 'schema', 'signature'];
        if ($keys !== $required) {
            return self::failure('entitlement_envelope_shape_invalid');
        }
        foreach ($required as $key) {
            if (!isset($envelope[$key]) || !is_string($envelope[$key])) {
                return self::failure('entitlement_envelope_type_invalid');
            }
        }
        if ($envelope['schema'] !== self::SCHEMA || $envelope['alg'] !== self::ALG) {
            return self::failure('entitlement_envelope_contract_invalid');
        }
        $kid = trim($envelope['kid']);
        if (!preg_match('/^[A-Za-z0-9._-]{3,96}$/', $kid)) {
            return self::failure('entitlement_kid_invalid');
        }
        $keyring = $keyring === null && class_exists(FB_Entitlement_Public_Keyring::class)
            ? FB_Entitlement_Public_Keyring::all()
            : (is_array($keyring) ? $keyring : []);
        $public_key_pem = $keyring[$kid] ?? '';
        if (!is_string($public_key_pem) || trim($public_key_pem) === '') {
            return self::failure('entitlement_kid_unknown');
        }
        if (!function_exists('openssl_verify') || !function_exists('openssl_pkey_get_public')) {
            return self::failure('entitlement_openssl_unavailable');
        }
        $payload = self::decode_base64url($envelope['payload'], self::MAX_PAYLOAD_BYTES);
        $signature = self::decode_base64url($envelope['signature'], self::MAX_SIGNATURE_BYTES);
        if ($payload === null || $signature === null) {
            return self::failure('entitlement_base64url_invalid');
        }
        $public_key = openssl_pkey_get_public($public_key_pem);
        if ($public_key === false) {
            return self::failure('entitlement_public_key_invalid');
        }
        $details = openssl_pkey_get_details($public_key);
        if (!is_array($details) || ($details['type'] ?? -1) !== OPENSSL_KEYTYPE_RSA || (int) ($details['bits'] ?? 0) < 2048) {
            return self::failure('entitlement_public_key_invalid');
        }
        if (openssl_verify($payload, $signature, $public_key, OPENSSL_ALGO_SHA256) !== 1) {
            return self::failure('entitlement_signature_invalid');
        }
        $entitlement = json_decode($payload, true, self::JSON_DEPTH);
        if (!is_array($entitlement) || json_last_error() !== JSON_ERROR_NONE) {
            return self::failure('entitlement_payload_invalid');
        }
        $signature_block = isset($entitlement['signature']) && is_array($entitlement['signature'])
            ? $entitlement['signature']
            : [];
        if (($signature_block['required'] ?? null) !== true ||
            ($signature_block['alg'] ?? '') !== self::ALG ||
            ($signature_block['kid'] ?? '') !== $kid ||
            ($signature_block['status'] ?? '') !== 'signed_envelope') {
            return self::failure('entitlement_signature_metadata_invalid');
        }
        if (!class_exists(FB_Entitlement_Provider::class) ||
            !FB_Entitlement_Provider::is_well_formed_entitlement($entitlement)) {
            return self::failure('entitlement_payload_shape_invalid');
        }
        $free_source = ($entitlement['effective']['source'] ?? '') === 'free_visual_license_v1';
        $free_version = str_starts_with((string) ($entitlement['entitlement_version'] ?? ''), 'fb-free-visual-');
        if (($free_source || $free_version) &&
            (!$free_source || !in_array(($entitlement['entitlement_version'] ?? ''), ['fb-free-visual-v1', 'fb-free-visual-v2'], true) ||
             ($entitlement['contract_version'] ?? '') !== '2026-05-31' ||
             ($entitlement['effective']['bonitas_level'] ?? '') !== 'open_visual_v1')) {
            return self::failure('entitlement_free_visual_version_invalid');
        }
        if (($entitlement['entitlement_version'] ?? '') === 'fb-free-visual-v2') {
            $consumption = $entitlement['render']['consumption'] ?? null;
            if (($consumption !== null || !empty($entitlement['render']['cloud_enabled'])) &&
                !FB_Entitlement_Provider::valid_render_consumption($consumption)) {
                return self::failure('entitlement_consumption_invalid');
            }
        }
		foreach (['contract_version', 'entitlement_version', 'entitlement_id', 'request_id', 'entitlement_issued_at'] as $field) {
			if (!isset($entitlement[$field]) || !is_string($entitlement[$field]) || trim($entitlement[$field]) === '') {
				return self::failure('entitlement_payload_shape_invalid');
			}
		}
        if (count($entitlement['capabilities']) > self::MAX_CAPABILITIES ||
            (isset($entitlement['limits']) && (!is_array($entitlement['limits']) || count($entitlement['limits']) > self::MAX_LIMITS))) {
            return self::failure('entitlement_payload_limits_invalid');
        }
        if (!self::identity_matches($entitlement, $expected)) {
            return self::failure('entitlement_identity_mismatch');
        }
        return ['ok' => true, 'entitlement' => $entitlement, 'payload' => $payload, 'error_code' => ''];
    }

    private static function identity_matches(array $entitlement, array $expected): bool
    {
        $license = isset($entitlement['license']) && is_array($entitlement['license']) ? $entitlement['license'] : [];
        $site = isset($entitlement['site']) && is_array($entitlement['site']) ? $entitlement['site'] : [];
        $pairs = [
            [(string) ($license['license_id'] ?? ''), (string) ($expected['license_id'] ?? '')],
            [(string) ($site['installation_id'] ?? ''), (string) ($expected['installation_id'] ?? '')],
            [(string) ($site['site_id'] ?? ''), (string) ($expected['site_id'] ?? '')],
            [strtolower((string) ($site['domain'] ?? '')), strtolower((string) ($expected['domain'] ?? ''))],
            [strtolower((string) ($site['environment'] ?? '')), strtolower((string) ($expected['environment'] ?? ''))],
        ];
        foreach ($pairs as $pair) {
            if ($pair[0] === '' || $pair[1] === '' || !hash_equals($pair[1], $pair[0])) {
                return false;
            }
        }
        return true;
    }

    private static function decode_base64url(string $encoded, int $max_bytes): ?string
    {
        if ($encoded === '' || strlen($encoded) > ($max_bytes * 2) || strpos($encoded, '=') !== false ||
            preg_match('/^[A-Za-z0-9_-]+$/', $encoded) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($encoded, '-_', '+/') . str_repeat('=', (4 - strlen($encoded) % 4) % 4), true);
        if (!is_string($decoded) || strlen($decoded) > $max_bytes ||
            rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') !== $encoded) {
            return null;
        }
        return $decoded;
    }

    private static function failure(string $code): array
    {
        return ['ok' => false, 'entitlement' => [], 'payload' => '', 'error_code' => $code];
    }
}
