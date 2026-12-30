<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Assets
{
    public static function error_code(string $detail): string
    {
        $detail = sanitize_key($detail);
        if (in_array($detail, [
            'input_file_too_large',
            'file_too_large',
            'source_file_too_large',
        ], true)) {
            return 'fb_visual_asset_too_large';
        }
        if ($detail === 'input_pixels_exceeded') {
            return 'fb_visual_asset_pixels_exceeded';
        }
        if (in_array($detail, [
            'mime_not_allowed',
            'extension_blocked',
            'source_mime_not_allowed',
            'source_extension_blocked',
            'source_extension_mismatch',
        ], true)) {
            return 'fb_visual_asset_mime_forbidden';
        }
        if (in_array($detail, [
            'attachment_file_empty',
            'image_dimensions_unreadable',
            'image_decode_failed',
        ], true)) {
            return 'fb_visual_asset_invalid_file';
        }
        if (in_array($detail, [
            'attachment_file_missing',
            'wp_intermediate_file_missing',
            'attachment_path_forbidden',
            'no_aspect_faithful_source',
            'no_suitable_wp_size',
        ], true)) {
            return 'fb_visual_asset_source_unavailable';
        }
        if (in_array($detail, [
            'image_editor_unavailable',
            'image_orientation_unavailable',
            'image_alpha_detection_unavailable',
            'prepared_directory_unavailable',
            'prepared_temporary_unavailable',
            'prepared_publish_failed',
        ], true)) {
            return 'fb_visual_asset_processing_unavailable';
        }
        if (in_array($detail, [
            'image_orientation_failed',
            'image_alpha_detection_failed',
            'image_resize_failed',
            'image_quality_failed',
            'image_save_failed',
            'source_hash_failed',
        ], true)) {
            return 'fb_visual_asset_processing_failed';
        }
        if ($detail === 'prepared_hard_limit_exceeded') {
            return 'fb_visual_asset_prepared_too_large';
        }
        if (in_array($detail, [
            'prepared_validation_failed',
            'prepared_integrity_failed',
            'prepared_path_invalid',
            'prepared_decode_failed',
            'prepared_mime_mismatch',
            'prepared_dimensions_exceeded',
            'prepared_alpha_mismatch',
            'prepared_hash_mismatch',
        ], true)) {
            return 'fb_visual_asset_integrity_failed';
        }

        return 'fb_visual_asset_not_ready';
    }

    public static function user_message(string $code): string
    {
        $code = sanitize_key($code);
        if (preg_match('/^fb_visual_asset_(logo|watermark|corporate_background)_hard_limit$/', $code)) {
            $code = 'fb_visual_asset_prepared_too_large';
        } elseif (preg_match('/^fb_visual_asset_(logo|watermark|corporate_background)_integrity$/', $code)) {
            $code = 'fb_visual_asset_integrity_failed';
        }

        $messages = [
            'empty' => _x('No image configured.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'ready' => _x('Image optimized and ready.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'invalid' => _x('The selected image could not be prepared.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'not_prepared' => _x('The image is awaiting preparation.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'warning' => _x('Image prepared with a quality warning.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'image_quality_warning' => _x('Image prepared. Check the preview to see whether the quality meets your needs.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'attachment_id_missing' => _x('Select an image from the media library.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_not_ready' => _x('Select a valid image or prepare it again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_too_large' => _x('The image or image set is too large. Choose a smaller file.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_pixels_exceeded' => _x('The image dimensions are too large. Choose a smaller image.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_mime_forbidden' => _x('This format is not allowed. Use a JPEG, PNG or WebP image.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_invalid_file' => _x('This image cannot be read. Choose another JPEG, PNG or WebP file.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_source_unavailable' => _x('The selected image could not be read. Choose it again from the library.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_processing_unavailable' => _x('The server cannot prepare images right now. Try again or contact your hosting provider.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_processing_failed' => _x('This image could not be optimized. Try again or choose another.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_prepared_too_large' => _x('The optimized image is still too large. Choose a simpler or smaller image.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_integrity_failed' => _x('The optimized copy could not be validated. Select the image again.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
            'fb_visual_asset_payload_invalid' => _x('The selected image could not be validated.', 'plugin interface', 'dacar-digital-facturas-bonitas'),
        ];

        return $messages[$code] ?? '';
    }

    public static function image(array $image): array
    {
        $id = isset($image['id']) ? absint($image['id']) : 0;
        $url = isset($image['url']) && is_string($image['url']) ? esc_url_raw($image['url']) : '';

        $asset = [
            'id' => $id,
            'url' => $url,
            'has_url' => $url !== '',
            'extension' => self::extension($url),
        ];

        foreach ([
            'status',
            'prepared',
            'prepared_url',
            'prepared_path',
            'source_kind',
            'source_size_key',
            'source_width',
            'source_height',
            'source_size_bytes',
            'width',
            'height',
            'mime',
            'size_bytes',
            'prepared_width',
            'prepared_height',
            'prepared_size_bytes',
            'prepared_policy_version',
            'source_sha256',
            'prepared_identity',
            'prepared_sha256',
            'prepared_mime',
            'prepared_passes',
            'alpha_preserved',
            'orientation_applied',
            'quality_strategy',
            'original_url',
			'remote_ref',
			'remote_sha256',
            'warnings',
            'errors',
        ] as $key) {
            if (array_key_exists($key, $image)) {
                $asset[$key] = $image[$key];
            }
        }

        return $asset;
    }

    public static function is_ready(array $image): bool
    {
        return !empty($image['prepared'])
            && (($image['status'] ?? '') === 'ready')
            && isset($image['prepared_url'])
            && is_string($image['prepared_url'])
            && trim($image['prepared_url']) !== '';
    }

    public static function prepared_url(array $image): string
    {
        if (!self::is_ready($image)) {
            return '';
        }

        return esc_url_raw((string) $image['prepared_url']);
    }

    public static function safe_render_url(array $image): string
    {
        return self::prepared_url($image);
    }

    public static function safe_image(array $image): array
    {
        $asset = self::image($image);
        $safe_url = self::safe_render_url($asset);

        if ($safe_url !== '') {
            $asset['url'] = $safe_url;
            $asset['has_url'] = true;
            $asset['extension'] = self::extension($safe_url);
            return $asset;
        }

        if (!empty($asset['url']) && empty($asset['original_url'])) {
            $asset['original_url'] = $asset['url'];
        }

        $asset['url'] = '';
        $asset['has_url'] = false;

        if (empty($asset['status']) && (!empty($asset['id']) || !empty($asset['original_url']))) {
            $asset['status'] = 'not_prepared';
        }

        return $asset;
    }

    public static function admin_status(array $image): array
    {
        $asset = self::image($image);
        $status = isset($asset['status']) && is_string($asset['status']) ? sanitize_key($asset['status']) : '';
        $errors = isset($asset['errors']) && is_array($asset['errors']) ? array_values(array_filter(array_map('sanitize_key', $asset['errors']))) : [];
        $warnings = isset($asset['warnings']) && is_array($asset['warnings']) ? array_values(array_filter(array_map('sanitize_key', $asset['warnings']))) : [];

        if (self::is_ready($asset)) {
            $status = !empty($warnings) ? 'warning' : 'ready';
        } elseif ($status === '' && empty($asset['id']) && empty($asset['url']) && empty($asset['original_url'])) {
            $status = 'empty';
        } elseif ($status === '') {
            $status = 'not_prepared';
        }

        $detail_code = '';
        if (!empty($errors)) {
            $detail_code = (string) $errors[0];
        } elseif (!empty($warnings)) {
            $detail_code = (string) $warnings[0];
        }

        $label_code = $detail_code !== '' ? $detail_code : $status;
        $label = self::user_message($label_code);
        if ($label === '' && $detail_code !== '') {
            $label = self::user_message(self::error_code($detail_code));
        }
        if ($label === '') {
            $label = self::user_message($status);
        }
        if ($label === '') {
            $label = self::user_message('not_prepared');
        }

        return [
            'status' => $status,
            'detail_code' => $detail_code,
            'label' => $label,
            'prepared' => self::is_ready($asset),
            'prepared_url' => self::prepared_url($asset),
        ];
    }

    private static function extension(string $url): string
    {
        if ($url === '') {
            return '';
        }

        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '';
        }

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        return preg_match('/^[a-z0-9]+$/', $extension) ? $extension : '';
    }
}
