<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** A filesystem publication is not deliverable until its journal and mirrors agree. */
final class FB_Local_Output_Commit extends FB_Storage
{
    public static function validate_descriptor($value): void
    {
        if (!is_array($value)) { throw new \RuntimeException('local_output_descriptor_invalid'); }
        $keys = array_keys($value); sort($keys);
        if ($keys !== ['generated_at', 'relative_path', 'sha256', 'size']
            || !is_string($value['relative_path']) || !preg_match('/^[a-zA-Z0-9_-]+\.pdf$/D', $value['relative_path'])
            || !is_string($value['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $value['sha256'])
            || !is_int($value['size']) || $value['size'] <= 0 || $value['size'] > 10485760
            || !is_string($value['generated_at']) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value['generated_at'])) {
            throw new \RuntimeException('local_output_descriptor_invalid');
        }
    }

    private static function raw_path(array $descriptor, bool $courtesy): string
    {
        self::validate_descriptor($descriptor);
        $root = $courtesy ? parent::get_courtesy_documents_root() : parent::get_invoices_root();
        if ($root === '') { return ''; }
        $path = rtrim($root, '/\\') . '/' . $descriptor['relative_path'];
        // Reject symlinks before realpath can hide them, including dangling links.
        for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
            if (is_link($part)) { throw new \RuntimeException('local_output_symlink'); }
        }
        return $path;
    }

    public static function file(array $descriptor, bool $courtesy): string
    {
        self::raw_path($descriptor, $courtesy);
        return parent::resolve_remote_pdf($descriptor['relative_path'], $courtesy, $descriptor['sha256'], $descriptor['size']);
    }

    private static function mirrors(array $entry, string $path, array $descriptor): array
    {
        $a = $entry['assignment']; $id = $entry['order_id'];
        if (FB_Local_Emission_Store::courtesy($entry)) {
            return ['_dacar_fb_courtesy_document_path' => $path,
                '_dacar_fb_courtesy_document_number' => $a['formatted_number'],
                '_dacar_fb_courtesy_document_logical_key' => $a['logical_key'],
                '_dacar_fb_courtesy_document_output_reference_v1' => [
                    'document_id' => $a['formatted_number'], 'logical_key' => $a['logical_key'],
                    'flow_type' => 'free_local_courtesy', 'document_scope' => 'non_fiscal',
                    'storage_path' => $path, 'generated_at' => $descriptor['generated_at']]];
        }
        return ['_dacar_fb_invoice_path' => $path, '_dacar_fb_invoice_number' => $a['formatted_number'],
            '_dacar_fb_document_output_reference_v1' => [
                'output_id' => 'pdf-woocommerce-' . $id, 'document_id' => $a['formatted_number'],
                'logical_key' => $a['logical_key'], 'output_type' => 'pdf', 'output_status' => 'output_generated',
                'storage_path' => $path, 'generated_at' => $descriptor['generated_at'],
                'is_current' => true, 'flow_type' => 'free_local']];
    }

    public static function verify_identity(array $entry): void
    {
        $id = $entry['order_id']; FB_Local_Emission_Store::assert_local($id);
        $record = FB_Local_Document_Contract::existing($id);
        if ($record['kind'] !== 'new' || $record['record'] !== $entry['source']['contract']) {
            throw new \RuntimeException('local_emission_presentation_conflict');
        }
        $order = FB_Local_Emission_Store::order($id);
        $opposite = FB_Local_Emission_Store::courtesy($entry) ? '_dacar_fb_document_output_reference_v1' : '_dacar_fb_courtesy_document_output_reference_v1';
        if ($order->get_meta($opposite, true) !== '') { throw new \RuntimeException('local_output_identity_conflict'); }
        if ($entry['current'] !== null) {
            $courtesy = FB_Local_Emission_Store::courtesy($entry);
            $ref = $order->get_meta($courtesy ? '_dacar_fb_courtesy_document_output_reference_v1' : '_dacar_fb_document_output_reference_v1', true);
            if (!is_array($ref) || ($ref['document_id'] ?? '') !== $entry['assignment']['formatted_number']
                || ($ref['logical_key'] ?? '') !== $entry['assignment']['logical_key']
                || ($ref['flow_type'] ?? '') !== ($courtesy ? 'free_local_courtesy' : 'free_local')
                || $order->get_meta($courtesy ? '_dacar_fb_courtesy_document_number' : '_dacar_fb_invoice_number', true) !== $entry['assignment']['formatted_number']) {
                throw new \RuntimeException('local_output_identity_conflict');
            }
        }
    }

