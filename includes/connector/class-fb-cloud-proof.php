<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Explicit connection proof. No hooks or network activity at load time. */
final class FB_Cloud_Proof
{
    public const NONCE = 'dacar_fb_cloud_connect_v1';
    public const CONSENT = 'fb_cloud_connection_consent_v1';
    private const PREFIX = 'dacar_fb_cloud_proof_v1_';

    public static function prepare(string $nonce, bool $consent, string $operation = 'create', string $store_ref = '', ?string $requestId = null): array
    {
        if (!current_user_can('manage_options') || !wp_verify_nonce($nonce, self::NONCE) || !$consent) {
            return ['ok' => false, 'error_code' => 'fb_cloud_authority_denied'];
        }
        if (!in_array($operation, ['create', 'recover', 'migrate'], true) ||
            ($operation === 'create' && $store_ref !== '') ||
            ($operation !== 'create' && preg_match('/^fbstore_[a-f0-9]{32}$/D', $store_ref) !== 1)) {
            return ['ok' => false, 'error_code' => 'fb_cloud_operation_invalid'];
        }
        if ($requestId !== null && !preg_match('/^fblink_[a-f0-9]{32}$/D', $requestId)) {
            return self::denied();
        }
        $origin = self::origin();
        $url = wp_parse_url($origin);
        if (!is_array($url) || ($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['query']) || isset($url['fragment'])) {
            return ['ok' => false, 'error_code' => 'fb_cloud_origin_invalid'];
        }
        $environment = wp_get_environment_type() === 'production' ? 'production' : 'staging';
        $identity = FB_Connection_Credentials_Store::ensure_local_identity();
        $proof = bin2hex(random_bytes(32));
        $payload = [
            'schema' => 'fb_cloud_installation_proof_v1', 'proof' => $proof,
            'request_id' => $requestId ?? ('fblink_' . bin2hex(random_bytes(16))), 'operation' => $operation, 'store_ref' => $store_ref,
            'origin' => $origin, 'installation_id' => $identity['installation_id'], 'site_id' => $identity['site_id'],
            'environment' => $environment, 'actor_ref' => (string) get_current_user_id(),
            'consent_version' => self::CONSENT, 'evidence_ref' => 'fbproof_' . hash('sha256', $proof),
            'wp_authorized' => true, 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 300),
        ];
        if (!set_transient(self::PREFIX . hash('sha256', $proof), $payload, 300)) {
            return ['ok' => false, 'error_code' => 'fb_cloud_proof_unavailable'];
        }
        return ['ok' => true, 'proof' => $payload];
    }

    /** Cerebro consumes evidence transactionally. Reading permits identical retries
     * within TTL; a different request cannot consume the same evidence twice. */
    public static function consume(string $proof): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $proof) !== 1) { return self::denied(); }
        $key = self::PREFIX . hash('sha256', $proof);
        $value = get_transient($key);
        if (!is_array($value)) { return self::denied(); }
        if (($value['proof'] ?? '') !== $proof || strtotime($value['expires_at'] ?? '') <= time() ||
            !user_can((int) ($value['actor_ref'] ?? 0), 'manage_options') ||
            ($value['origin'] ?? '') !== self::origin()) { delete_transient($key); return self::denied(); }
        return ['ok' => true, 'proof' => $value];
    }
    private static function origin(): string
    {
        $u = wp_parse_url(home_url('/'));
        if (!is_array($u) || ($u['scheme'] ?? '') !== 'https' || empty($u['host']) ||
            isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment']) ||
            (isset($u['port']) && $u['port'] !== 443)) { return ''; }
        return 'https://' . strtolower($u['host']) . '/' . ltrim(rtrim($u['path'] ?? '/', '/'), '/') .
            (trim($u['path'] ?? '/', '/') === '' ? '' : '/');
    }
    private static function denied(): array { return ['ok' => false, 'error_code' => 'fb_cloud_proof_denied']; }
}
