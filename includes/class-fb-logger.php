<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FB_Logger
 *
 * PII-free logger stored in a private, non-public directory.
 */
class FB_Logger {

    private const MAX_SIZE = 1048576; // 1 MB
    private const MAX_LINE = 2000;
    private const RETENTION_DAYS = 14;
    private const GATE_ALLOWED_KEYS = ['action', 'result', 'order_id', 'error_code', 'timestamp'];

    private static $resolved_dir = null;

    public static function log($level, $message, array $context = [])
    {
        $log_dir = self::resolve_log_dir();
        if ($log_dir === '') {
            return;
        }

        $log_file = self::get_log_path();
        $event = self::normalize_event($message, $context);
        $line = self::format_line($level, $event, $context);

        try {
            if (!file_exists($log_file)) {
                @file_put_contents($log_file, self::format_line('INFO', 'logger_initialized', []), FILE_APPEND | LOCK_EX);
            }
            if (file_exists($log_file) && filesize($log_file) >= self::MAX_SIZE) {
                self::move_file($log_file, $log_file . '.1');
            }
            @file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);
            self::purge_old_logs($log_dir);
        } catch (\Throwable $e) {
            return;
        }
    }

    /**
     * Gate logger (raw, single-line) for Fase 0.5 evidence.
     * Writes to fb-gate-0-5.log in the same private log directory.
     */
    public static function gate_log($message)
    {
        if (!self::is_debug_enabled()) {
            return;
        }

        $log_dir = self::resolve_log_dir();
        if ($log_dir === '') {
            return;
        }

        $parsed = self::parse_gate_message($message);
        if (empty($parsed['event'])) {
            return;
        }

        $path = self::get_gate_log_path();
        $final = self::format_line('DEBUG', $parsed['event'], $parsed['context']);
        @file_put_contents($path, $final, FILE_APPEND | LOCK_EX);
    }

    public static function get_log_path()
    {
        $log_dir = self::resolve_log_dir();
        return $log_dir !== '' ? $log_dir . DIRECTORY_SEPARATOR . 'fb-log.txt' : '';
    }

    public static function get_gate_log_path()
    {
        $log_dir = self::resolve_log_dir();
        return $log_dir !== '' ? $log_dir . DIRECTORY_SEPARATOR . 'fb-gate-0-5.log' : '';
    }

    private static function format_line($level, $event, array $context = [])
    {
        $safe_level = self::normalize_level($level);
        $safe_event = self::normalize_event($event, $context);
        $safe_context = self::sanitize_context($context);
        $context_parts = [];

        foreach ($safe_context as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $context_parts[] = $key . '=' . $value;
        }

        $line = '[' . gmdate('Y-m-d H:i:s') . '] ' . $safe_level . ' ' . $safe_event;
        if (!empty($context_parts)) {
            $line .= ' ' . implode(' ', $context_parts);
        }

        if (strlen($line) > self::MAX_LINE) {
            $line = substr($line, 0, self::MAX_LINE) . '...';
        }

        return $line . "\n";
    }

    private static function sanitize_context(array $context)
    {
        $allowed = [
            'action',
            'result',
            'order_id',
            'order_number',
            'status',
            'mode',
            'template_slug',
            'template_origin',
            'render_mode',
            'origin',
            'http_code',
            'duration_ms',
            'retry_count',
            'backend',
            'job_id',
            'attempt',
            'error_code',
            'file_basename',
            'timestamp',
        ];

        return self::sanitize_context_with_whitelist($context, $allowed);
    }

    private static function sanitize_context_with_whitelist(array $context, array $allowed)
    {
        $safe = [];
        foreach ($context as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            $key_norm = strtolower(trim($key));
            if ($key_norm === 'file') {
                $key_norm = 'file_basename';
            }
            if (!in_array($key_norm, $allowed, true)) {
                continue;
            }
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $safe[$key_norm] = self::sanitize_value($key_norm, $value);
        }

        return $safe;
    }

    private static function sanitize_value($key, $value)
    {
        if (in_array($key, ['order_id', 'attempt', 'timestamp', 'http_code', 'duration_ms', 'retry_count'], true)) {
            return (string) absint($value);
        }

        if ($key === 'file_basename') {
            return self::sanitize_file_basename($value);
        }

        $safe = self::sanitize_token((string) $value);
        if ($key === 'order_number') {
            return substr($safe, 0, 32);
        }

        return substr($safe, 0, 64);
    }

    private static function sanitize_file_basename($value)
    {
        $base = basename((string) $value);
        $base = str_replace(["\0", "\r", "\n"], '', $base);
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base);
        $base = trim((string) $base, '._-');

        if ($base === '') {
            return '';
        }

        return substr($base, 0, 120);
    }

    private static function sanitize_token($value)
    {
        $safe = wp_strip_all_tags((string) $value);
        $safe = str_replace(["\r\n", "\r", "\n"], ' ', $safe);
        $safe = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '', $safe);
        $safe = preg_replace('/\+?\d[\d\s().-]{6,}\d/', '', $safe);
        $safe = preg_replace('/\b[A-Z]{2}\d{2}[A-Z0-9]{11,30}\b/', '', $safe);
        $safe = preg_replace('#([A-Z]:\\\\|/)[^\\s]+#', '', $safe);
        $safe = strtolower($safe);
        $safe = preg_replace('/[^a-z0-9._-]+/', '_', $safe);
        $safe = trim($safe, '_');

        return $safe;
    }

    private static function normalize_level($level)
    {
        $level = strtoupper(self::sanitize_token($level));
        if ($level === '') {
            $level = 'INFO';
        }
        if (!in_array($level, ['INFO', 'WARN', 'ERROR', 'DEBUG'], true)) {
            $level = 'INFO';
        }
        return $level;
    }

    private static function normalize_event($event, array $context = [])
    {
        $event = self::sanitize_token($event);
        if ($event === '') {
            $event = 'event';
        }

        return self::canonicalize_event($event, $context);
    }

    private static function canonicalize_event($event, array $context = [])
    {
        $result = isset($context['result']) ? self::sanitize_token((string) $context['result']) : '';
        $error_code = isset($context['error_code']) ? self::sanitize_token((string) $context['error_code']) : '';

        if ($event === 'download_invoice') {
            if ($result === 'ok' || $result === 'success') {
                return 'download_ok';
            }
            if ($result === 'forbidden') {
                return 'download_forbidden';
            }
            if ($result === 'not_found') {
                return 'download_not_found';
            }
        }

        if ($event === 'storage_error') {
            if (in_array($error_code, ['unsafe_target_path', 'invalid_filename', 'write_outside_root'], true)) {
                return 'path_invalid';
            }
            if (in_array($error_code, ['invoices_root_missing', 'mkdir_failed', 'invalid_dest_dir', 'not_writable', 'pdf_write_failed'], true)) {
                return 'storage_save_fail';
            }
        }

        if ($event === 'storage_warning' && in_array($error_code, ['pdf_delete_failed', 'orphan_delete_failed'], true)) {
            return 'version_fail';
        }

        return $event;
    }

    private static function is_debug_enabled()
    {
        return (defined('FB_DEBUG') && FB_DEBUG) || (defined('WP_DEBUG') && WP_DEBUG);
    }

    private static function parse_gate_message($message)
    {
        $line = trim((string) $message);
        if ($line === '') {
            return ['event' => '', 'context' => []];
        }

        $line = str_replace(["\r", "\n"], ' ', $line);
        preg_match_all('/([a-z_]+)=([^\\s]+)/i', $line, $matches, PREG_SET_ORDER);

        $raw = [];
        foreach ($matches as $match) {
            $raw[strtolower((string) $match[1])] = (string) $match[2];
        }

        $step = isset($raw['step']) ? self::sanitize_token($raw['step']) : '';
        $order_id = isset($raw['order']) ? absint($raw['order']) : (isset($raw['order_id']) ? absint($raw['order_id']) : 0);
        $error_code = isset($raw['error_code']) ? self::sanitize_token($raw['error_code']) : '';
        $meta_written = isset($raw['meta_written']) ? self::sanitize_token($raw['meta_written']) : '';
        $exists = isset($raw['exists']) ? absint($raw['exists']) : 0;
        $readable = isset($raw['readable']) ? absint($raw['readable']) : 0;

        $event = '';
        $result = '';

        if ($step === 'storage_save') {
            $event = ($exists === 1 && $readable === 1 && $meta_written !== '') ? 'storage_save_ok' : 'storage_save_fail';
            $result = $event === 'storage_save_ok' ? 'ok' : 'fail';
        } elseif ($step === 'storage_ensure_registered') {
            $event = $meta_written !== '' ? 'storage_ensure_registered_ok' : 'storage_ensure_registered_fail';
            $result = $event === 'storage_ensure_registered_ok' ? 'ok' : 'fail';
        } elseif ($step === 'download_resolve') {
            $event = ($exists === 1 && $readable === 1) ? 'download_ok' : 'path_invalid';
            $result = $event === 'download_ok' ? 'ok' : 'fail';
        } else {
            return ['event' => '', 'context' => []];
        }

        $context = [
            'action' => $step,
            'result' => $result,
            'order_id' => $order_id,
            'error_code' => $error_code,
            'timestamp' => time(),
        ];

        return [
            'event' => $event,
            'context' => self::sanitize_context_with_whitelist($context, self::GATE_ALLOWED_KEYS),
        ];
    }

    private static function resolve_log_dir()
    {
        if (self::$resolved_dir !== null) {
            return self::$resolved_dir;
        }

        if (!function_exists('wp_upload_dir')) {
            self::$resolved_dir = '';
            return '';
        }

        $uploads = wp_upload_dir(null, false);
        if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['basedir']) || !is_string($uploads['basedir'])) {
            self::$resolved_dir = '';
            return '';
        }

        $base = trim($uploads['basedir']);
        if ($base === '') {
            self::$resolved_dir = '';
            return '';
        }

        $dir = rtrim($base, '/\\') . '/facturas-bonitas/logs';
        if (!is_dir($dir) && !wp_mkdir_p($dir)) {
            self::$resolved_dir = '';
            return '';
        }

        $base_real = realpath($base);
        $dir_real = realpath($dir);
        if (!$base_real || !$dir_real || !wp_is_writable($dir_real)) {
            self::$resolved_dir = '';
            return '';
        }

        $base_real = rtrim(self::normalize_path($base_real), '/') . '/';
        $dir_real = rtrim(self::normalize_path($dir_real), '/') . '/';
        if (strpos($dir_real, $base_real) !== 0 || !self::ensure_protection_files(rtrim($dir_real, '/'))) {
            self::$resolved_dir = '';
            return '';
        }

        self::$resolved_dir = rtrim($dir_real, '/');
        return self::$resolved_dir;
    }

    private static function ensure_protection_files(string $dir): bool
    {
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

    private static function normalize_path(string $path): string
    {
        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }

    private static function purge_old_logs($log_dir)
    {
        $max_age = time() - (self::RETENTION_DAYS * 86400);
        $candidates = [
            $log_dir . DIRECTORY_SEPARATOR . 'fb-log.txt',
            $log_dir . DIRECTORY_SEPARATOR . 'fb-log.txt.1',
            $log_dir . DIRECTORY_SEPARATOR . 'fb-gate-0-5.log',
        ];
        foreach ($candidates as $path) {
            if (file_exists($path)) {
                $mtime = @filemtime($path);
                if ($mtime && $mtime < $max_age) {
                    wp_delete_file($path);
                }
            }
        }
    }

    private static function move_file($source, $destination)
    {
        global $wp_filesystem;

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (!WP_Filesystem() || !$wp_filesystem) {
            return false;
        }

        return $wp_filesystem->move($source, $destination, true);
    }
}
