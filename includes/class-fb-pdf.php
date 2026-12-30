<?php
namespace DacarDigital\FacturasBonitas;

use Dompdf\Dompdf;
use Dompdf\Options;


if (!defined('ABSPATH')) {
    exit;
}

/**
 * FB_PDF
 *
 * Genera el PDF desde HTML usando Dompdf
 */
class FB_PDF {

    /**
     * Genera PDF y devuelve su contenido en binario
     */
    public static function generate($html, $order_id)
    {
        if (empty($html)) {
            return false;
        }

        if (!class_exists(\Dompdf\Dompdf::class)) {
            $vendor = DACAR_FACTURAS_BONITAS_PATH . 'vendor/autoload.php';
            if (file_exists($vendor)) {
                require_once $vendor;
            } else {
                return false;
            }
        }
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        // Remote disabled for templates.
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $font_cache = self::font_cache_dir();
        if ($font_cache === '') {
            return false;
        }
        $chroot = self::chroot_paths();
        if (empty($chroot)) {
            return false;
        }
        $options->set('chroot', $chroot);
        $options->set('fontCache', $font_cache);
        $options->set('fontDir', $font_cache);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return $dompdf->output();
    }

    /**
     * Keep Dompdf runtime metrics outside the immutable plugin vendor tree.
     */
    private static function font_cache_dir()
    {
        $base_dir = self::uploads_basedir();
        if ($base_dir === '') {
            return '';
        }

        $cache_dir = rtrim($base_dir, '/\\') . '/facturas-bonitas/dompdf-cache';
        if (!is_dir($cache_dir)) {
            $created = wp_mkdir_p($cache_dir);

            if (!$created && !is_dir($cache_dir)) {
                return '';
            }
        }

        if (!wp_is_writable($cache_dir)) {
            return '';
        }

        $resolved = realpath($cache_dir);
        $base_real = realpath($base_dir);
        if ($resolved === false || $base_real === false) {
            return '';
        }

        $resolved_normalized = rtrim(self::normalize_path($resolved), '/') . '/';
        $base_normalized = rtrim(self::normalize_path($base_real), '/') . '/';
        return strpos($resolved_normalized, $base_normalized) === 0 ? rtrim($resolved_normalized, '/') : '';
    }

    private static function chroot_paths(): array
    {
        $uploads = self::uploads_basedir();
        $plugin = defined('DACAR_FACTURAS_BONITAS_PATH') ? realpath(DACAR_FACTURAS_BONITAS_PATH) : false;
        $uploads_real = $uploads !== '' ? realpath($uploads) : false;
        if ($plugin === false || $uploads_real === false) {
            return [];
        }

        return array_values(array_unique([
            rtrim(self::normalize_path($plugin), '/'),
            rtrim(self::normalize_path($uploads_real), '/'),
        ]));
    }

    private static function uploads_basedir(): string
    {
        if (!function_exists('wp_upload_dir')) {
            return '';
        }

        $uploads = wp_upload_dir(null, false);
        if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['basedir']) || !is_string($uploads['basedir'])) {
            return '';
        }

        $base_dir = trim($uploads['basedir']);
        if ($base_dir === '') {
            return '';
        }

        return rtrim(self::normalize_path($base_dir), '/');
    }

    private static function normalize_path(string $path): string
    {
        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }
}
