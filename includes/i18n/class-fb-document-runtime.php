<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Coordina identidad histórica, familia, locale, catálogo y snapshot antes de
 * numerar. Los documentos nuevos usan V2; V1 permanece en lectura.
 */
final class FB_Document_Runtime
{
    private const IDENTITIES = ['free_simplificada', 'free_cortesia'];

    public static function prepare_for_order(int $order_id, array $decision, array $payload, bool $regeneration = false): array
    {
        if ($order_id <= 0) {
            return self::failure('invalid_document_identity');
        }

        $historical = self::read_historical_snapshot($order_id);
        if (empty($historical['ok']) && ($historical['error_code'] ?? '') !== 'snapshot_not_found') {
            return self::failure((string) ($historical['error_code'] ?? 'snapshot_read_failed'));
        }
        if (!empty($historical['ok'])) {
            self::log('document_i18n_snapshot_existing', $order_id, (string) $historical['document_identity'], $historical['snapshot'], [
                'snapshot_status' => (string) $historical['status'],
                'snapshot_schema' => (int) ($historical['snapshot']['schema_version'] ?? 0),
            ]);
            return $historical;
        }

        $legacy_identity = self::legacy_document_identity($order_id);
        if ($legacy_identity === '__conflict__') {
            return self::failure('multiple_legacy_document_identities_found');
        }
        if ($legacy_identity !== '' && !$regeneration) {
            return self::failure('legacy_snapshot_requires_explicit_regeneration', $legacy_identity);
        }

        $identity = $legacy_identity !== '' ? $legacy_identity : self::document_identity($decision);
        if ($identity === '') {
            return self::failure('invalid_document_identity');
        }
        $effective_decision = self::decision_for_identity($legacy_identity !== '' ? [] : $decision, $identity);

        if ($legacy_identity !== '') {
            $registered = FB_Document_Family_Registry::get(FB_Document_Family_Registry::FAMILY_VAT_GST);
            if (empty($registered['ok'])) {
                return self::failure((string) ($registered['error_code'] ?? 'document_family_unavailable'), $identity);
            }
            $family = [
                'ok' => true,
                'selection_reason' => 'legacy_documentary_evidence',
                'target_family_id' => FB_Document_Family_Registry::LEGACY_FAMILY_VAT_GST,
                'store_country' => (string) ($effective_decision['store_country'] ?? ''),
                'document_type' => (string) $effective_decision['document_type'],
                'document_scope' => (string) $effective_decision['document_scope'],
                'numbering_line' => $identity,
                'descriptor' => $registered['descriptor'],
                'raw_family_id' => FB_Document_Family_Registry::LEGACY_FAMILY_VAT_GST,
                'provenance' => 'legacy_adoption',
            ];
        } else {
            $family = FB_Document_Family_Resolver::resolve($effective_decision, false);
            if (empty($family['ok'])) {
                return self::failure((string) ($family['error_code'] ?? 'document_family_resolution_failed'), $identity);
            }
            $family['raw_family_id'] = (string) $family['descriptor']['family_id'];
            $family['provenance'] = 'new_document';
        }

        $prepared = self::resolve_transient_context(
            $effective_decision,
            $payload,
            $legacy_identity !== '',
            $family
        );
        if (empty($prepared['ok'])) {
            return $prepared;
        }

        $coordinated = self::resolve_complete_context($prepared, $order_id, $identity);
        if (empty($coordinated['ok'])) {
            return self::failure((string) ($coordinated['error_code'] ?? 'document_i18n_failed'), $identity);
        }

        $prepared = $coordinated['prepared'];
        $resolved = $coordinated['resolved'];
        try {
            $snapshot = self::snapshot_data($identity, $prepared, $resolved);
            $persisted = FB_Document_I18n_Snapshot_V2::persist(
                $order_id,
                $identity,
                $snapshot,
                $resolved['coverage']
            );
        } catch (\Throwable $error) {
            return self::failure(self::exception_code($error), $identity);
        }
        if (!is_array($persisted) || empty($persisted['ok']) || empty($persisted['snapshot'])) {
            return self::failure(
                is_array($persisted) ? (string) ($persisted['error_code'] ?? 'snapshot_persistence_failed') : 'snapshot_persistence_failed',
                $identity
            );
        }

        $visual = FB_Document_Family_Registry::identity_from_snapshot(
            $persisted['snapshot'],
            (string) $effective_decision['document_type']
        );
        if (empty($visual['ok'])) {
            return self::failure((string) ($visual['error_code'] ?? 'document_visual_identity_unavailable'), $identity);
        }

        self::log('document_i18n_snapshot_ready', $order_id, $identity, $persisted['snapshot'], [
            'snapshot_status' => (string) ($persisted['status'] ?? ''),
        ]);

        return [
            'ok' => true,
            'status' => (string) ($persisted['status'] ?? 'created'),
            'error_code' => '',
            'document_identity' => $identity,
            'document_type' => (string) $effective_decision['document_type'],
            'decision' => $effective_decision,
            'snapshot' => $persisted['snapshot'],
            'visual_identity' => $visual['identity'],
        ];
    }

