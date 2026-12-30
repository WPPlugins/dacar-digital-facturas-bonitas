<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/** Coordinates the Free series freeze with the owner-bound Cerebro receipt. */
final class FB_Numbering_Transfer
{
    public static function sync(array $settings, array $mode): array
    {
        if (!in_array(($mode['selected_mode'] ?? ''), ['legal_invoice', 'simplified_invoice', 'courtesy_document'], true)) {
            return ['ok' => true];
        }
        $kind = $mode['selected_mode'] === 'courtesy_document' ? 'courtesy' : 'simplified';
        $line = $kind === 'courtesy' ? 'free_cortesia' : 'simplificada';
        $series = $kind === 'courtesy' ? 'DCFR' : 'FSFR';
        try {
            $effective = FB_Billing_Settings_Payload::build($settings);
            if (empty($effective['ok'])) {
                return self::failure('fb_numbering_transfer_settings_unavailable');
            }
            if (($effective['payload']['numbering'][$kind]['series'] ?? '') !== $series) {
                return ['ok' => true];
            }
            $identity = [
                'installation_id' => FB_Connection_Credentials_Store::installation_id(),
                'site_id' => FB_Connection_Credentials_Store::site_id(),
            ];
            $intent = FB_Numbering_Series_Store::transfer_intent($line);
            if ($intent !== null) {
                if ($intent['installation_id'] !== $identity['installation_id'] || $intent['site_id'] !== $identity['site_id']) {
                    return self::failure('fb_numbering_transfer_reconciliation_required');
                }
                if (!empty($intent['receipt'])) {
                    return ['ok' => true];
                }
            } else {
                $capability = FB_Cerebro_Client::numbering_transfer(['probe' => true]);
                if (($capability['error_code'] ?? '') === 'fb_action_not_implemented') {
                    // A server deployed before the cut retains its existing connected behavior.
                    return ['ok' => true];
                }
                if (empty($capability['ok']) || ($capability['data']['supported'] ?? false) !== true) {
                    return self::failure('fb_numbering_transfer_unavailable');
                }
                if ($kind === 'simplified' && ($capability['data']['preflight'] ?? false) !== true) {
                    return self::failure('fb_numbering_transfer_preflight_unavailable');
                }
                $seller = $effective['payload']['seller'];
                $intent = FB_Numbering_Series_Store::freeze_free_series($line, strtolower($series),
                    static function (array $counters, array $assignments) use ($kind, $series, $seller, $identity): array {
                        $transfer = self::capture($kind, $series, $seller, $counters, $assignments);
                        if ($kind === 'simplified') {
                            // Compare with BIS before persisting the local freeze. BIS
                            // must still validate again when the frozen intent is committed.
                            $check = FB_Cerebro_Client::numbering_transfer(['preflight' => true, 'transfer' => $transfer]);
                            if (empty($check['ok']) || ($check['data']['eligible'] ?? false) !== true) {
                                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The preflight code aborts the freeze and is normalized in failure().
                                throw new \RuntimeException((string) ($check['error_code'] ?? 'fb_numbering_transfer_preflight_unavailable'));
                            }
                        }
                        return $identity + ['transfer' => $transfer];
                    });
                if ($intent['installation_id'] !== $identity['installation_id'] || $intent['site_id'] !== $identity['site_id']) {
                    return self::failure('fb_numbering_transfer_reconciliation_required');
                }
            }
            $response = FB_Cerebro_Client::numbering_transfer(['transfer' => $intent['transfer']]);
            $receipt = $response['data']['receipt'] ?? [];
            $hash = $receipt['request_hash'] ?? '';
            if (!empty($response['ok']) && ($receipt['series'] ?? '') === $series
                && is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1
                && FB_Numbering_Series_Store::confirm_free_transfer($line, $intent, $hash)) {
                return ['ok' => true];
            }
            return self::failure((string) ($response['error_code'] ?? 'fb_numbering_transfer_receipt_invalid'));
        } catch (\RuntimeException $error) {
            return self::failure($error->getMessage());
        }
    }

