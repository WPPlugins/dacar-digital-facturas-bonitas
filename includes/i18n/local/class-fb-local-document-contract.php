<?php
namespace DacarDigital\FacturasBonitas;
if (!defined('ABSPATH')) { exit; }

/** Local presentation contract. Distinct from historical V2 and remote pricing_v2. */
final class FB_Local_Document_Contract
{
    public const META = '_dacar_fb_local_document_contract_v2';
    private const TEMPLATES = [
        'general' => ['slug' => 'minimal-local-general-v1', 'sha256' => 'cb0752a4a6e05b57e6b15212942399ca7eb2e59e91759a833801f646a324cde5'],
        'sales_tax' => ['slug' => 'minimal-local-sales-tax-v1', 'sha256' => '3f27815884f845a2af9555531f10c48b415b491e609b0fb5c49fb93edd4793b6'],
    ];

    // The stored descriptors identify captured documents. These hashes identify the installed PHP files.
    private const TEMPLATE_FILE_SHA256 = [
        'general' => 'bfecdd03fdfc3e467768d371fb03d1b16f0da6646a1eb66e4ec71c2351ae30b4',
        'sales_tax' => '65b45eabf163ff71ec8844dadf5785ca03108ca58c4010d7d285c5b8b82832e5',
    ];

    public static function existing(int $id): array
    {
        $order = FB_Order_Meta::get_order($id);
        if (!$order) { throw new \RuntimeException('local_contract_order_missing'); }
        $order->read_meta_data(true);
        foreach (['_dacar_fb_document_remote_obligation_v1', '_dacar_fb_vf_facts_reserved_v1', '_dacar_fb_previous_remote_output_v1'] as $key) {
            if ($order->get_meta($key, true) !== '') { throw new \RuntimeException('local_contract_remote_obligation'); }
        }
        $raw = $order->get_meta(self::META, true);
        $found = [];
        if ($raw !== '') {
            if (!is_array($raw)) { throw new \RuntimeException('local_contract_invalid'); }
            self::validate($raw);
            $found[] = ['kind' => 'new', 'record' => $raw];
        }
        foreach (['free_simplificada', 'free_cortesia'] as $identity) {
            $v1 = FB_Local_I18n_Store::read($id, $identity);
            $old = FB_Local_I18n_Store::historical($id, $identity);
            if ($v1 !== null) { $found[] = ['kind' => 'v1', 'record' => $v1]; }
            if ($old !== null) { $found[] = ['kind' => 'historical', 'record' => $old]; }
        }
        if (count($found) > 1) { throw new \RuntimeException('local_contract_identity_conflict'); }
        if ($found) { return $found[0]; }
        foreach (['free_simplificada', 'free_cortesia'] as $identity) {
            if (FB_Local_I18n_Store::has_legacy_evidence($id, $identity)) {
                return ['kind' => 'legacy_unverifiable', 'record' => null];
            }
        }
        return ['kind' => 'absent', 'record' => null];
    }

    public static function capture(array $payload, array $decision, array $settings, string $locale): array
    {
        $type = (string) ($decision['document_type'] ?? '');
        $country = FB_Store_Territory::resolve()['country'];
        $identity = $type === 'courtesy_document' ? 'free_cortesia' : 'free_simplificada';
        $family = $type === 'courtesy_document' && $country === 'US' ? 'sales_tax' : 'general';
        $brand = (array) ($settings['branding'] ?? []);
        $watermark = (array) ($settings['watermark'] ?? []);
        $text = !empty($watermark['enabled']) ? trim(wp_strip_all_tags((string) ($watermark['text'] ?? ''))) : '';
        $text = function_exists('mb_substr') ? mb_substr($text, 0, 20) : substr($text, 0, 20);
        $record = [
            'schema' => 'fb_local_document_v2', 'schema_version' => 2,
            'document_identity' => $identity, 'document_type' => $type, 'country' => $country,
            'family' => $family, 'family_version' => 1, 'template' => self::TEMPLATES[$family],
            'i18n' => FB_Local_Document_I18n::capture((string) ($payload['currency'] ?? ''), $locale, $identity),
            'visual' => [
                'brand_text' => (string) ($brand['text'] ?? ''),
                'brand_align' => in_array($brand['align'] ?? '', ['left', 'center'], true) ? $brand['align'] : 'left',
                'background' => ($settings['colors']['bg_main'] ?? '') === '#A7D8F5' ? '#A7D8F5' : '#FFFFFF',
                'watermark_text' => $text,
            ],
        ];
        $record['hash'] = \FBTE_DocumentI18n::hash($record);
        self::validate($record);
        self::validate_payload($payload, $record);
        return $record;
    }

