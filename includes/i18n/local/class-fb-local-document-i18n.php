<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Explicit presentation only; no policy, arithmetic, cloud fallback or UI translation. */
final class FB_Local_Document_I18n
{
    public const LOCALES = ['en_US', 'es_ES', 'en_GB', 'fr_FR', 'de_DE', 'it_IT', 'pt_PT', 'pt_BR', 'es_AR', 'es_MX', 'es_UY', 'es_PE', 'es_CO', 'es_CL', 'es_PR', 'es_EC'];

    public static function site_locale(): string
    {
        return function_exists('get_locale') ? (string) get_locale() : 'en_US';
    }

    public static function capture(string $currency, string $locale, string $identity = 'free_simplificada'): array
    {
        $source = FB_Premium_Document_I18n::capture($currency, $locale);
        if (!in_array($source['effective_locale'], self::LOCALES, true)) { throw new \RuntimeException('local_i18n_locale_unavailable'); }
        $display = $source['format'];
        $display['date_pattern'] = self::local_date($source['effective_locale']);
        $record = ['schema_version' => 1, 'document_identity' => $identity, 'currency' => $currency,
            'source_context' => $source, 'display_profile' => $display];
        $record['record_hash'] = \FBTE_DocumentI18n::hash($record);
        self::validate($record);
        return $record;
    }

    private static function local_date(string $locale): string
    {
        if ($locale === 'es_CL') { return 'd-m-Y'; }
        return in_array($locale, ['en_US', 'es_PR'], true) ? 'm/d/Y' : ($locale === 'de_DE' ? 'd.m.Y' : 'd/m/Y');
    }

    public static function validate(array $record): void
    {
        $keys = array_keys($record); sort($keys);
        if ($keys !== ['currency', 'display_profile', 'document_identity', 'record_hash', 'schema_version', 'source_context']
            || $record['schema_version'] !== 1 || !in_array($record['document_identity'], ['free_simplificada', 'free_cortesia'], true)
            || !is_string($record['currency']) || !preg_match('/^[A-Z]{3}$/D', $record['currency'])
            || !is_array($record['source_context']) || !is_array($record['display_profile']) || !is_string($record['record_hash'])) {
            throw new \RuntimeException('local_i18n_record_invalid');
        }
        FB_Premium_Document_I18n::validate($record['source_context']);
        $source = $record['source_context'];
        if (!in_array($source['effective_locale'], self::LOCALES, true)) { throw new \RuntimeException('local_i18n_locale_unavailable'); }
        $expected = $source['format']; $expected['date_pattern'] = self::local_date($source['effective_locale']);
        if ($record['display_profile'] !== $expected) { throw new \RuntimeException('local_i18n_display_profile_invalid'); }
        $hash = $record['record_hash']; unset($record['record_hash']);
        if (!hash_equals(\FBTE_DocumentI18n::hash($record), $hash)) { throw new \RuntimeException('local_i18n_record_hash_mismatch'); }
    }

    public static function prepare_for_order(int $id, array $decision, array $payload, string $locale): ?array
    {
        if (($decision['decision_status'] ?? '') === 'blocked') { throw new \RuntimeException('local_i18n_policy_blocked'); }
        $line = (string) ($decision['numbering_line'] ?? '');
        if (!in_array($line, ['free_simplificada', 'simplificada', 'free_cortesia', 'documento_cortesia'], true)) {
            throw new \RuntimeException('local_i18n_nonlocal_identity');
        }
        $identity = in_array($line, ['free_cortesia', 'documento_cortesia'], true) ? 'free_cortesia' : 'free_simplificada';
        $existing = FB_Local_I18n_Store::read($id, $identity);
        if ($existing !== null) {
            self::check_currency($payload, $existing);
            self::check_numeric($payload);
            return $existing;
        }
        if (FB_Local_I18n_Store::historical($id, $identity) !== null) {
            throw new \RuntimeException('local_i18n_historical_template_unavailable');
        }
        if (FB_Local_I18n_Store::has_legacy_evidence($id, $identity)) { return null; }
        self::check_numeric($payload);
        $record = self::capture((string) ($payload['currency'] ?? ''), $locale, $identity);
        return FB_Local_I18n_Store::persist($id, $identity, $record);
    }

    private static function check_currency(array $payload, array $record): void
    {
        if (($payload['currency'] ?? '') !== $record['currency']) { throw new \RuntimeException('local_i18n_currency_conflict'); }
    }

    private static function check_numeric(array $payload): void
    {
        foreach (['subtotal', 'tax', 'shipping', 'discount', 'total'] as $key) {
            if (!array_key_exists($key, $payload['totals'] ?? []) || !is_numeric($payload['totals'][$key]) || !is_finite((float) $payload['totals'][$key])) {
                throw new \RuntimeException('local_i18n_numeric_authority_missing');
            }
        }
        foreach ($payload['items'] ?? [] as $line) {
            foreach (['unit_price', 'total'] as $key) {
                if (!isset($line[$key]) || !is_numeric($line[$key]) || !is_finite((float) $line[$key])) { throw new \RuntimeException('local_i18n_numeric_authority_missing'); }
            }
        }
        foreach ($payload['tax_breakdown'] ?? [] as $line) {
            foreach (['base', 'amount', 'rate'] as $key) {
                if (!isset($line[$key]) || !is_numeric($line[$key]) || !is_finite((float) $line[$key])) { throw new \RuntimeException('local_i18n_numeric_authority_missing'); }
            }
        }
    }

    public static function money($amount, array $record): string
    {
        if (!is_numeric($amount) || !is_finite((float) $amount)) { throw new \RuntimeException('local_i18n_numeric_authority_missing'); }
        $f = $record['display_profile'];
        $text = number_format((float) $amount, $f['decimals'], $f['decimal_separator'], $f['thousands_separator']);
        return strtr($f['currency_pattern'], ['{amount}' => $text, '{space}' => $f['currency_spacing'], '{symbol}' => $record['source_context']['currency_symbol']]);
    }

    public static function project(array $view, array $record): array
    {
        self::validate($record); self::check_currency($view, $record); self::check_numeric($view);
        $type = (string) ($view['document']['document_type'] ?? ($view['document']['type'] ?? 'simplified_invoice'));
        $identity = $type === 'courtesy_document' ? 'free_cortesia' : 'free_simplificada';
        if ($record['document_identity'] !== $identity) { throw new \RuntimeException('local_i18n_identity_mismatch'); }
        $m = $record['source_context']['messages'];
        $view['_fb_local_i18n'] = $record;
        $view['document']['document_label'] = $m[$identity === 'free_cortesia' ? 'document.title.courtesy' : 'document.title.simplified_invoice'];
        $view['doc']['label'] = $view['document']['document_label'];
        // An explicit text is data unless its code-generated origin is proven by the caller.
        $footer = $view['footer'] ?? [];
        if (($footer['mode'] ?? 'default') === 'default' && (empty($footer['text']) || !empty($view['_fb_local_generated_footer']))) {
            $view['footer']['mode'] = 'default';
            $view['footer']['text'] = $m[$identity === 'free_cortesia' ? 'footer.courtesy' : 'footer.invoice'];
        }
        return $view;
    }
}
