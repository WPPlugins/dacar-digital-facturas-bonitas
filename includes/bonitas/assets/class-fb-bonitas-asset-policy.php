<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Asset_Policy
{
    public const TYPE_LOGO_IMAGE = 'logo_image';
    public const TYPE_WATERMARK_IMAGE = 'watermark_image';
    public const TYPE_CORPORATE_BACKGROUND = 'corporate_background';

    public const PREPARED_POLICY_VERSION = 'fb_visual_asset_prepare_v2';
    public const QUALITY_STRATEGY_VERSION = 'bounded_v2_q_and_geometry';
    public const MAX_INPUT_BYTES = 12582912;
    public const MAX_INPUT_PIXELS = 8000000;
    public const MAX_TOTAL_BYTES = 716800;

    private const KIB = 1024;

    public static function rules(string $asset_type): array
    {
        $asset_type = sanitize_key($asset_type);
        $rules = [
            self::TYPE_LOGO_IMAGE => [
                'type' => self::TYPE_LOGO_IMAGE,
                'max_original_bytes' => self::MAX_INPUT_BYTES,
                'max_input_pixels' => self::MAX_INPUT_PIXELS,
                'min_width' => 1,
                'min_height' => 1,
                'min_dimensions_hard' => false,
                'absurd_min_width' => 1,
                'absurd_min_height' => 1,
                'max_prepared_width' => 900,
                'max_prepared_height' => 900,
                'target_prepared_bytes' => 150 * self::KIB,
                'hard_max_prepared_bytes' => 250 * self::KIB,
                'jpeg_quality' => 82,
                'jpeg_second_quality' => 72,
                'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
                'blocked_extensions' => ['svg', 'gif', 'bmp', 'tif', 'tiff'],
                'wp_source_sizes' => ['thumbnail', 'medium', 'medium_large', 'large', 'full'],
            ],
            self::TYPE_WATERMARK_IMAGE => [
                'type' => self::TYPE_WATERMARK_IMAGE,
                'max_original_bytes' => self::MAX_INPUT_BYTES,
                'max_input_pixels' => self::MAX_INPUT_PIXELS,
                'min_width' => 1,
                'min_height' => 1,
                'min_dimensions_hard' => false,
                'absurd_min_width' => 1,
                'absurd_min_height' => 1,
                'max_prepared_width' => 1600,
                'max_prepared_height' => 1600,
                'target_prepared_bytes' => 250 * self::KIB,
                'hard_max_prepared_bytes' => 450 * self::KIB,
                'jpeg_quality' => 80,
                'jpeg_second_quality' => 70,
                'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
                'blocked_extensions' => ['svg', 'gif', 'bmp', 'tif', 'tiff'],
                'wp_source_sizes' => ['medium_large', 'large', 'medium', 'full'],
            ],
            self::TYPE_CORPORATE_BACKGROUND => [
                'type' => self::TYPE_CORPORATE_BACKGROUND,
                'max_original_bytes' => self::MAX_INPUT_BYTES,
                'max_input_pixels' => self::MAX_INPUT_PIXELS,
                'min_width' => 1,
                'min_height' => 1,
                'min_dimensions_hard' => false,
                'absurd_min_width' => 1,
                'absurd_min_height' => 1,
                'max_prepared_width' => 1800,
                'max_prepared_height' => 2546,
                'target_prepared_bytes' => 400 * self::KIB,
                'hard_max_prepared_bytes' => 550 * self::KIB,
                'jpeg_quality' => 82,
                'jpeg_second_quality' => 72,
                'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
                'blocked_extensions' => ['svg', 'gif', 'bmp', 'tif', 'tiff'],
                'prefer_mime' => 'image/jpeg',
                'wp_source_sizes' => ['large', 'full'],
            ],
        ];

        return $rules[$asset_type] ?? [];
    }

    public static function is_supported_type(string $asset_type): bool
    {
        return self::rules($asset_type) !== [];
    }

    public static function max_original_bytes(string $asset_type): int
    {
        $rules = self::rules($asset_type);
        return isset($rules['max_original_bytes']) ? (int) $rules['max_original_bytes'] : 0;
    }

    public static function source_sizes(string $asset_type): array
    {
        $rules = self::rules($asset_type);
        $sizes = isset($rules['wp_source_sizes']) && is_array($rules['wp_source_sizes'])
            ? $rules['wp_source_sizes']
            : ['full'];

        return array_values(array_unique(array_filter(array_map('sanitize_key', $sizes))));
    }

    public static function type_from_transport_kind(string $kind): string
    {
        $map = [
            'logo' => self::TYPE_LOGO_IMAGE,
            'watermark' => self::TYPE_WATERMARK_IMAGE,
            'corporate_background' => self::TYPE_CORPORATE_BACKGROUND,
        ];

        $kind = sanitize_key($kind);
        return $map[$kind] ?? '';
    }

    public static function hard_max_prepared_bytes(string $asset_type): int
    {
        $rules = self::rules($asset_type);
        return isset($rules['hard_max_prepared_bytes']) ? (int) $rules['hard_max_prepared_bytes'] : 0;
    }
}
