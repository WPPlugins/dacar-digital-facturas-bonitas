<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Durable document files kept outside the web server's document tree. */
final class FB_Private_PDF_Storage
{
    private const OPTION = 'dacar_fb_private_pdf_storage_v1';
    private const FILES_PER_PASS = 25;

    public static function legacy_root(string $kind): string
    {
        $uploads = wp_upload_dir(null, false);
        if (!empty($uploads['error']) || empty($uploads['basedir']) || !is_string($uploads['basedir'])) {
            return '';
        }
        return rtrim(wp_normalize_path($uploads['basedir']), '/') . '/facturas-bonitas/' . $kind;
    }

    /** Revisit legacy directories on boot, including after an interrupted move. */
    public static function migrate_existing(): void
    {
        foreach (['invoices', 'courtesy'] as $kind) {
            $legacy = self::legacy_root($kind);
            if ($legacy !== '' && (is_dir($legacy) || is_link($legacy))) {
                self::root($kind, true);
            }
        }
    }

    public static function root(string $kind, bool $write = false): string
    {
        $site = self::site_directory($write);
        if ($site === '') {
            return '';
        }
        $target = $site . '/' . $kind;
        if (!$write) {
            return self::existing_directory($target) ? $target : '';
        }

        $legacy = self::legacy_root($kind);
        if ($legacy === '') {
            return '';
        }
        $lock_path = $site . '/.' . $kind . '.lock';
        if (is_link($lock_path)) {
            return '';
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A local descriptor is required for inter-process migration locking.
        $lock = @fopen($lock_path, 'c');
        if ($lock === false) {
            return '';
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return '';
            }
            clearstatcache();
            if (is_link($target) || is_link($legacy)) {
                return '';
            }
            if (is_dir($legacy) && !file_exists($target) && self::same_device($legacy, $site)) {
                // A directory rename on the same filesystem preserves the exact inodes and takes all old paths out of HTTP at once.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- The migration needs same-device atomicity, not a filesystem API copy fallback.
                if (@rename($legacy, $target)) {
                    return self::existing_directory($target) ? $target : '';
                }
            }
            if (!self::make_directory($target)) {
                return '';
            }
            $remaining = self::FILES_PER_PASS;
            return !is_dir($legacy) || self::merge_legacy($legacy, $target, $remaining) ? $target : '';
        } finally {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Releases the local migration lock.
            fclose($lock);
        }
    }

    /** Accept legacy metadata only by its original relative path within this site's custody. */
    public static function relocated_path(string $path, string $kind): string
    {
        $target = self::root($kind);
        if ($target === '') {
            return '';
        }
        $legacy = self::legacy_root($kind);
        $path = wp_normalize_path($path);
        if ($legacy === '' || !self::inside($path, $legacy) || $path === $legacy) {
            return $path;
        }
        $relative = substr($path, strlen($legacy) + 1);
        return preg_match('#(?:^|/)\.{1,2}(?:/|$)#D', $relative) ? '' : $target . '/' . $relative;
    }