    public static function resolve(int $id, bool $courtesy): string
    {
        try {
            $entry = FB_Local_Emission_Store::read($id);
            if ($entry === null || FB_Local_Emission_Store::courtesy($entry) !== $courtesy || $entry['current'] === null) { return ''; }
            self::verify_identity($entry);
            $path = self::file($entry['current'], $courtesy);
            if ($path === '') { return ''; }
            // During a replacement, the previous committed output remains authoritative.
            if ($entry['state'] === 'committed') { self::verify_mirrors($entry, $path, $entry['current']); }
            return $path;
        } catch (\RuntimeException $error) { return ''; }
    }

    private static function verify_mirrors(array $entry, string $path, array $descriptor): void
    {
        $order = FB_Local_Emission_Store::order($entry['order_id']);
        $resolve = FB_Local_Emission_Store::courtesy($entry)
            ? [parent::class, 'resolve_courtesy_document_path'] : [parent::class, 'resolve_invoice_path'];
        foreach (self::mirrors($entry, $path, $descriptor) as $key => $expected) {
            $stored = $order->get_meta($key, true);
            if ($stored !== $expected) {
                if (is_array($stored) && isset($expected['storage_path'], $stored['storage_path'])) {
                    $stored['storage_path'] = $resolve($stored['storage_path']);
                } elseif ($key === '_dacar_fb_invoice_path' || $key === '_dacar_fb_courtesy_document_path') {
                    $stored = $resolve($stored);
                }
            }
            if ($stored !== $expected) { throw new \RuntimeException('local_output_references_uncommitted'); }
        }
    }

    public static function resume(int $id, array $entry): string
    {
        if ($entry['pending'] === null) { return ''; }
        $courtesy = FB_Local_Emission_Store::courtesy($entry);
        $raw = self::raw_path($entry['pending'], $courtesy);
        $path = self::file($entry['pending'], $courtesy);
        if ($path === '') {
            if ($raw !== '' && file_exists($raw)) { throw new \RuntimeException('local_output_integrity_failed'); }
            return '';
        }
        return self::commit($id, $entry, $path);
    }

    public static function publish(int $id, array $entry, string $pdf): string
    {
        $courtesy = FB_Local_Emission_Store::courtesy($entry);
        $name = parent::plan_remote_pdf($id, $courtesy);
        if (!$name) { throw new \RuntimeException('local_output_storage_unavailable'); }
        $entry['pending'] = ['relative_path' => $name, 'sha256' => hash('sha256', $pdf),
            'size' => strlen($pdf), 'generated_at' => current_time('mysql')];
        $entry['state'] = 'publishing';
        $entry = FB_Local_Emission_Store::save($id, $entry);
        self::raw_path($entry['pending'], $courtesy);
        $d = $entry['pending'];
        $path = parent::adopt_remote_pdf($pdf, $id, $courtesy, $d['relative_path'], $d['sha256'], $d['size']);
        if (!$path) { throw new \RuntimeException('local_output_publication_failed'); }
        return self::commit($id, $entry, $path);
    }

    private static function commit(int $id, array $entry, string $path): string
    {
        self::verify_identity($entry);
        $courtesy = FB_Local_Emission_Store::courtesy($entry);
        if (self::file($entry['pending'], $courtesy) !== $path) { throw new \RuntimeException('local_output_integrity_failed'); }
        // Preserve paid invoice version browsing without moving the old current file before commit.
        if (!$courtesy && $entry['current'] !== null) {
            $old = self::file($entry['current'], false);
            if ($old !== '') {
                $directory = rtrim(parent::get_invoices_root(), '/') . '/versions/' . $id;
                $target = $directory . '/' . $entry['current']['relative_path'];
                for ($part = $directory; $part !== dirname($part); $part = dirname($part)) {
                    if (is_link($part)) { throw new \RuntimeException('local_output_symlink'); }
                }
                if (!parent::ensure_directory($directory) || is_link($target)
                    || (!file_exists($target) && !copy($old, $target))
                    || hash_file('sha256', $target) !== $entry['current']['sha256']) {
                    throw new \RuntimeException('local_output_archive_failed');
                }
                parent::set_private_pdf_permissions($target);
            }
        }
        $order = FB_Local_Emission_Store::order($id);
        foreach (self::mirrors($entry, $path, $entry['pending']) as $key => $value) { $order->update_meta_data($key, $value); }
        $order->save();
        self::verify_mirrors($entry, $path, $entry['pending']);
        $entry['current'] = $entry['pending']; $entry['pending'] = null; $entry['state'] = 'committed';
        FB_Local_Emission_Store::save($id, $entry);
        if (self::resolve($id, $courtesy) !== $path) { throw new \RuntimeException('local_output_commit_failed'); }
        if (!$courtesy) { parent::prune_versions($id, parent::get_invoices_root()); }
        return $path;
    }
}