    /**
     * Contexto efímero para preview. Nunca persiste meta ni asigna número.
     */
    public static function prepare_preview(array $decision, array $payload, string $preview_family_id = ''): array
    {
        $identity = self::document_identity($decision);
        if ($identity === '') {
            return self::failure('invalid_document_identity');
        }
        $effective_decision = self::decision_for_identity($decision, $identity);
        if ($preview_family_id === '') {
            $family = FB_Document_Family_Resolver::resolve($effective_decision, true);
        } else {
            // Explicit family selection is confined to this non-persistent preview API.
            if (!in_array($preview_family_id, ['vat_gst', 'sales_tax'], true)) {
                return self::failure('unknown_document_family', $identity);
            }
            $family = FB_Document_Family_Registry::get($preview_family_id);
            if (!empty($family['ok'])) {
                $descriptor = $family['descriptor'];
                if (!in_array($effective_decision['document_type'], $descriptor['allowed_document_types'], true)) {
                    return self::failure('document_type_not_allowed_for_family', $identity);
                }
                $path = FB_Templates::resolve_exact_template_path($descriptor['template_slug']);
                $hash = $path !== '' ? hash_file('sha256', $path) : false;
                if (!is_string($hash) || !hash_equals($descriptor['template_sha256'], $hash)) {
                    return self::failure('document_visual_identity_unavailable', $identity);
                }
            }
        }
        if (empty($family['ok'])) {
            return self::failure((string) ($family['error_code'] ?? 'document_family_resolution_failed'), $identity);
        }
        $family['raw_family_id'] = (string) $family['descriptor']['family_id'];
        $family['provenance'] = 'new_document';

        if (count((array) ($payload['items'] ?? [])) > 10) {
            return self::failure('free_document_line_limit_exceeded', $identity);
        }
        $prepared = self::resolve_transient_context($effective_decision, $payload, false, $family);
        if (empty($prepared['ok'])) {
            return $prepared;
        }
        $coordinated = self::resolve_complete_context($prepared, 0, $identity);
        if (empty($coordinated['ok'])) {
            return self::failure((string) ($coordinated['error_code'] ?? 'preview_i18n_failed'), $identity);
        }

        try {
            $snapshot = self::snapshot_data($identity, $coordinated['prepared'], $coordinated['resolved']);
            $snapshot['schema_version'] = 2;
            $snapshot['document_identity'] = $identity;
            $snapshot['message_contract_sha256'] = $coordinated['resolved']['coverage']['contract_hash'];
            $snapshot['coverage_status'] = 'complete';
            $snapshot['resolved_messages'] = $coordinated['resolved']['coverage']['messages'];
            $snapshot['resolved_messages_sha256'] = FB_Document_Catalog::canonical_hash($snapshot['resolved_messages']);
            $snapshot['visual_identity_sha256'] = FB_Document_I18n_Snapshot_V2::visual_identity_hash($snapshot);
            $snapshot['created_at'] = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
        } catch (\Throwable $error) {
            return self::failure(self::exception_code($error), $identity);
        }

        return [
            'ok' => true,
            'status' => 'transient',
            'error_code' => '',
            'document_identity' => $identity,
            'document_type' => (string) $effective_decision['document_type'],
            'decision' => $effective_decision,
            'snapshot' => $snapshot,
        ];
    }

