<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Asset_Preparer
{
    private const HASH_PREFIX = 'sha256:';
    private const SECOND_PASS_SAFETY = 0.95;
    private const SECOND_PASS_MIN_SCALE = 0.50;
    private const SECOND_PASS_MAX_SCALE = 0.92;
    private const PUBLISH_LOCK_ATTEMPTS = 40;
    private const PUBLISH_LOCK_DELAY_MICROSECONDS = 25000;
    private const PUBLISH_LOCK_FILENAME = '.fb-publish.lock';
    private const METADATA_NORMALIZER_VERSION = 'fb-metadata-normalizer-v1';

    public static function prepare(string $asset_type, array $asset): array
    {
        $base = self::base_asset($asset);
        $rules = FB_Bonitas_Asset_Policy::rules($asset_type);
        if ($rules === []) {
            return self::invalid($base, 'unsupported_asset_type');
        }

        $attachment_id = (int) ($base['id'] ?? 0);
        if ($attachment_id <= 0) {
            if (!empty($base['url'])) {
                $base['original_url'] = $base['url'];
                return self::invalid($base, 'attachment_id_missing');
            }
            return $base;
        }

        $source = self::select_source($asset_type, $attachment_id, $rules);
        if (empty($source['path'])) {
            return self::invalid($base, (string) ($source['error'] ?? 'no_suitable_wp_size'));
        }

        self::apply_source_metadata($base, $source);
        if (!empty($source['warnings'])) {
            $base['warnings'] = array_merge($base['warnings'], (array) $source['warnings']);
        }

        $source_hash = hash_file('sha256', (string) $source['path']);
        if (!is_string($source_hash) || preg_match('/^[a-f0-9]{64}$/', $source_hash) !== 1) {
            return self::invalid($base, 'source_hash_failed');
        }
        $source_sha256 = self::HASH_PREFIX . $source_hash;

        $editor = self::open_editor((string) $source['path']);
        if (!is_object($editor)) {
            return self::invalid($base, 'image_editor_unavailable');
        }

        $orientation = self::source_orientation((string) $source['path'], (string) $source['mime']);
        if (method_exists($editor, 'maybe_exif_rotate')) {
            $rotated = $editor->maybe_exif_rotate();
            if (is_wp_error($rotated)) {
                return self::invalid($base, 'image_orientation_failed');
            }
        } elseif ($orientation !== 1) {
            return self::invalid($base, 'image_orientation_unavailable');
        }

        $oriented_size = self::editor_size($editor);
        if ($oriented_size === []) {
            return self::invalid($base, 'image_dimensions_unreadable');
        }

        $alpha = self::detect_alpha((string) $source['path'], (string) $source['mime']);
        if (empty($alpha['ok'])) {
            return self::invalid($base, (string) ($alpha['error'] ?? 'image_alpha_detection_failed'));
        }

        $preserve_alpha = $asset_type !== FB_Bonitas_Asset_Policy::TYPE_CORPORATE_BACKGROUND
            && !empty($alpha['has_alpha']);
        $output_mime = $preserve_alpha ? 'image/png' : 'image/jpeg';
        $quality_strategy = self::quality_strategy($rules, $output_mime);
        $transform = self::transform_identity(
            $asset_type,
            $oriented_size,
            $rules,
            $output_mime,
            $quality_strategy,
            $preserve_alpha
        );
        $prepared_hash = hash('sha256', $source_hash . "\n" . $transform);
        $prepared_identity = self::HASH_PREFIX . $prepared_hash;

        $destination = self::prepared_directory($asset_type);
        if ($destination === []) {
            return self::invalid($base, 'prepared_directory_unavailable');
        }

        $reused = self::reuse_existing(
            $base,
            $source_sha256,
            $prepared_identity,
            $output_mime,
            $preserve_alpha,
            $rules,
            $destination
        );
        if ($reused !== []) {
            return $reused;
        }

        $resize = self::fit_inside(
            (int) $oriented_size['width'],
            (int) $oriented_size['height'],
            (int) $rules['max_prepared_width'],
            (int) $rules['max_prepared_height']
        );
        if ($resize === []) {
            return self::invalid($base, 'image_dimensions_unreadable');
        }
        if ($resize['width'] !== (int) $oriented_size['width'] || $resize['height'] !== (int) $oriented_size['height']) {
            $resized = $editor->resize((int) $resize['width'], (int) $resize['height'], false);
            if (is_wp_error($resized)) {
                return self::invalid($base, 'image_resize_failed');
            }
        }

        if ($output_mime === 'image/jpeg'
            && !self::set_editor_quality($editor, (int) $rules['jpeg_quality'])
        ) {
            return self::invalid($base, 'image_quality_failed');
        }

        $extension = self::extension_for_mime($output_mime);
        $temp = self::temporary_path((string) $destination['dir'], $extension);
        if ($temp === '') {
            return self::invalid($base, 'prepared_temporary_unavailable');
        }

        $saved = self::save_editor($editor, $temp, $output_mime);
        if ($saved === []) {
            self::remove_file($temp);
            return self::invalid($base, 'image_save_failed');
        }
        $temp = (string) $saved['path'];
        $passes = 1;
        $first_bytes = is_file($temp) ? (int) filesize($temp) : 0;

        if ($first_bytes > (int) $rules['hard_max_prepared_bytes']) {
            $passes = 2;
            $current_size = self::editor_size($editor);
            $second_size = self::second_pass_size(
                $current_size,
                $first_bytes,
                (int) $rules['hard_max_prepared_bytes']
            );
            if ($second_size === []) {
                self::remove_file($temp);
                return self::invalid($base, 'prepared_hard_limit_exceeded');
            }

            if ($second_size['width'] !== (int) $current_size['width'] || $second_size['height'] !== (int) $current_size['height']) {
                $resized = $editor->resize((int) $second_size['width'], (int) $second_size['height'], false);
                if (is_wp_error($resized)) {
                    self::remove_file($temp);
                    return self::invalid($base, 'image_resize_failed');
                }
            }
            if ($output_mime === 'image/jpeg'
                && !self::set_editor_quality($editor, (int) $rules['jpeg_second_quality'])
            ) {
                self::remove_file($temp);
                return self::invalid($base, 'image_quality_failed');
            }

            $second_temp = self::temporary_path((string) $destination['dir'], $extension);
            if ($second_temp === '') {
                self::remove_file($temp);
                return self::invalid($base, 'prepared_temporary_unavailable');
            }
            $second_saved = self::save_editor($editor, $second_temp, $output_mime);
            self::remove_file($temp);
            if ($second_saved === []) {
                self::remove_file($second_temp);
                return self::invalid($base, 'image_save_failed');
            }
            $temp = (string) $second_saved['path'];
        }

        clearstatcache(true, $temp);
        if (!is_file($temp) || (int) filesize($temp) > (int) $rules['hard_max_prepared_bytes']) {
            self::remove_file($temp);
            return self::invalid($base, 'prepared_hard_limit_exceeded');
        }

        if (!self::normalize_prepared_metadata(
            $temp,
            $output_mime,
            (int) $rules['hard_max_prepared_bytes']
        )) {
            self::remove_file($temp);
            return self::invalid($base, 'prepared_validation_failed');
        }

        $validation = self::validate_prepared_file(
            $temp,
            $rules,
            $output_mime,
            $preserve_alpha,
            '',
            (string) $destination['dir']
        );
        if (empty($validation['ok'])) {
            self::remove_file($temp);
            return self::invalid($base, (string) ($validation['error'] ?? 'prepared_validation_failed'));
        }

        $prepared_sha256 = self::HASH_PREFIX . (string) $validation['sha256'];
        $filename = sanitize_file_name(
            sanitize_key($asset_type)
            . '-' . $prepared_hash
            . '-' . substr((string) $validation['sha256'], 0, 12)
            . '.' . $extension
        );
        $final_path = trailingslashit((string) $destination['dir']) . $filename;
        if (is_file($final_path)) {
            $existing_hash = hash_file('sha256', $final_path);
            if (!is_string($existing_hash) || !hash_equals((string) $validation['sha256'], $existing_hash)) {
                $final_path = self::recovery_path($final_path);
            }
        }
        if (!self::publish_atomic($temp, $final_path, (string) $validation['sha256'])) {
            self::remove_file($temp);
            return self::invalid($base, 'prepared_publish_failed');
        }

        $final_validation = self::validate_prepared_file(
            $final_path,
            $rules,
            $output_mime,
            $preserve_alpha,
            (string) $validation['sha256'],
            (string) $destination['dir']
        );
        if (empty($final_validation['ok'])) {
            return self::invalid($base, 'prepared_integrity_failed');
        }

        return self::ready_asset($base, [
            'path' => $final_path,
            'url' => self::prepared_url_from_path($final_path, (string) $destination['dir'], (string) $destination['url']),
            'mime' => $output_mime,
            'width' => (int) $final_validation['width'],
            'height' => (int) $final_validation['height'],
            'bytes' => (int) $final_validation['bytes'],
            'source_sha256' => $source_sha256,
            'prepared_identity' => $prepared_identity,
            'prepared_sha256' => $prepared_sha256,
            'passes' => $passes,
            'alpha_preserved' => $preserve_alpha,
            'orientation_applied' => $orientation,
            'quality_strategy' => $quality_strategy,
        ]);
    }

    private static function base_asset(array $asset): array
    {
        $base = FB_Bonitas_Assets::image($asset);
        $defaults = [
            'status' => 'not_prepared',
            'prepared' => false,
            'prepared_url' => '',
            'prepared_path' => '',
            'source_kind' => '',
            'source_size_key' => '',
            'source_width' => 0,
            'source_height' => 0,
            'source_size_bytes' => 0,
            'width' => 0,
            'height' => 0,
            'mime' => '',
            'size_bytes' => 0,
            'prepared_width' => 0,
            'prepared_height' => 0,
            'prepared_size_bytes' => 0,
            'prepared_policy_version' => '',
            'source_sha256' => '',
            'prepared_identity' => '',
            'prepared_sha256' => '',
            'prepared_mime' => '',
            'prepared_passes' => 0,
            'alpha_preserved' => false,
            'orientation_applied' => 1,
            'quality_strategy' => '',
            'warnings' => isset($base['warnings']) && is_array($base['warnings']) ? $base['warnings'] : [],
            'errors' => [],
        ];
        $base = array_merge($defaults, $base);
        $base['status'] = empty($base['id']) && empty($base['url']) ? 'empty' : (string) $base['status'];
        $base['warnings'] = isset($base['warnings']) && is_array($base['warnings']) ? $base['warnings'] : [];
        $base['errors'] = [];
        return $base;
    }

    private static function apply_source_metadata(array &$base, array $source): void
    {
        $base['source_kind'] = (string) $source['source_kind'];
        $base['source_size_key'] = (string) $source['source_size_key'];
        $base['source_width'] = (int) $source['width'];
        $base['source_height'] = (int) $source['height'];
        $base['source_size_bytes'] = (int) $source['size_bytes'];
        $base['width'] = (int) $source['width'];
        $base['height'] = (int) $source['height'];
        $base['mime'] = (string) $source['mime'];
        $base['size_bytes'] = (int) $source['size_bytes'];
    }

    private static function invalid(array $asset, string $code): array
    {
        if (!empty($asset['url'])) {
            $asset['original_url'] = $asset['url'];
        }
        $asset['status'] = 'invalid';
        $asset['prepared'] = false;
        $asset['url'] = '';
        $asset['has_url'] = false;
        $asset['prepared_url'] = '';
        $asset['prepared_path'] = '';
        $asset['errors'][] = sanitize_key($code);
        $asset['errors'] = array_values(array_unique(array_filter($asset['errors'])));
        return $asset;
    }

    private static function select_source(string $asset_type, int $attachment_id, array $rules): array
    {
        $original_path = function_exists('get_attached_file') ? get_attached_file($attachment_id) : '';
        $original_path = is_string($original_path) ? wp_normalize_path($original_path) : '';
        if ($original_path === '' || !is_file($original_path) || !is_readable($original_path)) {
            return ['error' => 'attachment_file_missing'];
        }
        if (!self::is_upload_file($original_path)) {
            return ['error' => 'attachment_path_forbidden'];
        }

        $metadata = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($attachment_id) : [];
        $metadata = is_array($metadata) ? $metadata : [];
        $upload_dir = wp_normalize_path((string) dirname($original_path));
        $reference_ratio = self::oriented_image_ratio($original_path);
        $reference_dimensions = self::oriented_image_dimensions($original_path);
        $candidates = [];
        $last_error = 'no_suitable_wp_size';

        foreach (FB_Bonitas_Asset_Policy::source_sizes($asset_type) as $size_key) {
            $candidate = self::source_candidate($size_key, $original_path, $upload_dir, $metadata);
            if ($candidate === []) {
                continue;
            }
            $validation = self::validate_source_candidate($candidate, $rules);
            if (empty($validation['ok'])) {
                $last_error = (string) ($validation['error'] ?? $last_error);
                continue;
            }
            $candidate = array_merge($candidate, $validation);
            $candidate['aspect_faithful'] = self::aspect_faithful($candidate, $reference_ratio);
            $candidates[] = $candidate;
        }

        if ($candidates === []) {
            return ['error' => $last_error];
        }
        $faithful = array_values(array_filter($candidates, static function (array $candidate): bool {
            return !empty($candidate['aspect_faithful']);
        }));
        if ($faithful === [] && $reference_ratio > 0.0) {
            return ['error' => 'no_aspect_faithful_source'];
        }
        $eligible = $faithful !== [] ? $faithful : $candidates;

        $reference_width = (int) ($reference_dimensions['width'] ?? 0);
        $reference_height = (int) ($reference_dimensions['height'] ?? 0);
        if ($reference_width <= 0 || $reference_height <= 0) {
            usort($eligible, [__CLASS__, 'compare_candidate_area_desc']);
            $reference_width = (int) $eligible[0]['oriented_width'];
            $reference_height = (int) $eligible[0]['oriented_height'];
        }
        $useful = self::fit_inside(
            $reference_width,
            $reference_height,
            (int) $rules['max_prepared_width'],
            (int) $rules['max_prepared_height']
        );
        $sufficient = array_values(array_filter($eligible, static function (array $candidate) use ($useful): bool {
            return (int) $candidate['oriented_width'] >= (int) $useful['width']
                && (int) $candidate['oriented_height'] >= (int) $useful['height'];
        }));
        if ($sufficient !== []) {
            usort($sufficient, [__CLASS__, 'compare_candidate_area_asc']);
            return $sufficient[0];
        }

        usort($eligible, [__CLASS__, 'compare_candidate_area_desc']);
        $eligible[0]['warnings'][] = 'image_quality_warning';
        $eligible[0]['warnings'] = array_values(array_unique($eligible[0]['warnings']));
        return $eligible[0];
    }

    private static function source_candidate(string $size_key, string $original_path, string $upload_dir, array $metadata): array
    {
        $size_key = sanitize_key($size_key);
        if ($size_key === 'full') {
            return ['path' => $original_path, 'source_kind' => 'original', 'source_size_key' => 'full'];
        }
        $sizes = isset($metadata['sizes']) && is_array($metadata['sizes']) ? $metadata['sizes'] : [];
        if (empty($sizes[$size_key]) || !is_array($sizes[$size_key]) || empty($sizes[$size_key]['file'])) {
            return [];
        }
        $path = wp_normalize_path(trailingslashit($upload_dir) . basename((string) $sizes[$size_key]['file']));
        return ['path' => $path, 'source_kind' => 'wp_intermediate', 'source_size_key' => $size_key];
    }

    private static function validate_source_candidate(array $candidate, array $rules): array
    {
        $path = isset($candidate['path']) && is_string($candidate['path']) ? wp_normalize_path($candidate['path']) : '';
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'error' => 'wp_intermediate_file_missing'];
        }
        if (!self::is_upload_file($path) || is_link($path)) {
            return ['ok' => false, 'error' => 'attachment_path_forbidden'];
        }
        $bytes = (int) filesize($path);
        if ($bytes < 1) {
            return ['ok' => false, 'error' => 'attachment_file_empty'];
        }
        if ($bytes > (int) $rules['max_original_bytes']) {
            return ['ok' => false, 'error' => 'input_file_too_large'];
        }
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension, (array) $rules['blocked_extensions'], true)) {
            return ['ok' => false, 'error' => 'extension_blocked'];
        }
        $image = function_exists('getimagesize') ? @getimagesize($path) : false;
        if (!is_array($image) || empty($image[0]) || empty($image[1]) || empty($image['mime'])) {
            return ['ok' => false, 'error' => 'image_dimensions_unreadable'];
        }
        $mime = strtolower((string) $image['mime']);
        if (!in_array($mime, (array) $rules['allowed_mimes'], true)) {
            return ['ok' => false, 'error' => 'mime_not_allowed'];
        }
        if (!self::extension_matches_mime($extension, $mime)) {
            return ['ok' => false, 'error' => 'source_extension_mismatch'];
        }
        $width = (int) $image[0];
        $height = (int) $image[1];
        if ($width < 1 || $height < 1) {
            return ['ok' => false, 'error' => 'image_too_small'];
        }
        if ($width > intdiv((int) $rules['max_input_pixels'], $height)) {
            return ['ok' => false, 'error' => 'input_pixels_exceeded'];
        }
        $orientation = self::source_orientation($path, $mime);
        $oriented_width = in_array($orientation, [6, 8], true) ? $height : $width;
        $oriented_height = in_array($orientation, [6, 8], true) ? $width : $height;
        return [
            'ok' => true,
            'mime' => $mime,
            'width' => $width,
            'height' => $height,
            'oriented_width' => $oriented_width,
            'oriented_height' => $oriented_height,
            'orientation' => $orientation,
            'size_bytes' => $bytes,
            'warnings' => [],
        ];
    }

    private static function compare_candidate_area_asc(array $left, array $right): int
    {
        $left_area = (int) $left['oriented_width'] * (int) $left['oriented_height'];
        $right_area = (int) $right['oriented_width'] * (int) $right['oriented_height'];
        if ($left_area !== $right_area) {
            return $left_area <=> $right_area;
        }
        return (int) $left['size_bytes'] <=> (int) $right['size_bytes'];
    }

    private static function compare_candidate_area_desc(array $left, array $right): int
    {
        return -self::compare_candidate_area_asc($left, $right);
    }

    private static function aspect_faithful(array $candidate, float $reference_ratio): bool
    {
        if ($reference_ratio <= 0.0) {
            return true;
        }
        $width = (int) ($candidate['oriented_width'] ?? 0);
        $height = (int) ($candidate['oriented_height'] ?? 0);
        if ($width < 1 || $height < 1) {
            return false;
        }
        $ratio = (float) $width / (float) $height;
        return abs($ratio - $reference_ratio) / $reference_ratio <= 0.02;
    }

    private static function oriented_image_ratio(string $path): float
    {
        $size = self::oriented_image_dimensions($path);
        return $size === [] ? 0.0 : (float) $size['width'] / (float) $size['height'];
    }

    private static function oriented_image_dimensions(string $path): array
    {
        $image = function_exists('getimagesize') ? @getimagesize($path) : false;
        if (!is_array($image) || empty($image[0]) || empty($image[1])) {
            return [];
        }
        $mime = isset($image['mime']) ? (string) $image['mime'] : '';
        $orientation = self::source_orientation($path, $mime);
        if (in_array($orientation, [6, 8], true)) {
            return ['width' => (int) $image[1], 'height' => (int) $image[0]];
        }
        return ['width' => (int) $image[0], 'height' => (int) $image[1]];
    }

    private static function source_orientation(string $path, string $mime): int
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }
        try {
            $exif = @exif_read_data($path, 'IFD0', true, false);
        } catch (\Throwable $e) {
            return 1;
        }
        $value = 1;
        if (is_array($exif)) {
            if (isset($exif['IFD0']['Orientation'])) {
                $value = (int) $exif['IFD0']['Orientation'];
            } elseif (isset($exif['Orientation'])) {
                $value = (int) $exif['Orientation'];
            }
        }
        return in_array($value, [1, 3, 6, 8], true) ? $value : 1;
    }

    private static function open_editor(string $path)
    {
        try {
            $editor = function_exists('wp_get_image_editor') ? wp_get_image_editor($path) : null;
        } catch (\Throwable $e) {
            return null;
        }
        return is_wp_error($editor) || !is_object($editor) ? null : $editor;
    }

    private static function editor_size($editor): array
    {
        if (!is_object($editor) || !method_exists($editor, 'get_size')) {
            return [];
        }
        $size = $editor->get_size();
        if (!is_array($size) || empty($size['width']) || empty($size['height'])) {
            return [];
        }
        return ['width' => (int) $size['width'], 'height' => (int) $size['height']];
    }

    private static function detect_alpha(string $path, string $mime): array
    {
        if ($mime === 'image/jpeg') {
            return ['ok' => true, 'has_alpha' => false];
        }
        $content = @file_get_contents($path);
        if (!is_string($content) || $content === '') {
            return ['ok' => false, 'error' => 'image_alpha_detection_failed'];
        }
        if (function_exists('imagecreatefromstring')) {
            $image = @imagecreatefromstring($content);
            if ($image === false) {
                return ['ok' => false, 'error' => 'image_decode_failed'];
            }
            $has_alpha = false;
            $transparent = imagecolortransparent($image);
            if ($transparent >= 0) {
                $has_alpha = true;
            } elseif (function_exists('imageistruecolor') && imageistruecolor($image)) {
                $width = imagesx($image);
                $height = imagesy($image);
                for ($y = 0; $y < $height && !$has_alpha; $y++) {
                    for ($x = 0; $x < $width; $x++) {
                        $rgba = imagecolorat($image, $x, $y);
                        if ((($rgba >> 24) & 0x7F) > 0) {
                            $has_alpha = true;
                            break;
                        }
                    }
                }
            } else {
                $total = imagecolorstotal($image);
                for ($index = 0; $index < $total; $index++) {
                    $color = imagecolorsforindex($image, $index);
                    if (is_array($color) && !empty($color['alpha'])) {
                        $has_alpha = true;
                        break;
                    }
                }
            }
            imagedestroy($image);
            return ['ok' => true, 'has_alpha' => $has_alpha];
        }
        if (class_exists('Imagick')) {
            try {
                $image = new \Imagick();
                $image->readImageBlob($content);
                $image->setIteratorIndex(0);
                $has_alpha = $image->getImageAlphaChannel();
                if ($has_alpha) {
                    $range = $image->getImageChannelExtrema(\Imagick::CHANNEL_ALPHA);
                    $quantum = \Imagick::getQuantumRange();
                    $opaque = isset($quantum['quantumRangeLong']) ? (int) $quantum['quantumRangeLong'] : PHP_INT_MAX;
                    $has_alpha = isset($range['minima']) && (int) $range['minima'] < $opaque;
                }
                $image->clear();
                $image->destroy();
                return ['ok' => true, 'has_alpha' => (bool) $has_alpha];
            } catch (\Throwable $e) {
                return ['ok' => false, 'error' => 'image_decode_failed'];
            }
        }
        return ['ok' => false, 'error' => 'image_alpha_detection_unavailable'];
    }

    private static function fit_inside(int $width, int $height, int $max_width, int $max_height): array
    {
        if ($width < 1 || $height < 1 || $max_width < 1 || $max_height < 1) {
            return [];
        }
        $scale = min(1.0, $max_width / $width, $max_height / $height);
        return [
            'width' => max(1, (int) floor($width * $scale)),
            'height' => max(1, (int) floor($height * $scale)),
        ];
    }

    private static function second_pass_size(array $current, int $bytes, int $hard_max): array
    {
        if (empty($current['width']) || empty($current['height']) || $bytes < 1 || $hard_max < 1) {
            return [];
        }
        $scale = sqrt($hard_max / $bytes) * self::SECOND_PASS_SAFETY;
        $scale = min(self::SECOND_PASS_MAX_SCALE, max(self::SECOND_PASS_MIN_SCALE, $scale));
        return [
            'width' => max(1, (int) floor((int) $current['width'] * $scale)),
            'height' => max(1, (int) floor((int) $current['height'] * $scale)),
        ];
    }

    private static function set_editor_quality($editor, int $quality): bool
    {
        if (!method_exists($editor, 'set_quality')) {
            return false;
        }
        $result = $editor->set_quality($quality);
        return !is_wp_error($result) && $result !== false;
    }

    private static function save_editor($editor, string $path, string $mime): array
    {
        try {
            $saved = $editor->save($path, $mime);
        } catch (\Throwable $e) {
            return [];
        }
        if (is_wp_error($saved) || !is_array($saved) || empty($saved['path'])) {
            return [];
        }
        $saved_path = wp_normalize_path((string) $saved['path']);
        return is_file($saved_path) ? array_merge($saved, ['path' => $saved_path]) : [];
    }

    /**
     * Remove non-visual volatile metadata from the editor's private temporary
     * output without decoding or encoding the image a second time.
     */
    private static function normalize_prepared_metadata(string $path, string $mime, int $max_bytes): bool
    {
        if ($path === '' || !is_file($path) || !is_readable($path) || is_link($path) || $max_bytes < 1) {
            return false;
        }
        $size = (int) filesize($path);
        if ($size < 1 || $size > $max_bytes) {
            return false;
        }
        $content = @file_get_contents($path);
        if (!is_string($content) || strlen($content) !== $size) {
            return false;
        }

        if ($mime === 'image/png') {
            $normalized = self::normalize_png_metadata($content);
        } elseif ($mime === 'image/jpeg') {
            $normalized = self::normalize_jpeg_metadata($content);
        } else {
            return false;
        }
        if ($normalized === null || $normalized === '' || strlen($normalized) > $max_bytes) {
            return false;
        }
        if (hash_equals(hash('sha256', $content), hash('sha256', $normalized))) {
            return true;
        }

        $written = @file_put_contents($path, $normalized, LOCK_EX);
        clearstatcache(true, $path);
        if ($written !== strlen($normalized) || !is_file($path) || (int) filesize($path) !== strlen($normalized)) {
            return false;
        }
        $stored_hash = @hash_file('sha256', $path);
        return is_string($stored_hash) && hash_equals(hash('sha256', $normalized), $stored_hash);
    }

    /**
     * Return normalized PNG bytes or null when the chunk stream is malformed.
     */
    private static function normalize_png_metadata(string $content): ?string
    {
        $signature = "\x89PNG\r\n\x1a\n";
        $length = strlen($content);
        if ($length < 20 || substr($content, 0, 8) !== $signature) {
            return null;
        }

        $offset = 8;
        $output = $signature;
        $seen_header = false;
        $seen_data = false;
        $seen_end = false;
        while ($offset < $length) {
            if ($length - $offset < 12) {
                return null;
            }
            $unpacked = unpack('Nlength', substr($content, $offset, 4));
            $chunk_length = is_array($unpacked) ? (int) ($unpacked['length'] ?? -1) : -1;
            if ($chunk_length < 0 || $chunk_length > $length - $offset - 12) {
                return null;
            }
            $type = substr($content, $offset + 4, 4);
            if (preg_match('/^[A-Za-z]{4}$/D', $type) !== 1) {
                return null;
            }
            $data = substr($content, $offset + 8, $chunk_length);
            $crc = substr($content, $offset + 8 + $chunk_length, 4);
            if (!hash_equals(hash('crc32b', $type . $data), strtolower(bin2hex($crc)))) {
                return null;
            }
            $raw = substr($content, $offset, $chunk_length + 12);
            $offset += $chunk_length + 12;

            if (!$seen_header) {
                if ($type !== 'IHDR' || $chunk_length !== 13) {
                    return null;
                }
                $seen_header = true;
            } elseif ($type === 'IHDR' || $seen_end) {
                return null;
            }
            if ($type === 'IDAT') {
                $seen_data = true;
            }
            if ($type === 'IEND') {
                if ($chunk_length !== 0 || !$seen_data || $offset !== $length) {
                    return null;
                }
                $seen_end = true;
            }

            if (!self::drop_png_chunk($type, $data)) {
                $output .= $raw;
            }
        }

        return $seen_header && $seen_data && $seen_end ? $output : null;
    }

    private static function drop_png_chunk(string $type, string $data): bool
    {
        if ($type === 'tIME' || $type === 'eXIf') {
            return true;
        }
        if (!in_array($type, ['tEXt', 'zTXt', 'iTXt'], true)) {
            return false;
        }
        $separator = strpos($data, "\0");
        if ($separator === false || $separator < 1 || $separator > 79) {
            return false;
        }
        $key = strtolower(trim(substr($data, 0, $separator)));
        return in_array($key, [
            'date:create',
            'date:modify',
            'date:timestamp',
            'xml:com.adobe.xmp',
        ], true);
    }

    /**
     * Strip editor-carried EXIF/XMP and comments while preserving JFIF, ICC,
     * Adobe colour data, quantization/Huffman tables and the encoded scan.
     */
    private static function normalize_jpeg_metadata(string $content): ?string
    {
        $length = strlen($content);
        if ($length < 4 || substr($content, 0, 2) !== "\xFF\xD8" || substr($content, -2) !== "\xFF\xD9") {
            return null;
        }

        $offset = 2;
        $output = "\xFF\xD8";
        $seen_scan = false;
        while ($offset < $length) {
            if (ord($content[$offset]) !== 0xFF) {
                return null;
            }
            $marker_start = $offset;
            while ($offset < $length && ord($content[$offset]) === 0xFF) {
                $offset++;
            }
            if ($offset >= $length) {
                return null;
            }
            $marker = ord($content[$offset]);
            $offset++;
            if ($marker === 0x00 || $marker === 0xD8) {
                return null;
            }
            if ($marker === 0xD9) {
                if ($offset !== $length) {
                    return null;
                }
                $output .= substr($content, $marker_start, $offset - $marker_start);
                return $seen_scan ? $output : null;
            }
            if (($marker >= 0xD0 && $marker <= 0xD7) || $marker === 0x01) {
                $output .= substr($content, $marker_start, $offset - $marker_start);
                continue;
            }
            if ($length - $offset < 2) {
                return null;
            }
            $unpacked = unpack('nlength', substr($content, $offset, 2));
            $segment_length = is_array($unpacked) ? (int) ($unpacked['length'] ?? 0) : 0;
            if ($segment_length < 2 || $segment_length > $length - $offset) {
                return null;
            }
            $segment_end = $offset + $segment_length;
            if ($marker === 0xDA) {
                $output .= substr($content, $marker_start);
                $seen_scan = true;
                return $output;
            }
            if ($marker !== 0xE1 && $marker !== 0xFE) {
                $output .= substr($content, $marker_start, $segment_end - $marker_start);
            }
            $offset = $segment_end;
        }

        return null;
    }

    private static function quality_strategy(array $rules, string $mime): string
    {
        if ($mime === 'image/png') {
            return FB_Bonitas_Asset_Policy::QUALITY_STRATEGY_VERSION
                . ':png-alpha:pass2-scale=sqrt-ratio-0.95-clamp-0.50-0.92';
        }
        return FB_Bonitas_Asset_Policy::QUALITY_STRATEGY_VERSION
            . ':jpeg:q1=' . (int) $rules['jpeg_quality']
            . ':q2=' . (int) $rules['jpeg_second_quality']
            . ':pass2-scale=sqrt-ratio-0.95-clamp-0.50-0.92';
    }

    private static function transform_identity(
        string $asset_type,
        array $oriented_size,
        array $rules,
        string $output_mime,
        string $quality_strategy,
        bool $preserve_alpha
    ): string {
        return implode("\n", [
            'asset_type=' . sanitize_key($asset_type),
            'policy=' . FB_Bonitas_Asset_Policy::PREPARED_POLICY_VERSION,
            'oriented_width=' . (int) $oriented_size['width'],
            'oriented_height=' . (int) $oriented_size['height'],
            'max_width=' . (int) $rules['max_prepared_width'],
            'max_height=' . (int) $rules['max_prepared_height'],
            'output_mime=' . $output_mime,
            'quality_strategy=' . $quality_strategy,
            'metadata_normalizer=' . self::METADATA_NORMALIZER_VERSION,
            'preserve_alpha=' . ($preserve_alpha ? '1' : '0'),
        ]);
    }

    private static function prepared_directory(string $asset_type): array
    {
        $upload = wp_upload_dir();
        if (!is_array($upload) || !empty($upload['error']) || empty($upload['basedir']) || empty($upload['baseurl'])) {
            return [];
        }
        $base_dir = wp_normalize_path(
            trailingslashit((string) $upload['basedir'])
            . 'facturas-bonitas/assets/prepared/' . sanitize_key($asset_type)
        );
        $base_url = trailingslashit((string) $upload['baseurl'])
            . 'facturas-bonitas/assets/prepared/' . sanitize_key($asset_type);
        if (!wp_mkdir_p($base_dir)) {
            return [];
        }
        self::protect_directory($base_dir);
        return ['dir' => $base_dir, 'url' => $base_url];
    }

    private static function protect_directory(string $dir): void
    {
        $index = trailingslashit($dir) . 'index.php';
        if (!file_exists($index)) {
            @file_put_contents($index, "<?php\n// Silence is golden.\n");
        }
        $htaccess = trailingslashit($dir) . '.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Options -Indexes\n<FilesMatch \"\\.php$\">\nDeny from all\n</FilesMatch>\n");
        }
    }

    private static function temporary_path(string $dir, string $extension): string
    {
        try {
            $token = bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            $token = str_replace('.', '', uniqid('', true));
        }
        $path = trailingslashit($dir) . '.fb-v2-' . $token . '.' . $extension;
        return file_exists($path) ? '' : wp_normalize_path($path);
    }

    private static function publish_atomic(string $temporary, string $final, string $expected_hash): bool
    {
        if (self::published_hash_matches($final, $expected_hash)) {
            self::remove_file($temporary);
            return true;
        }

        if (\function_exists('link')) {
            try {
                if (@\link($temporary, $final)) {
                    $published = self::published_hash_matches($final, $expected_hash);
                    self::remove_file($temporary);
                    return $published;
                }
            } catch (\Throwable $e) {
                // Restricted hosts can expose the symbol but reject the call.
            }
            if (is_file($final)) {
                $published = self::published_hash_matches($final, $expected_hash);
                self::remove_file($temporary);
                return $published;
            }
        }

        return self::publish_with_lock($temporary, $final, $expected_hash);
    }

    private static function publish_with_lock(string $temporary, string $final, string $expected_hash): bool
    {
        if (!\function_exists('flock') || !\function_exists('rename')) {
            self::remove_file($temporary);
            return false;
        }

        $temporary_dir = wp_normalize_path((string) dirname($temporary));
        $final_dir = wp_normalize_path((string) dirname($final));
        if ($temporary_dir === '' || $temporary_dir !== $final_dir) {
            self::remove_file($temporary);
            return false;
        }

        $lock_path = trailingslashit($final_dir) . self::PUBLISH_LOCK_FILENAME;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- flock requires a native file descriptor for the shared publication lock.
        $lock = @fopen($lock_path, 'c');
        if (!is_resource($lock)) {
            self::remove_file($temporary);
            return false;
        }

        $locked = false;
        try {
            for ($attempt = 0; $attempt < self::PUBLISH_LOCK_ATTEMPTS; $attempt++) {
                try {
                    $locked = @\flock($lock, LOCK_EX | LOCK_NB);
                } catch (\Throwable $e) {
                    $locked = false;
                }
                if ($locked) {
                    break;
                }
                if (!\function_exists('usleep')) {
                    break;
                }
                @\usleep(self::PUBLISH_LOCK_DELAY_MICROSECONDS);
            }

            if (!$locked) {
                self::remove_file($temporary);
                return false;
            }

            clearstatcache(true, $final);
            if (is_file($final)) {
                $published = self::published_hash_matches($final, $expected_hash);
                self::remove_file($temporary);
                return $published;
            }

            $renamed = false;
            try {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Publish under lock without exposing a partial copy as the final asset.
                $renamed = @\rename($temporary, $final);
            } catch (\Throwable $e) {
                $renamed = false;
            }

            clearstatcache(true, $final);
            if (!$renamed && !is_file($final)) {
                self::remove_file($temporary);
                return false;
            }

            $published = self::published_hash_matches($final, $expected_hash);
            self::remove_file($temporary);
            return $published;
        } finally {
            if ($locked) {
                try {
                    @\flock($lock, LOCK_UN);
                } catch (\Throwable $e) {
                    // Closing the handle also releases the advisory lock.
                }
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the lock descriptor on every exit.
            fclose($lock);
        }
    }

    private static function published_hash_matches(string $path, string $expected_hash): bool
    {
        clearstatcache(true, $path);
        if (!is_file($path)) {
            return false;
        }
        $winner_hash = @hash_file('sha256', $path);
        return is_string($winner_hash) && hash_equals($expected_hash, $winner_hash);
    }

    private static function recovery_path(string $path): string
    {
        $dir = wp_normalize_path((string) dirname($path));
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $name = (string) pathinfo($path, PATHINFO_FILENAME);
        try {
            $token = substr(bin2hex(random_bytes(8)), 0, 12);
        } catch (\Throwable $e) {
            $token = substr(str_replace('.', '', uniqid('', true)), -12);
        }
        return trailingslashit($dir) . sanitize_file_name($name . '-recovered-' . $token . '.' . $extension);
    }

    private static function reuse_existing(
        array $base,
        string $source_sha256,
        string $prepared_identity,
        string $output_mime,
        bool $preserve_alpha,
        array $rules,
        array $destination
    ): array {
        if (($base['prepared_policy_version'] ?? '') !== FB_Bonitas_Asset_Policy::PREPARED_POLICY_VERSION
            || ($base['source_sha256'] ?? '') !== $source_sha256
            || ($base['prepared_identity'] ?? '') !== $prepared_identity
        ) {
            return [];
        }
        $path = isset($base['prepared_path']) && is_string($base['prepared_path']) ? $base['prepared_path'] : '';
        $expected_hash = self::hash_value((string) ($base['prepared_sha256'] ?? ''));
        if ($expected_hash === '') {
            return [];
        }
        $validation = self::validate_prepared_file(
            $path,
            $rules,
            $output_mime,
            $preserve_alpha,
            $expected_hash,
            (string) $destination['dir']
        );
        if (empty($validation['ok'])) {
            return [];
        }
        $base['status'] = 'ready';
        $base['prepared'] = true;
        $base['prepared_url'] = self::prepared_url_from_path($path, (string) $destination['dir'], (string) $destination['url']);
        $base['url'] = $base['prepared_url'];
        $base['has_url'] = true;
        $base['extension'] = self::extension_for_mime($output_mime);
        $base['prepared_width'] = (int) $validation['width'];
        $base['prepared_height'] = (int) $validation['height'];
        $base['prepared_size_bytes'] = (int) $validation['bytes'];
        $base['prepared_mime'] = $output_mime;
        $base['warnings'] = array_values(array_unique((array) $base['warnings']));
        $base['errors'] = [];
        return $base;
    }

    private static function ready_asset(array $base, array $prepared): array
    {
        if (!empty($base['url'])) {
            $base['original_url'] = $base['url'];
        }
        $base['status'] = 'ready';
        $base['prepared'] = true;
        $base['prepared_path'] = wp_normalize_path((string) $prepared['path']);
        $base['prepared_url'] = (string) $prepared['url'];
        $base['url'] = $base['prepared_url'];
        $base['has_url'] = true;
        $base['extension'] = self::extension_for_mime((string) $prepared['mime']);
        $base['prepared_width'] = (int) $prepared['width'];
        $base['prepared_height'] = (int) $prepared['height'];
        $base['prepared_size_bytes'] = (int) $prepared['bytes'];
        $base['prepared_policy_version'] = FB_Bonitas_Asset_Policy::PREPARED_POLICY_VERSION;
        $base['source_sha256'] = (string) $prepared['source_sha256'];
        $base['prepared_identity'] = (string) $prepared['prepared_identity'];
        $base['prepared_sha256'] = (string) $prepared['prepared_sha256'];
        $base['prepared_mime'] = (string) $prepared['mime'];
        $base['prepared_passes'] = (int) $prepared['passes'];
        $base['alpha_preserved'] = !empty($prepared['alpha_preserved']);
        $base['orientation_applied'] = (int) $prepared['orientation_applied'];
        $base['quality_strategy'] = (string) $prepared['quality_strategy'];
        $base['warnings'] = array_values(array_unique((array) $base['warnings']));
        $base['errors'] = [];
        return $base;
    }

    private static function validate_prepared_file(
        string $path,
        array $rules,
        string $expected_mime,
        bool $expected_alpha,
        string $expected_hash,
        string $prepared_root
    ): array {
        $real = $path !== '' ? realpath($path) : false;
        $root = $prepared_root !== '' ? realpath($prepared_root) : false;
        if (!is_string($real) || !is_string($root) || !is_file($real) || !is_readable($real) || is_link($real)) {
            return ['ok' => false, 'error' => 'prepared_path_invalid'];
        }
        $root = rtrim(wp_normalize_path($root), '/') . '/';
        $real = wp_normalize_path($real);
        if (strpos($real . '/', $root) !== 0) {
            return ['ok' => false, 'error' => 'prepared_path_invalid'];
        }
        $bytes = (int) filesize($real);
        if ($bytes < 1 || $bytes > (int) $rules['hard_max_prepared_bytes']) {
            return ['ok' => false, 'error' => 'prepared_hard_limit_exceeded'];
        }
        $image = @getimagesize($real);
        if (!is_array($image) || empty($image[0]) || empty($image[1]) || empty($image['mime'])) {
            return ['ok' => false, 'error' => 'prepared_decode_failed'];
        }
        $mime = strtolower((string) $image['mime']);
        $extension = strtolower((string) pathinfo($real, PATHINFO_EXTENSION));
        if ($mime !== $expected_mime || !self::extension_matches_mime($extension, $mime)) {
            return ['ok' => false, 'error' => 'prepared_mime_mismatch'];
        }
        if ((int) $image[0] > (int) $rules['max_prepared_width']
            || (int) $image[1] > (int) $rules['max_prepared_height']
        ) {
            return ['ok' => false, 'error' => 'prepared_dimensions_exceeded'];
        }
        if (!is_object(self::open_editor($real))) {
            return ['ok' => false, 'error' => 'prepared_decode_failed'];
        }
        $alpha = self::detect_alpha($real, $mime);
        if (empty($alpha['ok']) || (bool) $alpha['has_alpha'] !== $expected_alpha) {
            return ['ok' => false, 'error' => 'prepared_alpha_mismatch'];
        }
        $hash = hash_file('sha256', $real);
        if (!is_string($hash) || ($expected_hash !== '' && !hash_equals($expected_hash, $hash))) {
            return ['ok' => false, 'error' => 'prepared_hash_mismatch'];
        }
        return [
            'ok' => true,
            'path' => $real,
            'bytes' => $bytes,
            'width' => (int) $image[0],
            'height' => (int) $image[1],
            'mime' => $mime,
            'sha256' => $hash,
        ];
    }

    private static function is_upload_file(string $path): bool
    {
        $real = realpath($path);
        $upload = function_exists('wp_upload_dir') ? wp_upload_dir() : [];
        $base = isset($upload['basedir']) && is_string($upload['basedir']) ? realpath($upload['basedir']) : false;
        if (!is_string($real) || !is_string($base)) {
            return false;
        }
        $real = wp_normalize_path($real);
        $base = rtrim(wp_normalize_path($base), '/') . '/';
        return strpos($real . '/', $base) === 0;
    }

    private static function extension_matches_mime(string $extension, string $mime): bool
    {
        $allowed = [
            'image/jpeg' => ['jpg', 'jpeg'],
            'image/png' => ['png'],
            'image/webp' => ['webp'],
        ];
        return isset($allowed[$mime]) && in_array(strtolower($extension), $allowed[$mime], true);
    }

    private static function extension_for_mime(string $mime): string
    {
        return $mime === 'image/png' ? 'png' : 'jpg';
    }

    private static function hash_value(string $value): string
    {
        $value = strtolower(trim($value));
        if (strpos($value, self::HASH_PREFIX) === 0) {
            $value = substr($value, strlen(self::HASH_PREFIX));
        }
        return preg_match('/^[a-f0-9]{64}$/', $value) === 1 ? $value : '';
    }

    private static function remove_file(string $path): void
    {
        if ($path !== '' && is_file($path)) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
            $filesystem = new \WP_Filesystem_Direct(null);
            $filesystem->delete($path, false, 'f');
        }
    }

    private static function prepared_url_from_path(string $path, string $dir, string $url): string
    {
        $relative = ltrim(str_replace(trailingslashit($dir), '', wp_normalize_path($path)), '/');
        return trailingslashit($url) . str_replace('\\', '/', $relative);
    }
}
