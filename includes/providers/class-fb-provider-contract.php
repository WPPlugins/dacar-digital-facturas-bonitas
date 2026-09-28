<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure constants and validation for the provider boundary.
 */
final class FB_Provider_Contract {
    const VERSION = '1.0.0';

    const DOMAIN_DOCUMENT = 'document';
    const DOMAIN_VISUAL = 'visual';

    const PROVIDER_FREE_DOCUMENT = 'free_document';
    const PROVIDER_FREE_VISUAL = 'free_visual';

    const DOCUMENT_OPERATION_GENERATE = 'generate';
    const DOCUMENT_OPERATION_REGENERATE = 'regenerate';
    const DOCUMENT_OPERATION_LOCATE_OUTPUT = 'locate_output';
    const DOCUMENT_OPERATION_ATTACH = 'attach';

    const VISUAL_OPERATION_SETTINGS_SCHEMA = 'settings_schema';
    const VISUAL_OPERATION_SANITIZE_SETTINGS = 'sanitize_settings';
    const VISUAL_OPERATION_RENDER_ADMIN = 'render_admin';
    const VISUAL_OPERATION_RENDER_PREVIEW = 'render_preview';
    const VISUAL_OPERATION_BUILD_CONTEXT = 'build_context';

    public static function is_valid_domain($domain) {
        return self::DOMAIN_DOCUMENT === $domain || self::DOMAIN_VISUAL === $domain;
    }

    public static function is_valid_provider_id($provider_id) {
        return is_string($provider_id)
            && 1 === preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $provider_id);
    }

    public static function is_compatible_version($version) {
        return is_string($version) && self::VERSION === $version;
    }

    public static function operations_for_domain($domain) {
        if (self::DOMAIN_DOCUMENT === $domain) {
            return [
                self::DOCUMENT_OPERATION_GENERATE,
                self::DOCUMENT_OPERATION_REGENERATE,
                self::DOCUMENT_OPERATION_LOCATE_OUTPUT,
                self::DOCUMENT_OPERATION_ATTACH,
            ];
        }

        if (self::DOMAIN_VISUAL === $domain) {
            return [
                self::VISUAL_OPERATION_SETTINGS_SCHEMA,
                self::VISUAL_OPERATION_SANITIZE_SETTINGS,
                self::VISUAL_OPERATION_RENDER_ADMIN,
                self::VISUAL_OPERATION_RENDER_PREVIEW,
                self::VISUAL_OPERATION_BUILD_CONTEXT,
            ];
        }

        return [];
    }

    public static function is_valid_operation($domain, $operation) {
        return is_string($operation)
            && in_array($operation, self::operations_for_domain($domain), true);
    }
}