    public static function validate(array $record): void
    {
        $keys = array_keys($record); sort($keys);
        if ($keys !== ['country', 'document_identity', 'document_type', 'family', 'family_version', 'hash', 'i18n', 'schema', 'schema_version', 'template', 'visual']
            || $record['schema'] !== 'fb_local_document_v2' || $record['schema_version'] !== 2
            || !is_string($record['country']) || ($record['country'] !== '' && !preg_match('/^[A-Z]{2}$/D', $record['country']))
            || !in_array($record['document_type'], ['simplified_invoice', 'generic_invoice', 'courtesy_document'], true)
            || !is_array($record['i18n']) || !is_array($record['visual']) || !is_string($record['hash'])) {
            throw new \RuntimeException('local_contract_invalid');
        }
        $type = $record['document_type'];
        $identity = $type === 'courtesy_document' ? 'free_cortesia' : 'free_simplificada';
        $family = $type === 'courtesy_document' && $record['country'] === 'US' ? 'sales_tax' : 'general';
        if ($record['family'] !== $family || $record['family_version'] !== 1
            || $record['template'] !== self::TEMPLATES[$family] || $record['document_identity'] !== $identity
            || ($type === 'simplified_invoice' && $record['country'] !== 'ES')
            || ($type === 'generic_invoice' && $record['country'] === 'ES')) {
            throw new \RuntimeException('local_contract_identity_invalid');
        }
        FB_Local_Document_I18n::validate($record['i18n']);
        if ($record['i18n']['document_identity'] !== $identity) { throw new \RuntimeException('local_contract_identity_invalid'); }
        $v = $record['visual']; $keys = array_keys($v); sort($keys);
        if ($keys !== ['background', 'brand_align', 'brand_text', 'watermark_text']
            || !is_string($v['brand_text']) || !is_string($v['watermark_text'])
            || !in_array($v['brand_align'], ['left', 'center'], true)
            || !in_array($v['background'], ['#FFFFFF', '#A7D8F5'], true)) { throw new \RuntimeException('local_contract_visual_invalid'); }
        $hash = $record['hash']; unset($record['hash']);
        if (!hash_equals(\FBTE_DocumentI18n::hash($record), $hash)) { throw new \RuntimeException('local_contract_hash_invalid'); }
        self::template_path($record);
    }

    public static function template_path(array $record): string
    {
        $family = $record['family'] ?? '';
        if (!is_string($family) || !isset(self::TEMPLATES[$family]) || ($record['template'] ?? []) !== self::TEMPLATES[$family]) {
            throw new \RuntimeException('local_contract_template_invalid');
        }
        $path = DACAR_FACTURAS_BONITAS_PATH . 'templates/plantillas/' . self::TEMPLATES[$family]['slug'] . '.php';
        if (!is_readable($path) || is_link($path) || !hash_equals(self::TEMPLATE_FILE_SHA256[$family], hash_file('sha256', $path))) {
            throw new \RuntimeException('local_contract_template_unverifiable');
        }
        return $path;
    }

    public static function validate_payload(array $payload, array $record): void
    {
        if (($payload['currency'] ?? '') !== $record['i18n']['currency']
            || ($payload['document']['document_type'] ?? '') !== $record['document_type']) {
            throw new \RuntimeException('local_contract_payload_identity_mismatch');
        }
        // Retain the current 40-message numeric validation without changing its v1 reader.
        FB_Local_Document_I18n::project($payload, $record['i18n']);
        if (!isset($payload['items']) || !is_array($payload['items']) || !is_array($payload['seller'] ?? null) || !is_array($payload['buyer'] ?? null)) {
            throw new \RuntimeException('local_contract_payload_invalid');
        }
        foreach ($payload['items'] as $item) {
            if (!is_array($item) || !isset($item['qty']) || !is_numeric($item['qty']) || !is_finite((float) $item['qty'])) {
                throw new \RuntimeException('local_contract_payload_invalid');
            }
        }
        foreach (['shipping_tax', 'discount_tax'] as $key) {
            if (!isset($payload['totals'][$key]) || !is_numeric($payload['totals'][$key]) || !is_finite((float) $payload['totals'][$key])) {
                throw new \RuntimeException('local_contract_numeric_authority_missing');
            }
        }
        foreach ($payload['fees'] ?? [] as $fee) {
            foreach (['total', 'tax'] as $key) {
                if (!is_array($fee) || !isset($fee[$key]) || !is_numeric($fee[$key]) || !is_finite((float) $fee[$key])) {
                    throw new \RuntimeException('local_contract_numeric_authority_missing');
                }
            }
        }
        try { new \DateTimeImmutable((string) ($payload['date'] ?? ''), new \DateTimeZone('UTC')); }
        catch (\Exception $e) { throw new \RuntimeException('local_contract_date_invalid'); }
        if (empty($payload['date'])) { throw new \RuntimeException('local_contract_date_invalid'); }
    }

    public static function persist(int $id, array $record): array
    {
        self::validate($record);
        global $wpdb;
        if (!$wpdb || $id <= 0) {
            throw new \RuntimeException('local_contract_lock_unavailable');
        }
        $scope = DB_NAME . '|' . $wpdb->prefix . '|' . $id;
        $lock = 'dacar_fb_local_v2_' . substr(hash('sha256', $scope), 0, 40);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, 10)) !== '1') {
            throw new \RuntimeException('local_contract_lock_unavailable');
        }
        try {
            $existing = self::existing($id);
            if ($existing['kind'] === 'new') {
                if (!hash_equals($record['hash'], $existing['record']['hash'])) { throw new \RuntimeException('local_contract_conflict'); }
                return $existing['record'];
            }
            if ($existing['kind'] !== 'absent') { throw new \RuntimeException('local_contract_history_conflict'); }
            if (!FB_Order_Meta::set($id, self::META, $record)) { throw new \RuntimeException('local_contract_persistence_failed'); }
            $verified = self::existing($id);
            if ($verified['kind'] !== 'new' || !hash_equals($record['hash'], $verified['record']['hash'])) {
                throw new \RuntimeException('local_contract_persistence_failed');
            }
            return $verified['record'];
        } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
}
