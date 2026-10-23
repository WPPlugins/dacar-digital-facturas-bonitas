<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Builder
{
    private static $last_render_contract = [];

    public static function build($payload, $context = 'pdf', array $options = [])
    {
        $payload = is_array($payload) ? $payload : [];
        if (empty($payload)) {
            return '';
        }

        $context = is_string($context) && $context !== '' ? $context : 'pdf';
        $snapshot = isset($payload['_fb_document_i18n_snapshot']) && is_array($payload['_fb_document_i18n_snapshot'])
            ? $payload['_fb_document_i18n_snapshot']
            : [];
        $document_type = self::document_type($payload, $snapshot);
        $visual = class_exists(__NAMESPACE__ . '\\FB_Document_Family_Registry')
            ? FB_Document_Family_Registry::identity_from_snapshot($snapshot, $document_type)
            : ['ok' => false, 'error_code' => 'document_family_registry_unavailable'];
        if (empty($visual['ok']) || empty($visual['identity'])) {
            return self::reject(
                (string) ($visual['error_code'] ?? 'document_visual_identity_unavailable'),
                $context
            );
        }

        $identity = $visual['identity'];
        $template = (string) $identity['template_slug'];
        $template_path = class_exists(__NAMESPACE__ . '\\FB_Templates')
            ? FB_Templates::resolve_exact_template_path($template)
            : '';
        if ($template_path === '') {
            return self::reject('document_visual_identity_unavailable', $context, $identity);
        }

        $render_contract = class_exists(__NAMESPACE__ . '\\FB_Render_Switch')
            ? FB_Render_Switch::decide('free', ['slug' => $template], $context)
            : 'local_dompdf';
        $render_mode = is_array($render_contract)
            ? (string) ($render_contract['render_mode'] ?? ($render_contract['mode'] ?? 'local_dompdf'))
            : (string) $render_contract;

        $view = class_exists(__NAMESPACE__ . '\\FB_Payload_View')
            ? FB_Payload_View::from_payload($payload)
            : [];
        if (empty($view)) {
            return self::reject('document_i18n_view_rejected', $context, $identity, $template_path, $render_mode);
        }

        $view['_fb_template_meta'] = [
            'family_id' => (string) $identity['effective_family_id'],
            'family_version' => (int) $identity['family_version'],
            'template_slug' => $template,
            'template_version' => (int) $identity['template_version'],
            'template_sha256' => (string) $identity['template_sha256'],
            'fiscal_vocabulary_profile' => (string) $identity['fiscal_vocabulary_profile'],
            'origin' => 'plantillas',
            'render_mode' => $render_mode,
            'pagination_mode' => 'none',
            'orientation' => 'portrait',
            'source' => 'free_local_template',
        ];
        $view['_fb_template_slug'] = $template;
        $view['_fb_template_origin'] = 'plantillas';
        $view['_fb_render_mode'] = $render_mode;

        $settings = class_exists(__NAMESPACE__ . '\\FB_Settings') ? FB_Settings::get() : [];
        $html = self::build_free_html(
            $view,
            $settings,
            $template_path,
            $context,
            (string) $identity['template_sha256']
        );
        if ($html === '') {
            return self::reject('document_visual_identity_unavailable', $context, $identity, $template_path, $render_mode);
        }

        self::$last_render_contract = [
            'template_path' => $template_path,
            'template_slug' => $template,
            'template_version' => (int) $identity['template_version'],
            'template_sha256' => (string) $identity['template_sha256'],
            'template_sha256_verified' => true,
            'family_id' => (string) $identity['effective_family_id'],
            'fiscal_vocabulary_profile' => (string) $identity['fiscal_vocabulary_profile'],
            'origin' => 'plantillas',
            'render_mode' => $render_mode,
            'template_meta' => $view['_fb_template_meta'],
            'context' => $context,
            'error_code' => '',
        ];

        return $html;
    }

    public static function get_last_render_contract()
    {
        return self::$last_render_contract;
    }

    private static function build_free_html(
        array $payload,
        array $settings,
        string $template_path,
        string $context,
        string $expected_sha256
    ): string {
        if (
            $template_path === ''
            || !is_readable($template_path)
            || preg_match('/^[a-f0-9]{64}$/', $expected_sha256) !== 1
        ) {
            return '';
        }

        $physical_sha256 = hash_file('sha256', $template_path);
        if (!is_string($physical_sha256) || !hash_equals($expected_sha256, strtolower($physical_sha256))) {
            return '';
        }

        $render_context = $context;
        ob_start();
        include $template_path;
        $html = ob_get_clean();

        return is_string($html) ? $html : '';
    }

    private static function document_type(array $payload, array $snapshot): string
    {
        $candidates = [
            $snapshot['document_type'] ?? '',
            $payload['document']['document_type'] ?? '',
            $payload['document']['type'] ?? '',
            $payload['doc']['document_type'] ?? '',
            $payload['doc']['type'] ?? '',
        ];
        foreach ($candidates as $candidate) {
            $candidate = self::token((string) $candidate);
            if (in_array($candidate, ['generic_invoice', 'simplified_invoice', 'courtesy_document'], true)) {
                return $candidate;
            }
        }
        $identity = self::token((string) ($snapshot['document_identity'] ?? ($snapshot['numbering_line'] ?? '')));
        return $identity === 'free_cortesia' ? 'courtesy_document' : ($identity === 'free_simplificada' ? 'simplified_invoice' : '');
    }

    private static function reject(
        string $error_code,
        string $context,
        array $identity = [],
        string $template_path = '',
        string $render_mode = ''
    ): string {
        self::$last_render_contract = [
            'template_path' => $template_path,
            'template_slug' => (string) ($identity['template_slug'] ?? ''),
            'template_version' => (int) ($identity['template_version'] ?? 0),
            'template_sha256' => (string) ($identity['template_sha256'] ?? ''),
            'template_sha256_verified' => false,
            'family_id' => (string) ($identity['effective_family_id'] ?? ''),
            'fiscal_vocabulary_profile' => (string) ($identity['fiscal_vocabulary_profile'] ?? ''),
            'origin' => 'plantillas',
            'render_mode' => $render_mode,
            'context' => $context,
            'error_code' => self::token($error_code) !== '' ? self::token($error_code) : 'document_visual_identity_unavailable',
        ];
        return '';
    }

    private static function token(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_.-]+/', '_', $value);
        return trim((string) $value, '_');
    }
}