    private static function read_historical_snapshot(int $order_id): array
    {
        $found = [];
        foreach (self::IDENTITIES as $identity) {
            $v2 = FB_Document_I18n_Snapshot_V2::read($order_id, $identity);
            if (empty($v2['ok']) && ($v2['error_code'] ?? '') !== 'snapshot_not_found') {
                return self::failure((string) ($v2['error_code'] ?? 'snapshot_read_failed'), $identity);
            }
            $v1 = FB_Document_I18n_Snapshot::read($order_id, $identity);
            if (empty($v1['ok']) && ($v1['error_code'] ?? '') !== 'snapshot_not_found') {
                return self::failure((string) ($v1['error_code'] ?? 'snapshot_read_failed'), $identity);
            }

            $type = !empty($v2['ok']) ? (string) $v2['snapshot']['document_type'] : self::type_for_identity($identity);
            if (!empty($v2['ok']) && !empty($v1['ok'])) {
                $coherent = self::coherent_v1_v2($v1['snapshot'], $v2['snapshot'], $type);
                if (!$coherent) {
                    return self::failure('snapshot_version_conflict', $identity);
                }
                $found[] = self::historical_result($identity, $type, $v2['snapshot'], 'existing_v2_legacy_coherent');
            } elseif (!empty($v2['ok'])) {
                $visual = FB_Document_Family_Registry::identity_from_snapshot($v2['snapshot'], $type);
                if (empty($visual['ok'])) {
                    return self::failure((string) ($visual['error_code'] ?? 'document_visual_identity_unavailable'), $identity);
                }
                $found[] = self::historical_result($identity, $type, $v2['snapshot'], 'existing_v2', $visual['identity']);
            } elseif (!empty($v1['ok'])) {
                $visual = FB_Document_Family_Registry::identity_from_snapshot($v1['snapshot'], $type);
                if (empty($visual['ok'])) {
                    return self::failure((string) ($visual['error_code'] ?? 'document_visual_identity_unavailable'), $identity);
                }
                $found[] = self::historical_result($identity, $type, $v1['snapshot'], 'existing_v1', $visual['identity']);
            }
        }

        if (count($found) > 1) {
            return self::failure('multiple_document_snapshots_found');
        }
        return count($found) === 1 ? $found[0] : self::failure('snapshot_not_found');
    }

    private static function coherent_v1_v2(array $v1, array $v2, string $document_type): bool
    {
        if (($v2['provenance'] ?? '') !== 'legacy_adoption') {
            return false;
        }
        $legacy = FB_Document_Family_Registry::identity_from_snapshot($v1, $document_type);
        $current = FB_Document_Family_Registry::identity_from_snapshot($v2, $document_type);
        if (empty($legacy['ok']) || empty($current['ok'])) {
            return false;
        }
        foreach (['effective_family_id', 'family_version', 'template_slug', 'template_version', 'template_sha256', 'fiscal_vocabulary_profile', 'document_type'] as $field) {
            // V1 never stored a physical hash; its projected current hash is only assumed.
            if ($field === 'template_sha256' && !empty($legacy['identity']['legacy_assumed_template_hash'])) {
                continue;
            }
            if (($legacy['identity'][$field] ?? null) !== ($current['identity'][$field] ?? null)) {
                return false;
            }
        }
        return true;
    }

    private static function historical_result(string $identity, string $type, array $snapshot, string $status, array $visual_identity = []): array
    {
        if (empty($visual_identity)) {
            $visual = FB_Document_Family_Registry::identity_from_snapshot($snapshot, $type);
            $visual_identity = !empty($visual['ok']) ? $visual['identity'] : [];
        }
        return [
            'ok' => true,
            'status' => $status,
            'error_code' => '',
            'document_identity' => $identity,
            'document_type' => $type,
            'decision' => self::decision_for_identity(['document_type' => $type], $identity),
            'snapshot' => $snapshot,
            'visual_identity' => $visual_identity,
        ];
    }

    private static function resolve_complete_context(array $prepared, int $order_id, string $identity): array
    {
        $target_locale = (string) $prepared['effective_locale'];
        $target = self::resolve_locale_attempt($target_locale);
        if (!empty($target['ok'])) {
            return ['ok' => true, 'error_code' => '', 'prepared' => $prepared, 'resolved' => $target['resolved']];
        }

        $target_error = (string) ($target['error_code'] ?? 'document_i18n_failed');
        if ($target_error === 'document_locale_restore_failed' || $target_locale === FB_Document_Locale_Context::SOURCE_LOCALE) {
            return ['ok' => false, 'error_code' => $target_error];
        }

        self::log_late_fallback($order_id, $identity, $target_error);
        $source = self::resolve_locale_attempt(FB_Document_Locale_Context::SOURCE_LOCALE);
        if (empty($source['ok'])) {
            return ['ok' => false, 'error_code' => (string) ($source['error_code'] ?? 'document_i18n_failed')];
        }
        $prepared['effective_locale'] = FB_Document_Locale_Context::SOURCE_LOCALE;
        $prepared['fallback_reason'] = 'incomplete_document_catalog';
        $prepared['locale_source'] = 'fallback';
        return ['ok' => true, 'error_code' => '', 'prepared' => $prepared, 'resolved' => $source['resolved']];
    }