    private static function capture(string $kind, string $series, array $seller, array $counters, array $assignments): array
    {
        $vat = $kind === 'simplified' ? self::vat_key((string) ($seller['vat'] ?? '')) : '';
        if ($kind === 'simplified' && ($vat === '' || ($seller['country'] ?? '') !== 'ES')) {
            throw new \RuntimeException('fb_numbering_transfer_issuer_required');
        }
        $format = $kind === 'simplified' ? FB_Free_Numbering_Simplificada::get_format_config()
            : ['separator' => '/', 'suffix' => '', 'padding' => 4];
        $years = [];
        foreach ($counters as $counter) {
            $last = (int) $counter['last_counter'];
            if ($last > 0) {
                $years[(int) $counter['exercise_year']] = $last;
            }
        }
        $expectedDocuments = [];
        $assignedMaxima = [];
        foreach ($assignments as $assignment) {
            $year = (int) $assignment['exercise_year'];
            $value = (int) $assignment['sequence_value'];
            $visible = trim(FB_Free_Numbering_Simplificada::format_number($value, $year, $format + ['prefix' => $series . '/']));
            if ($value < 1 || $value > ($years[$year] ?? 0) || (int) $assignment['padding'] !== 4
                || $visible !== $assignment['formatted_number']) {
                throw new \RuntimeException('fb_numbering_transfer_reconciliation_required');
            }
            $expectedDocuments[$assignment['document_key']] = $assignment['formatted_number'];
            $assignedMaxima[$year] = max($value, $assignedMaxima[$year] ?? 0);
        }
        if ($kind === 'simplified') {
            foreach ($years as $year => $last) {
                if (($assignedMaxima[$year] ?? 0) !== $last) {
                    throw new \RuntimeException('fb_numbering_transfer_local_evidence_missing');
                }
            }
            self::verify_local_sellers($expectedDocuments, $vat);
        }
        $history = [];
        foreach ($years as $year => $last) {
            $history[] = ['year' => $year, 'last' => $last];
        }
        return [
            'issuer_vat' => $vat,
            'document_type' => $kind,
            'time_zone' => 'UTC',
            'format' => ['separator' => $format['separator'], 'suffix' => $format['suffix']],
            'years' => $history,
        ];
    }

    private static function verify_local_sellers(array $pending, string $vat): void
    {
        if ($pending === []) {
            return;
        }
        $page = 1;
        do {
            $orders = wc_get_orders([
                'limit' => 200, 'paged' => $page++, 'return' => 'ids',
                'type' => 'shop_order', 'orderby' => 'ID', 'order' => 'ASC',
            ]);
            if (!is_array($orders)) {
                break;
            }
            foreach ($orders as $id) {
                $key = hash('sha256', (string) $id);
                if (!isset($pending[$key])) {
                    continue;
                }
                $snapshot = FB_Local_Emission_Store::read((int) $id);
                if ($snapshot === null) {
                    throw new \RuntimeException('fb_numbering_transfer_local_evidence_missing');
                }
                $historical = $snapshot['source']['payload']['seller'] ?? [];
                if (($snapshot['assignment']['formatted_number'] ?? '') !== $pending[$key]) {
                    throw new \RuntimeException('fb_numbering_transfer_reconciliation_required');
                }
                if (($historical['country'] ?? '') !== 'ES' || self::vat_key((string) ($historical['vat'] ?? '')) !== $vat) {
                    throw new \RuntimeException('fb_numbering_transfer_local_issuer_mismatch');
                }
                unset($pending[$key]);
            }
        } while ($pending !== [] && count($orders) === 200);
        if ($pending !== []) {
            throw new \RuntimeException('fb_numbering_transfer_local_evidence_missing');
        }
    }

    private static function vat_key(string $value): string
    {
        $key = preg_replace('/[\s.\-]+/', '', strtoupper($value));
        $key = preg_replace('/^ES/', '', (string) $key);
        return is_string($key) && preg_match('/^[A-Z0-9]{3,32}$/D', $key) === 1 ? $key : '';
    }

    private static function failure(string $code): array
    {
        return ['ok' => false, 'error_code' => sanitize_key($code)];
    }
}
