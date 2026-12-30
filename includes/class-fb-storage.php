<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Storage {

    private const MAX_VERSIONS = 3;
    private const REMOTE_PDF_MAX_BYTES = 10485760;
    private const RANDOM_NAME_BYTES = 16;
    private const RANDOM_NAME_ATTEMPTS = 5;

    public static function save($pdf_binary, $order_id)
    {
        return self::save_binary($pdf_binary, $order_id, '_dacar_fb_invoice_path', FB_Private_PDF_Storage::root('invoices', true));
    }

    public static function save_courtesy_document($pdf_binary, $order_id)
    {
        return self::save_binary($pdf_binary, $order_id, '_dacar_fb_courtesy_document_path', FB_Private_PDF_Storage::root('courtesy', true));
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
        return self::resolve_document_path($path, 'invoices');
    }

    public static function resolve_courtesy_document_path($path)
    {
        return self::resolve_document_path($path, 'courtesy');
    }

    /** Published originals may still be read through the authorized controller during a pending migration. */
    private static function resolve_document_path($path, string $kind): string
    {
        if (!is_string($path) || $path === '') {
            return '';
        }
        $root = FB_Private_PDF_Storage::root($kind);
        $legacy = FB_Private_PDF_Storage::legacy_root($kind);
        $old = $legacy !== '' && !is_link($legacy) ? self::normalize_and_validate($path, $legacy) : '';
        $new = $root !== '' ? self::normalize_and_validate(FB_Private_PDF_Storage::relocated_path($path, $kind), $root) : '';
        if ($old !== '' && is_readable($old) && ($new === '' || @hash_file('sha256', $old) !== @hash_file('sha256', $new))) {
            return $old;
        }
        return $new !== '' ? $new : $old;
    }

    /** Validate the destination before a new document is numbered or sent to Bonitas. */
    public static function private_pdf_ready(bool $courtesy): bool
    {
        return FB_Private_PDF_Storage::root($courtesy ? 'courtesy' : 'invoices', true) !== '';
    }

    /**
     * Reserve a stable relative destination before remote bytes are published.
     * The returned basename is safe to persist as an adoption intent.
     */
    public static function plan_remote_pdf($order_id, bool $courtesy = false)
    {
        $order_id = absint($order_id);
        $root = FB_Private_PDF_Storage::root($courtesy ? 'courtesy' : 'invoices', true);
        if ($order_id <= 0 || !self::ensure_directory($root)) {
            return false;
        }
        $filename = self::secure_pdf_filename($root);
        return $filename !== '' ? $filename : false;
    }

    /**
     * Publish a verified remote PDF atomically inside the existing private root.
     */
    public static function adopt_remote_pdf(
        $pdf_binary,
        $order_id,
        bool $courtesy,
        string $relative_path,
        string $expected_sha256,
        int $expected_size
    ) {
        $order_id = absint($order_id);
        $root = FB_Private_PDF_Storage::root($courtesy ? 'courtesy' : 'invoices', true);
        if ($order_id <= 0
            || !is_string($pdf_binary)
            || !self::valid_remote_relative_path($relative_path)
            || !self::valid_remote_pdf($pdf_binary, $expected_sha256, $expected_size)
            || !self::ensure_directory($root)) {
            return false;
        }

        $target = rtrim($root, '/\\') . '/' . $relative_path;
        $existing = self::resolve_remote_pdf($relative_path, $courtesy, $expected_sha256, $expected_size, false);
        if ($existing !== '') {
            return $existing;
        }
        if (file_exists($target)) {
            return false;
        }

        $temporary = tempnam($root, '.fb-adopt-');
        if (!is_string($temporary) || $temporary === '') {
            return false;
        }
        if (self::normalize_path(dirname($temporary)) !== $root) {
            wp_delete_file($temporary);
            return false;
        }
        $written = file_put_contents($temporary, $pdf_binary, LOCK_EX);
        if ($written !== $expected_size
            || !self::valid_remote_file($temporary, $expected_sha256, $expected_size)
            // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- The verified PDF must be published atomically. WP Filesystem move can fall back to a partial copy.
            || !@rename($temporary, $target)) {
            wp_delete_file($temporary);
            return false;
        }
        self::set_private_pdf_permissions($target);

        $published = self::resolve_remote_pdf($relative_path, $courtesy, $expected_sha256, $expected_size, false);
        if ($published === '') {
            wp_delete_file($target);
            return false;
        }
        return $published;
    }

    protected static function set_private_pdf_permissions(string $path): void
    {
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
        $filesystem = new \WP_Filesystem_Direct(null);
        @$filesystem->chmod($path, 0640);
    }

    /**
     * Resume an adoption after rename but before order metadata was committed.
     */
    public static function resolve_remote_pdf(
        string $relative_path,
        bool $courtesy,
        string $expected_sha256,
        int $expected_size,
        bool $allow_legacy_read = true
    ): string {
        if (!self::valid_remote_relative_path($relative_path)) {
            return '';
        }
        $kind = $courtesy ? 'courtesy' : 'invoices';
        $roots = [FB_Private_PDF_Storage::root($kind)];
        if ($allow_legacy_read) {
            $legacy = FB_Private_PDF_Storage::legacy_root($kind);
            if ($legacy !== '' && !is_link($legacy)) {
                $roots[] = $legacy;
            }
        }
        foreach (array_filter($roots) as $root) {
            $candidate = $root . '/' . $relative_path;
            $path = is_link($candidate) ? '' : self::normalize_and_validate($candidate, $root);
            if ($path !== '' && self::valid_remote_file($path, $expected_sha256, $expected_size)) {
                return $path;
            }
        }
        return '';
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
        return self::resolve_invoice_path($path) !== '' || self::resolve_courtesy_document_path($path) !== '';
    }

    public static function get_invoices_root()
    {
        return FB_Private_PDF_Storage::root('invoices');
    }

    public static function get_legacy_invoices_root()
    {
        return FB_Private_PDF_Storage::legacy_root('invoices');
    }

    public static function get_bunker_invoices_root()
    {
        return self::get_invoices_root();
    }

    public static function get_courtesy_documents_root()
    {
        return FB_Private_PDF_Storage::root('courtesy');
    }

    public static function get_bunker_courtesy_documents_root()
    {
        return self::get_courtesy_documents_root();
    }

    /** Keep the selected output separate from the most recent render receipt. */
    public static function cloud_output_history(\WC_Order $order, array $obligation): ?array
    {
        if (($obligation['lane'] ?? '') !== 'remote_premium'
            || ($obligation['document_intent'] ?? '') !== 'normal'
            || $order->get_meta('_dacar_fb_vf_facts_reserved_v1', true) !== '') {
            return null;
        }
        $history = $obligation['output_versions'] ?? null;
        if (is_array($history) && ($history['document_id'] ?? '') === ($obligation['document_id'] ?? '')
            && is_string($history['active'] ?? null) && is_array($history['files'] ?? null)) {
            return $history;
        }
        $current = self::cloud_file_from_receipt($order, $obligation, $obligation);
        $previous = $order->get_meta('_dacar_fb_previous_remote_output_v1', true);
        $previous = is_array($previous) ? self::cloud_file_from_receipt($order, $previous, $obligation) : [];
        $files = $current + $previous;
        return ['document_id' => $obligation['document_id'] ?? '', 'active' => (string) array_key_first($files), 'files' => $files];
    }

    /** Called under the existing order lock when the new PDF has been adopted. */
    public static function with_published_cloud_output(\WC_Order $order, array $obligation): array
    {
        $history = self::cloud_output_history($order, $obligation);
        $published = self::cloud_file_from_receipt($order, $obligation, $obligation);
        if ($history === null || $published === []) {
            return $obligation;
        }
        $prior = array_intersect_key($history['files'], [$history['active'] => true]);
        $history['files'] = array_slice($published + $prior + $history['files'], 0, self::MAX_VERSIONS + 1, true);
        $history['active'] = $obligation['job_id'];
        $obligation['output_versions'] = $history;
        return $obligation;
    }

    /** null means the order uses the existing output locator. */
    public static function selected_cloud_invoice_output(\WC_Order $order): ?array
    {
        $obligation = self::cloud_invoice_obligation($order);
        if (!isset($obligation['output_versions'])) {
            return null;
        }
        $history = self::cloud_output_history($order, $obligation);
        $job = $history['active'] ?? '';
        $path = self::resolve_cloud_file($history['files'][$job] ?? null);
        return $path === '' ? [] : ['job_id' => $job, 'path' => $path];
    }

    /** null means the existing local version catalogue applies. */
    public static function get_cloud_invoice_versions(int $order_id): ?array
    {
        $order = FB_Order_Meta::get_order($order_id);
        $history = $order ? self::cloud_output_history($order, self::cloud_invoice_obligation($order)) : null;
        if ($history === null) {
            return null;
        }
        $versions = [];
        foreach ($history['files'] as $job => $file) {
            if ($job === $history['active']) {
                continue;
            }
            $path = self::resolve_cloud_file($file);
            if ($path !== '') {
                $versions[] = ['relative' => 'cloud-' . $job, 'path' => $path, 'mtime' => (int) filemtime($path)];
            }
        }
        return $versions;
    }

    /** Resolve a version only against the cloud history of the requested order. */
    public static function resolve_cloud_invoice_version(int $order_id, string $version): ?string
    {
        $order = FB_Order_Meta::get_order($order_id);
        $history = $order ? self::cloud_output_history($order, self::cloud_invoice_obligation($order)) : null;
        if ($history === null) {
            return null;
        }
        if (preg_match('/^cloud-(fbjob_[a-f0-9]{32})$/D', $version, $match) !== 1) {
            return '';
        }
        return self::resolve_cloud_file($history['files'][$match[1]] ?? null);
    }

    private static function cloud_invoice_obligation(\WC_Order $order): array
    {
        $value = FB_Order_Meta::get($order, '_dacar_fb_document_remote_obligation_v1', true, []);
        return is_array($value) ? $value : [];
    }

    private static function cloud_file_from_receipt(\WC_Order $order, array $receipt, array $obligation): array
    {
        $job = $receipt['job_id'] ?? '';
        $reference = $receipt['document_reference'] ?? [];
        if (($receipt['state'] ?? '') !== 'generated'
            || ($receipt['document_intent'] ?? '') !== 'normal'
            || ($receipt['document_id'] ?? '') !== ($obligation['document_id'] ?? '')
            || ($receipt['payload_hash'] ?? '') !== ($obligation['payload_hash'] ?? '')
            || ($reference['document_id'] ?? '') !== ($obligation['document_id'] ?? '')
            || ($reference['request_id'] ?? '') !== ($receipt['request_id'] ?? '')
            || ($reference['document_type'] ?? '') !== 'standard_invoice'
            || ($reference['document_scope'] ?? '') !== 'fiscal_candidate'
            || ($reference['number'] ?? '') === ''
            || $reference['number'] !== $order->get_meta('_dacar_fb_invoice_number', true)
            || !is_string($job) || preg_match('/^fbjob_[a-f0-9]{32}$/D', $job) !== 1) {
            return [];
        }
        return [$job => [
            'relative' => $receipt['adoption_relative_path'] ?? '',
            'sha256' => $receipt['pdf_sha256'] ?? '',
            'size' => $receipt['pdf_size_bytes'] ?? 0,
        ]];
    }

    private static function resolve_cloud_file($file): string
    {
        if (!is_array($file) || !is_string($file['relative'] ?? null)
            || !is_string($file['sha256'] ?? null) || !is_int($file['size'] ?? null)) {
            return '';
        }
        return self::resolve_remote_pdf($file['relative'], false, $file['sha256'], $file['size']);
    }

    public static function get_versions($order_id)
    {
        $order_id = absint($order_id);
        if ($order_id <= 0) {
            return [];
        }
        $versions = [];
        foreach (array_filter([self::get_legacy_invoices_root(), self::get_invoices_root()]) as $root) {
            $versions_dir = self::get_versions_directory($order_id, $root);
            $paths = glob($versions_dir . '/*.pdf');
            foreach (is_array($paths) ? $paths : [] as $path) {
                $relative = self::to_relative_path($path, $root);
                $real = self::resolve_version_path($order_id, $relative);
                if ($real === '') {
                    continue;
                }
                $versions[$relative] = ['path' => $real, 'relative' => $relative, 'mtime' => (int) filemtime($real)];
            }
        }
        $versions = array_values($versions);

        usort($versions, static function (array $left, array $right): int {
            return $right['mtime'] <=> $left['mtime'];
        });

        return $versions;
    }

    public static function restore_version($order_id, $relative_path)
    {
        return FB_Module_Access::billing('pdf.version_restore')
            ? FB_Billing_Storage::restore_version($order_id, $relative_path) : false;
    }

    public static function resolve_version_path($order_id, $relative_path)
    {
        $order_id = absint($order_id);
        $relative_path = is_string($relative_path) ? trim($relative_path) : '';
        if ($order_id <= 0 || $relative_path === '' || strpos($relative_path, '..') !== false) {
            return '';
        }

        if (preg_match('#^(?:[\\\\/]|[A-Za-z]:[\\\\/])#', $relative_path)) {
            return '';
        }

        $legacy = self::get_legacy_invoices_root();
        $root = self::get_invoices_root();
        $relative_path = ltrim($relative_path, '/\\');
        $link = ($legacy !== '' ? $legacy : $root) . '/' . $relative_path;
        $real = self::resolve_invoice_path($link);
        foreach (array_filter([$root, $legacy]) as $allowed) {
            if ($real !== '' && self::is_safe_version_path($order_id, $real, $allowed)) {
                return $real;
            }
        }
        return '';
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

        $current_path = class_exists(__NAMESPACE__ . '\\FB_Order_Meta')
            ? FB_Order_Meta::get($order_id, $meta_key, true, '')
            : '';
        $filename = self::secure_pdf_filename($root);
        if ($filename === '') {
            return false;
        }
        $target = rtrim($root, '/\\') . '/' . $filename;
        if (file_put_contents($target, $pdf_binary) !== strlen($pdf_binary)) {
            wp_delete_file($target);
            return false;
        }
        self::set_private_pdf_permissions($target);

        if ($meta_key === '_dacar_fb_invoice_path' && is_string($current_path) && $current_path !== '' && $current_path !== $target) {
            self::archive_invoice_version($order_id, $current_path, $root);
        }

        if (class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            FB_Order_Meta::set($order_id, $meta_key, $target);
        }

        return $target;
    }

    private static function valid_remote_relative_path(string $relative_path): bool
    {
        return preg_match('/^[a-f0-9]{32}\.pdf$/D', $relative_path) === 1;
    }

    private static function valid_remote_pdf($pdf_binary, string $expected_sha256, int $expected_size): bool
    {
        return is_string($pdf_binary)
            && $expected_size > 0
            && $expected_size <= self::REMOTE_PDF_MAX_BYTES
            && strlen($pdf_binary) === $expected_size
            && preg_match('/^[a-f0-9]{64}$/D', $expected_sha256) === 1
            && hash_equals($expected_sha256, hash('sha256', $pdf_binary))
            && strpos($pdf_binary, '%PDF-') === 0
            && strpos(substr($pdf_binary, -2048), '%%EOF') !== false;
    }

    private static function valid_remote_file(string $path, string $expected_sha256, int $expected_size): bool
    {
        if ($expected_size <= 0
            || $expected_size > self::REMOTE_PDF_MAX_BYTES
            || preg_match('/^[a-f0-9]{64}$/D', $expected_sha256) !== 1
            || !is_file($path)
            || !is_readable($path)
            || (int) filesize($path) !== $expected_size
            || !hash_equals($expected_sha256, (string) hash_file('sha256', $path))) {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Open one stream for bounded reads of the validated PDF header and trailer.
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- WP Filesystem would load the whole PDF for this five-byte read.
        $head = (string) fread($handle, 5);
        $seek = fseek($handle, max(0, $expected_size - 2048));
        $tail = $seek === 0 ? (string) stream_get_contents($handle, 2048) : '';
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Explicitly release the bounded-read stream.
        fclose($handle);
        return $head === '%PDF-' && strpos($tail, '%%EOF') !== false;
    }

    protected static function ensure_directory(string $dir): bool
    {
        $dir = trim($dir);
        if ($dir === '') {
            return false;
        }

        $dir = rtrim(self::normalize_path($dir), '/');
        if (preg_match('#(?:^|/)\.{1,2}(?:/|$)#D', $dir)) {
            return false;
        }
        foreach (array_filter([self::get_invoices_root(), self::get_courtesy_documents_root()]) as $root) {
            if ($dir !== $root && strpos($dir, $root . '/') !== 0) {
                continue;
            }
            $parent = $dir;
            while ($parent !== $root && !file_exists($parent) && !is_link($parent)) {
                $parent = dirname($parent);
            }
            $parent_real = realpath($parent);
            if ($parent_real === false || self::normalize_path($parent_real) !== $parent) {
                return false;
            }
            if (!is_dir($dir) && !wp_mkdir_p($dir)) {
                return false;
            }
            return wp_is_writable($dir) && self::ensure_protection_files($dir);
        }
        return false;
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

    protected static function secure_pdf_filename(string $dir): string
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

    protected static function archive_invoice_version(int $order_id, string $path, string $root): bool
    {
        $real = self::normalize_and_validate(self::resolve_invoice_path($path), $root);
        $versions_dir = self::get_versions_directory($order_id, $root);
        if ($real === '' || $versions_dir === '' || !self::ensure_directory($versions_dir)) {
            return false;
        }

        $filename = self::secure_pdf_filename($versions_dir);
        if ($filename === '') {
            return false;
        }
        $target = rtrim($versions_dir, '/\\') . '/' . $filename;
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Preserve the archive fallback and its WordPress deletion hook after a successful copy.
        if (!rename($real, $target) && !copy($real, $target)) {
            return false;
        }
        if (file_exists($real) && $real !== $target) {
            wp_delete_file($real);
        }

        self::prune_versions($order_id, $root);
        return true;
    }

    protected static function prune_versions(int $order_id, string $root): void
    {
        $versions = self::get_versions($order_id);
        foreach (array_slice($versions, self::MAX_VERSIONS) as $version) {
            if (!empty($version['path']) && self::normalize_and_validate($version['path'], $root) !== '') {
                wp_delete_file($version['path']);
            }
        }
    }

    private static function get_versions_directory(int $order_id, string $root): string
    {
        if ($order_id <= 0 || $root === '') {
            return '';
        }

        return rtrim($root, '/\\') . '/versions/' . $order_id;
    }

    private static function is_safe_version_path(int $order_id, string $path, string $root): bool
    {
        $versions_dir = self::get_versions_directory($order_id, $root);
        $versions_real = realpath($versions_dir);
        $path_real = realpath($path);
        if (!$versions_real || !$path_real) {
            return false;
        }

        $versions_real = rtrim(self::normalize_path($versions_real), '/') . '/';
        $path_real = self::normalize_path($path_real);

        return strpos($path_real, $versions_real) === 0
            && is_file($path_real)
            && is_readable($path_real)
            && preg_match('/\.pdf$/i', basename($path_real)) === 1;
    }

    private static function to_relative_path(string $path, string $root): string
    {
        $path = self::normalize_path($path);
        $root = rtrim(self::normalize_path($root), '/') . '/';

        return strpos($path, $root) === 0 ? ltrim(substr($path, strlen($root)), '/') : '';
    }

    private static function normalize_path(string $path): string
    {
        return function_exists('wp_normalize_path') ? wp_normalize_path($path) : str_replace('\\', '/', $path);
    }
}