    private static function resolve_locale_attempt(string $locale): array
    {
        try {
            $session = FB_Document_Locale_Context::run_in_locale($locale, static function () use ($locale) {
                return self::resolve_effective_contract($locale);
            });
        } catch (\Throwable $error) {
            return ['ok' => false, 'error_code' => self::exception_code($error)];
        }
        if (empty($session['ok'])) {
            return ['ok' => false, 'error_code' => (string) ($session['error_code'] ?? 'locale_switch_failed')];
        }
        $resolved = $session['value'] ?? null;
        if (!is_array($resolved) || empty($resolved['ok'])) {
            return [
                'ok' => false,
                'error_code' => is_array($resolved) ? (string) ($resolved['error_code'] ?? 'document_i18n_failed') : 'document_i18n_failed',
            ];
        }
        return ['ok' => true, 'error_code' => '', 'resolved' => $resolved];
    }

    private static function resolve_transient_context(array $decision, array $payload, bool $legacy, array $family): array
    {
        $requested_locale = function_exists('get_locale') ? (string) get_locale() : '';
        $normalized_requested = FB_Document_Locale_Context::normalize_locale($requested_locale);
        if ($normalized_requested === '') {
            return self::failure('invalid_locale');
        }
        $target_locale = $legacy ? FB_Document_Locale_Context::LEGACY_LOCALE : $normalized_requested;
        $coverage = FB_Document_Catalog::coverage_hint($target_locale, FB_Document_Message_Contract::V2_SHA256);
        $locale = FB_Document_Locale_Context::resolve([
            'requested_locale' => $normalized_requested,
            'has_documentary_evidence' => $legacy,
            'coverage_decision' => $coverage,
        ]);
        if (empty($locale['ok'])) {
            return self::failure((string) ($locale['error_code'] ?? 'invalid_locale'));
        }
        return [
            'ok' => true,
            'error_code' => '',
            'requested_locale' => (string) $locale['requested_locale'],
            'effective_locale' => (string) $locale['effective_locale'],
            'fallback_reason' => (string) $locale['fallback_reason'],
            'locale_source' => (string) $locale['source'],
            'decision' => $decision,
            'payload' => $payload,
            'family' => $family,
        ];
    }

    private static function resolve_effective_contract(string $locale): array
    {
        $catalog = FB_Document_Catalog::resolve_certified($locale, FB_Document_Message_Contract::V2_SHA256);
        if (empty($catalog['ok'])) {
            return $catalog;
        }
        $profile = FB_Document_Format_Profile::resolve($locale, $catalog['manifest_entry']);
        if (empty($profile['ok'])) {
            return $profile;
        }
        return [
            'ok' => true,
            'error_code' => '',
            'catalog' => $catalog,
            'profile' => $profile,
            'coverage' => [
                'ok' => true,
                'status' => 'complete',
                'contract_hash' => $catalog['contract_hash'],
                'messages' => $catalog['messages'],
            ],
        ];
    }

    private static function snapshot_data(string $identity, array $prepared, array $resolved): array
    {
        $family = $prepared['family'];
        $descriptor = $family['descriptor'];
        $decision = $prepared['decision'];
        return [
            'numbering_line' => $identity,
            'document_type' => (string) $decision['document_type'],
            'document_scope' => (string) $decision['document_scope'],
            'raw_family_id' => (string) $family['raw_family_id'],
            'effective_family_id' => (string) $descriptor['family_id'],
            'family_version' => (int) $descriptor['family_version'],
            'template_slug' => (string) $descriptor['template_slug'],
            'template_version' => (int) $descriptor['template_version'],
            'template_sha256' => (string) $descriptor['template_sha256'],
            'fiscal_vocabulary_profile' => (string) $descriptor['fiscal_vocabulary_profile'],
            'requested_locale' => (string) $prepared['requested_locale'],
            'effective_locale' => (string) $prepared['effective_locale'],
            'fallback_reason' => (string) $prepared['fallback_reason'],
            'source_locale' => FB_Document_Locale_Context::SOURCE_LOCALE,
            'message_contract_schema' => 2,
            'catalog_revision' => (string) $resolved['catalog']['catalog_revision'],
            'catalog_sha256' => (string) $resolved['catalog']['catalog_sha256'],
            'html_lang' => (string) $resolved['profile']['html_lang'],
            'text_direction' => (string) $resolved['profile']['text_direction'],
            'format_profile' => $resolved['profile']['profile'],
            'provenance' => (string) $family['provenance'],
        ];
    }