    public static function notice(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'facturas-bonitas') === false) {
            return;
        }
        if (self::root('invoices', true) !== '' && self::root('courtesy', true) !== '') {
            return;
        }
        echo '<div class="notice notice-error"><p>';
        echo esc_html_x('Private PDF storage is unavailable or the transfer of existing files is incomplete. Ask your hosting administrator to check the private directory before retrying document generation.', 'plugin interface', 'dacar-digital-facturas-bonitas');
        echo '</p></div>';
    }

    private static function site_directory(bool $create): string
    {
        $record = get_option(self::OPTION, []);
        $record = is_array($record) ? $record : [];
        $server_root = '';
        if (isset($_SERVER['DOCUMENT_ROOT']) && is_string($_SERVER['DOCUMENT_ROOT'])) {
            $server_root = sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT']));
            if (wp_slash($server_root) !== $_SERVER['DOCUMENT_ROOT']) {
                return '';
            }
            $server_root = wp_normalize_path($server_root);
        }
        $public = $server_root !== '' ? @realpath($server_root) : false;
        if ($server_root !== '' && $public === false) {
            return '';
        }
        $public = $public !== false ? wp_normalize_path($public) : '';
        $recorded_public = (string) ($record['document_root'] ?? '');
        $known_public = $public !== '' ? $public : $recorded_public;
        $configured = defined('DACAR_FB_PRIVATE_PDF_DIR') ? DACAR_FB_PRIVATE_PDF_DIR : '';
        if (!is_string($configured)) {
            return '';
        }
        $candidate = $configured !== '' ? $configured : (string) ($record['base'] ?? '');
        if ($candidate === '' && $known_public !== '') {
            $candidate = dirname($known_public) . '/.dacar-facturas-bonitas';
        }
        $base = self::canonical_base($candidate);
        if ($base === '' || (isset($record['base']) && $record['base'] !== $base)
            || !self::outside_public($base, [$public, $recorded_public])) {
            return '';
        }
        if (!isset($record['site_key'])) {
            if (!$create || !self::make_directory($base)) {
                return '';
            }
            try {
                $site_key = bin2hex(random_bytes(16));
            } catch (\Exception $error) {
                return '';
            }
            $candidate_record = ['base' => $base, 'site_key' => $site_key, 'document_root' => $known_public];
            if (add_option(self::OPTION, $candidate_record, '', false)) {
                $record = $candidate_record;
            } else {
                $record = get_option(self::OPTION, []);
            }
        }
        if (!is_array($record) || ($record['base'] ?? '') !== $base
            || !is_string($record['site_key'] ?? null) || !preg_match('/^[a-f0-9]{32}$/D', $record['site_key'])) {
            return '';
        }
        $site = $base . '/' . $record['site_key'];
        $ready = $create ? self::make_directory($site) : self::existing_directory($site);
        return $ready ? $site : '';
    }

    private static function canonical_base(string $path): string
    {
        $path = rtrim(wp_normalize_path($path), '/');
        if (!preg_match('#^(?:/|[A-Za-z]:/)#', $path) || strpos($path, "\0") !== false
            || preg_match('#(?:^|/)\.{1,2}(?:/|$)#D', $path) || @is_link($path)) {
            return '';
        }
        $parent = @realpath(dirname($path));
        if ($parent === false) {
            return '';
        }
        return rtrim(wp_normalize_path($parent), '/') . '/' . basename($path);
    }

    private static function outside_public(string $base, array $document_roots): bool
    {
        $uploads = wp_upload_dir(null, false);
        foreach (array_merge($document_roots, [ABSPATH, WP_CONTENT_DIR, $uploads['basedir'] ?? '']) as $dir) {
            if (!is_string($dir) || $dir === '') {
                continue;
            }
            $real = @realpath($dir);
            foreach ([$dir, $real] as $path) {
                if (!is_string($path) || $path === '') {
                    continue;
                }
                $path = rtrim(wp_normalize_path($path), '/');
                if ($path === '' || self::inside($base, $path) || self::inside($path, $base)) {
                    return false;
                }
            }
        }
        return true;
    }

    private static function inside(string $path, string $root): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        return $path === $root || strpos($path, $root . '/') === 0;
    }

    private static function existing_directory(string $dir): bool
    {
        $real = @realpath($dir);
        return $real !== false && wp_normalize_path($real) === $dir && is_dir($dir);
    }

    private static function make_directory(string $dir): bool
    {
        if (!self::existing_directory($dir) && (!file_exists($dir) && !is_link($dir))) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create with mode 0700 in a validated non-public parent.
            @mkdir($dir, 0700);
        }
        return self::existing_directory($dir) && wp_is_writable($dir);
    }

    private static function same_device(string $source, string $target_dir): bool
    {
        $from = @stat($source);
        $to = @stat($target_dir);
        return is_array($from) && is_array($to) && $from['dev'] === $to['dev'];
    }

    private static function merge_legacy(string $source, string $target, int &$remaining): bool
    {
        try {
            foreach (new \FilesystemIterator($source, \FilesystemIterator::SKIP_DOTS) as $entry) {
                $name = $entry->getFilename();
                if (in_array($name, ['.htaccess', 'index.php', 'web.config'], true)) {
                    continue;
                }
                $destination = $target . '/' . $name;
                if ($entry->isLink() || is_link($destination)) {
                    return false;
                }
                if ($entry->isDir()) {
                    if (!self::make_directory($destination) || !self::merge_legacy($entry->getPathname(), $destination, $remaining)) {
                        return false;
                    }
                    continue;
                }
                if ($remaining <= 0 || !$entry->isFile() || !self::move_file($entry->getPathname(), $destination)) {
                    return false;
                }
                $remaining--;
            }
        } catch (\UnexpectedValueException $error) {
            return false;
        }
        return true;
    }

    /** A crash before source removal leaves a verified duplicate to reconcile on the next pass. */
    private static function move_file(string $source, string $destination): bool
    {
        $sha = @hash_file('sha256', $source);
        $size = @filesize($source);
        $mtime = @filemtime($source);
        if (!is_string($sha) || $size === false || $mtime === false) {
            return false;
        }
        if (!file_exists($destination)) {
            $temp = dirname($destination) . '/.fb-transfer-' . hash('sha256', basename($destination));
            if (is_link($temp) || (file_exists($temp) && !is_file($temp))) {
                return false;
            }
            try {
                require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
                require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
                $filesystem = new \WP_Filesystem_Direct(null);
                if (!@copy($source, $temp) || !$filesystem->touch($temp, $mtime, $mtime)
                    || !self::matches($temp, $sha, $size)) {
                    return false;
                }
                // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- The verified destination must become visible in one step.
                if (!@rename($temp, $destination)) {
                    return false;
                }
                $temp = '';
            } finally {
                if ($temp !== '') {
                    wp_delete_file($temp);
                }
            }
        }
        if (!self::matches($destination, $sha, $size) || !self::matches($source, $sha, $size)) {
            return false;
        }
        wp_delete_file($source);
        clearstatcache(true, $source);
        return !file_exists($source);
    }

    private static function matches(string $path, string $sha, int $size): bool
    {
        return !is_link($path) && is_file($path) && @filesize($path) === $size && @hash_file('sha256', $path) === $sha;
    }
}

