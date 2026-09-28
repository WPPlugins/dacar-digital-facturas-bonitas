<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Storage {

    private const RANDOM_NAME_BYTES = 16;
    private const RANDOM_NAME_ATTEMPTS = 5;

    public static function save($pdf_binary, $order_id)
    {
        return self::save_binary($pdf_binary, $order_id, '_dacar_fb_invoice_path', self::get_invoices_root());
    }

    public static function save_courtesy_document($pdf_binary, $order_id)
    {
        return self::save_binary($pdf_binary, $order_id, '_dacar_fb_courtesy_document_path', self::get_courtesy_documents_root());
    }

    public static function ensure_registered($order_id)
    {
        $path = class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            ? FB_Order_Meta::get($order_id, '_dacar_fb_invoice_path', true, '')
            : '';
        return self::resolve_invoice_path($path);
    }

    public static function resolve_invoice_path($path)
    {
        return self::normalize_and_validate($path, self::get_invoices_root());
    }

    public static function resolve_courtesy_document_path($path)
    {
        return self::normalize_and_validate($path, self::get_courtesy_documents_root());
    }

    public static function resolve_bunker_invoice_path($path)
    {
        return self::resolve_invoice_path($path);
    }

    public static function normalize_and_validate($path, $root = '')
    {
        $path = is_string($path) ? trim($path) : '';
        if ($path === '') {
            return '';
        }

        $root = $root !== '' ? $root : self::get_invoices_root();
        if (!is_string($root) || trim($root) === '') {
            return '';
        }
        $root_real = realpath($root);
        $path_real = realpath($path);

        if (!$root_real || !$path_real) {
            return '';
        }

        $root_real = self::normalize_path($root_real);
        $path_real = self::normalize_path($path_real);

        if (strpos($path_real, rtrim($root_real, '/') . '/') !== 0) {
            return '';
        }

        return is_file($path_real) && is_readable($path_real) ? $path_real : '';
    }

    public static function is_safe_path($path)
    {
        return self::normalize_and_validate($path, self::get_invoices_root()) !== ''
            || self::normalize_and_validate($path, self::get_courtesy_documents_root()) !== '';
    }

    public static function get_invoices_root()
    {
        return self::uploads_root('facturas-bonitas/invoices');
    }

    public static function get_legacy_invoices_root()
    {
        return self::get_invoices_root();
    }

    public static function get_bunker_invoices_root()
    {
        return self::get_invoices_root();
    }

    public static function get_courtesy_documents_root()
    {
        return self::uploads_root('facturas-bonitas/courtesy');
    }

    public static function get_bunker_courtesy_documents_root()
    {
        return self::get_courtesy_documents_root();
    }

    private static function save_binary($pdf_binary, $order_id, string $meta_key, string $root)
    {
        $order_id = absint($order_id);
        if ($order_id <= 0 || !is_string($pdf_binary) || $pdf_binary === '') {
            return false;
        }

        if (!self::ensure_directory($root)) {
            return false;
        }

        $filename = self::secure_pdf_filename($root);
        if ($filename === '') {
            return false;
        }
        $target = rtrim($root, '/\\') . '/' . $filename;
        if (file_put_contents($target, $pdf_binary) === false) {
            return false;
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            FB_Order_Meta::set($order_id, $meta_key, $target);
        }

        return $target;
    }

    private static function uploads_root(string $relative): string
    {
        $base = self::uploads_basedir();
        $relative = trim($relative, '/\\');
        if ($base === '' || $relative === '' || strpos($relative, '..') !== false) {
            return '';
        }

        return rtrim($base, '/\\') . '/' . $relative;
    }

    private static function ensure_directory(string $dir): bool
    {
        $dir = trim($dir);
        if ($dir === '') {
            return false;
        }

        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            return false;
        }

        $base_real = realpath(self::uploads_basedir());
        $dir_real = realpath($dir);
        if (!$base_real || !$dir_real || !wp_is_writable($dir_real)) {
            return false;
        }

        $base_real = rtrim(self::normalize_path($base_real), '/') . '/';
        $dir_real = rtrim(self::normalize_path($dir_real), '/') . '/';
        if (strpos($dir_real, $base_real) !== 0) {
            return false;
        }

        return self::ensure_protection_files(rtrim($dir_real, '/'));
    }

    private static function ensure_protection_files(string $dir): bool
    {
        if (!is_dir($dir) || !wp_is_writable($dir)) {
            return false;
        }

        $files = [
            '.htaccess' => [
                "# BEGIN DACAR Facturas Bonitas\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n# END DACAR Facturas Bonitas\n",
                '/(?:Require\s+all\s+denied|Order\s+allow\s*,\s*deny[\s\S]*Deny\s+from\s+all|Deny\s+from\s+all[\s\S]*Order\s+allow\s*,\s*deny)/i',
            ],
            'web.config' => [
                "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <deny users=\"*\" />\n      </authorization>\n    </security>\n  </system.webServer>\n</configuration>\n",
                '/<deny\s+users\s*=\s*[\"\']\*[\"\']\s*\/?\s*>/i',
            ],
            'index.php' => [
                "<?php\n// Silence is golden.\n",
                '/^\s*<\?php\b(?![\s\S]*\b(?:echo|print|printf|var_dump)\b)/i',
            ],
        ];

        foreach ($files as $name => $definition) {
            $path = rtrim($dir, '/\\') . '/' . $name;
            if (file_exists($path)) {
                $content = is_readable($path) ? file_get_contents($path) : false;
                if (!is_string($content) || preg_match($definition[1], $content) !== 1) {
                    return false;
                }
                continue;
            }

            if (file_put_contents($path, $definition[0], LOCK_EX) === false) {
                return false;
            }
        }

        return true;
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

        $base = trim($uploads['basedir']);
        if ($base === '') {
            return '';
        }

        return rtrim(self::normalize_path($base), '/');
    }

    private static function secure_pdf_filename(string $dir): string
    {
        for ($attempt = 0; $attempt < self::RANDOM_NAME_ATTEMPTS; $attempt++) {
            try {
                $filename = bin2hex(random_bytes(self::RANDOM_NAME_BYTES)) . '.pdf';
            } catch (\Throwable $e) {
                return '';
            }

            if (!file_exists(rtrim($dir, '/\\') . '/' . $filename)) {
                return $filename;
            }
        }

        return '';
    }

    private static function normalize_path(string $path): string
    {
        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }
}
