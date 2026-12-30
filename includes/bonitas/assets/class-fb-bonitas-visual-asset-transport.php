<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Visual_Asset_Transport
{
    public static function uploads(array $settings): array
    {
        $assets = self::selected_assets($settings);
        $uploads = [];
        $total = 0;

        foreach ($assets as $kind => $asset) {
            if (!FB_Bonitas_Assets::is_ready($asset)) {
                throw new \RuntimeException('fb_visual_asset_not_ready');
            }

            $path = isset($asset['prepared_path']) && is_string($asset['prepared_path'])
                ? $asset['prepared_path']
                : '';
            $path = self::private_prepared_path($path);
            $bytes = (int) filesize($path);
            if ($bytes < 1) {
                throw new \RuntimeException('fb_visual_asset_not_ready');
            }

            $asset_type = FB_Bonitas_Asset_Policy::type_from_transport_kind((string) $kind);
            $is_v2 = ($asset['prepared_policy_version'] ?? '') === FB_Bonitas_Asset_Policy::PREPARED_POLICY_VERSION;
            $hard_max = $asset_type !== ''
                ? FB_Bonitas_Asset_Policy::hard_max_prepared_bytes($asset_type)
                : 0;
            if ($is_v2 && ($hard_max < 1 || $bytes > $hard_max)) {
                throw new \RuntimeException('fb_visual_asset_' . sanitize_key((string) $kind) . '_hard_limit');
            }

            $sha = 'sha256:' . hash_file('sha256', $path);
            if ($is_v2) {
                $declared_sha = strtolower(self::scalar($asset, 'prepared_sha256'));
                if ($declared_sha === '' || !hash_equals($declared_sha, strtolower($sha))) {
                    throw new \RuntimeException('fb_visual_asset_' . sanitize_key((string) $kind) . '_integrity');
                }
            }

            $total += $bytes;
            if ($bytes > FB_Bonitas_Asset_Policy::MAX_TOTAL_BYTES
                || $total > FB_Bonitas_Asset_Policy::MAX_TOTAL_BYTES
            ) {
                throw new \RuntimeException('fb_visual_asset_too_large');
            }

            $image = @getimagesize($path);
            if (!is_array($image) || empty($image[0]) || empty($image[1]) || empty($image['mime'])) {
                throw new \RuntimeException('fb_visual_asset_payload_invalid');
            }
            $mime = strtolower((string) $image['mime']);
            if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
                throw new \RuntimeException('fb_visual_asset_mime_forbidden');
            }
            if ($is_v2) {
                $rules = FB_Bonitas_Asset_Policy::rules($asset_type);
                $declared_mime = strtolower(self::scalar($asset, 'prepared_mime'));
                if (!in_array($mime, ['image/png', 'image/jpeg'], true)
                    || $declared_mime !== $mime
                    || (int) $image[0] > (int) ($rules['max_prepared_width'] ?? 0)
                    || (int) $image[1] > (int) ($rules['max_prepared_height'] ?? 0)
                ) {
                    throw new \RuntimeException('fb_visual_asset_' . sanitize_key((string) $kind) . '_integrity');
                }
            }

            $remote_ref = self::scalar($asset, 'remote_ref');
            $remote_sha = strtolower(self::scalar($asset, 'remote_sha256'));
            if ($remote_ref !== '' && $remote_sha !== '' && hash_equals($remote_sha, strtolower($sha))) {
                continue;
            }

            $content = file_get_contents($path);
            if (!is_string($content) || strlen($content) !== $bytes) {
                throw new \RuntimeException('fb_visual_asset_not_ready');
            }

            $uploads[$kind] = [
                'kind' => $kind,
                'content_encoding' => 'base64',
                'content' => base64_encode($content),
                'mime' => $mime,
                'bytes' => $bytes,
                'sha256' => $sha,
                'width' => (int) $image[0],
                'height' => (int) $image[1],
            ];
        }

        return $uploads;
    }

    private static function selected_assets(array $settings): array
    {
        $selected = [];
        $branding = isset($settings['branding']) && is_array($settings['branding']) ? $settings['branding'] : [];
        if (($branding['logo_mode'] ?? 'text') === 'image') {
            $selected['logo'] = isset($branding['logo']) && is_array($branding['logo']) ? $branding['logo'] : [];
        }

        $watermark = isset($settings['watermark']) && is_array($settings['watermark']) ? $settings['watermark'] : [];
        if (!empty($watermark['enabled']) && ($watermark['type'] ?? 'none') === 'image') {
            $selected['watermark'] = isset($watermark['image']) && is_array($watermark['image']) ? $watermark['image'] : [];
        }

        if (!empty($settings['corporate_bg_enabled'])) {
            $selected['corporate_background'] = isset($settings['corporate_bg_image']) && is_array($settings['corporate_bg_image'])
                ? $settings['corporate_bg_image']
                : [];
        }

        return $selected;
    }

    private static function private_prepared_path(string $path): string
    {
        $real = $path !== '' ? realpath($path) : false;
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $base = isset($uploads['basedir']) && is_string($uploads['basedir']) ? realpath($uploads['basedir']) : false;
        if (!is_string($real) || !is_string($base) || !is_file($real) || !is_readable($real)) {
            throw new \RuntimeException('fb_visual_asset_not_ready');
        }
        $base = rtrim(wp_normalize_path($base), '/') . '/';
        $real = wp_normalize_path($real);
        if (strpos($real . '/', $base) !== 0) {
            throw new \RuntimeException('fb_visual_asset_payload_invalid');
        }
        return $real;
    }

    private static function scalar(array $asset, string $key): string
    {
        return isset($asset[$key]) && is_scalar($asset[$key]) ? trim((string) $asset[$key]) : '';
    }
}