    private static function legacy_document_identity(int $order_id): string
    {
        $found = [];
        foreach (self::IDENTITIES as $identity) {
            if (self::has_legacy_documentary_evidence($order_id, $identity)) {
                $found[] = $identity;
            }
        }
        return count($found) === 1 ? $found[0] : (count($found) > 1 ? '__conflict__' : '');
    }

    private static function document_identity(array $decision): string
    {
        $line = self::token((string) ($decision['numbering_line'] ?? ''));
        if ($line === 'simplificada') {
            $line = 'free_simplificada';
        } elseif (in_array($line, ['documento_cortesia', 'courtesy'], true)) {
            $line = 'free_cortesia';
        }
        return in_array($line, self::IDENTITIES, true) ? $line : '';
    }

    private static function type_for_identity(string $identity): string
    {
        return $identity === 'free_cortesia' ? 'courtesy_document' : 'simplified_invoice';
    }

    private static function decision_for_identity(array $decision, string $identity): array
    {
        $type = $identity === 'free_simplificada' && ($decision['document_type'] ?? '') === 'generic_invoice'
            ? 'generic_invoice' : self::type_for_identity($identity);
        $decision['numbering_line'] = $identity;
        $decision['document_type'] = $type;
        $decision['document_scope'] = $type === 'courtesy_document' ? 'non_fiscal' : 'fiscal_candidate';
        return $decision;
    }

    private static function has_legacy_documentary_evidence(int $order_id, string $identity): bool
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Order_Meta')) {
            return false;
        }
        $keys = $identity === 'free_cortesia'
            ? ['_dacar_fb_courtesy_document_number', '_dacar_fb_courtesy_document_output_reference_v1', '_dacar_fb_courtesy_document_path']
            : ['_dacar_fb_invoice_number', '_dacar_fb_document_output_reference_v1', '_dacar_fb_invoice_path'];
        foreach ($keys as $key) {
            $value = FB_Order_Meta::get($order_id, $key, true, '');
            if ((is_scalar($value) && trim((string) $value) !== '') || (is_array($value) && !empty($value))) {
                return true;
            }
        }
        return false;
    }

    private static function token(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9_.-]+/', '_', $value);
        return trim((string) $value, '_');
    }

    private static function exception_code(\Throwable $error): string
    {
        $message = function_exists('sanitize_key') ? sanitize_key($error->getMessage()) : self::token($error->getMessage());
        return $message !== '' ? $message : 'document_i18n_exception';
    }

    private static function log_late_fallback(int $order_id, string $identity, string $target_error): void
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            FB_Logger::log('WARN', 'document_i18n_late_fallback', [
                'order_id' => $order_id,
                'status' => $identity,
                'result' => 'retry_en_us',
                'attempt' => 2,
                'error_code' => $target_error,
            ]);
        }
    }

    private static function failure(string $error_code, string $identity = ''): array
    {
        $error_code = function_exists('sanitize_key') ? sanitize_key($error_code) : self::token($error_code);
        return [
            'ok' => false,
            'status' => 'failed',
            'error_code' => $error_code !== '' ? $error_code : 'document_i18n_failed',
            'document_identity' => $identity,
            'snapshot' => [],
        ];
    }

    private static function log(string $event, int $order_id, string $identity, array $snapshot, array $extra = []): void
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Logger')) {
            return;
        }
        FB_Logger::log('INFO', $event, array_merge([
            'order_id' => $order_id,
            'document_identity' => $identity,
            'requested_locale' => (string) ($snapshot['requested_locale'] ?? ''),
            'effective_locale' => (string) ($snapshot['effective_locale'] ?? ''),
            'fallback_reason' => (string) ($snapshot['fallback_reason'] ?? ''),
            'catalog_revision' => (string) ($snapshot['catalog_revision'] ?? ''),
            'catalog_sha256' => (string) ($snapshot['catalog_sha256'] ?? ''),
        ], $extra));
    }
}
