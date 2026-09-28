<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adaptador Free sobre el store generico de numeracion local.
 */
class FB_Free_Numbering_Simplificada
{
    private const PLAN_SCOPE = 'free';
    private const LINE = 'simplificada';
    private const COURTESY_LINE = 'free_cortesia';
    private const DEFAULT_PREFIX = 'FSFR';
    private const COURTESY_PREFIX = 'DCFR';
    private const DEFAULT_PADDING = 4;
    private const MAX_PER_SERIES_YEAR = 9999;
    private const CONFIG_OPTION = 'dacar_fb_free_numbering_config_v1';

    /**
     * @return array<string,mixed>
     */
    public static function assign(int $document_id, $issued_at): array
    {
        if ($document_id <= 0) {
            return self::error_result($document_id, 0, self::LINE, 'invalid_document_id');
        }

        $year = self::resolve_year($issued_at);
        if ($year <= 0) {
            return self::error_result($document_id, 0, self::LINE, 'invalid_issued_at');
        }

        $config = self::get_format_config();

        return self::assign_line(
            $document_id,
            $year,
            self::LINE,
            self::DEFAULT_PREFIX,
            (int) $config['padding'],
            $config,
            self::MAX_PER_SERIES_YEAR
        );
    }

    /**
     * @return array<string,mixed>
     */
    public static function assign_courtesy(int $document_id, $issued_at): array
    {
        if ($document_id <= 0) {
            return self::error_result($document_id, 0, self::COURTESY_LINE, 'invalid_document_id');
        }

        $year = self::resolve_year($issued_at);
        if ($year <= 0) {
            return self::error_result($document_id, 0, self::COURTESY_LINE, 'invalid_issued_at');
        }

        return self::assign_line(
            $document_id,
            $year,
            self::COURTESY_LINE,
            self::COURTESY_PREFIX,
            self::DEFAULT_PADDING,
            [
                'prefix' => self::COURTESY_PREFIX . '/',
                'separator' => '/',
                'suffix' => '',
                'padding' => self::DEFAULT_PADDING,
            ],
            self::MAX_PER_SERIES_YEAR
        );
    }

    public static function get_assignment(int $document_id): ?array
    {
        return self::get_line_assignment($document_id, self::LINE, self::DEFAULT_PREFIX);
    }

    public static function get_courtesy_assignment(int $document_id): ?array
    {
        return self::get_line_assignment($document_id, self::COURTESY_LINE, self::COURTESY_PREFIX);
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_year_state(int $year, string $series_key = ''): array
    {
        return self::get_line_year_state($year, self::LINE, self::DEFAULT_PREFIX);
    }

    /**
     * @return array<string,mixed>
     */
    public static function get_courtesy_year_state(int $year, string $series_key = ''): array
    {
        return self::get_line_year_state($year, self::COURTESY_LINE, self::COURTESY_PREFIX);
    }

    /**
     * @param array<string,mixed> $format
     * @return array<string,mixed>
     */
    private static function assign_line(
        int $document_id,
        int $year,
        string $line,
        string $series,
        int $padding,
        array $format,
        int $max_sequence = 0
    ): array {
        if (!class_exists(__NAMESPACE__ . '\FB_Numbering_Series_Store')) {
            return self::error_result($document_id, $year, $line, 'series_store_unavailable');
        }

        $stored = FB_Numbering_Series_Store::assign_next(
            self::PLAN_SCOPE,
            $line,
            $series,
            $year,
            $padding,
            (string) $document_id,
            static function (int $sequence_value, int $sequence_year, int $effective_padding) use ($format): string {
                $format['padding'] = $effective_padding;
                return self::format_number($sequence_value, $sequence_year, $format);
            },
            $max_sequence
        );
        if (
            empty($stored)
            || ($stored['status'] ?? '') === 'error'
            || absint($stored['sequence_value'] ?? 0) <= 0
        ) {
            return self::error_result(
                $document_id,
                $year,
                $line,
                (string) ($stored['error_code'] ?? 'series_assignment_failed')
            );
        }

        $sequence_value = absint($stored['sequence_value']);
        $effective_padding = max(1, absint($stored['padding'] ?? $padding));
        $formatted_number = (string) ($stored['formatted_number'] ?? '');
        if ($formatted_number === '') {
            return self::error_result($document_id, $year, $line, 'formatted_number_missing');
        }
        $normalized = self::normalize_formatted_number($formatted_number);

        return [
            'document_id' => $document_id,
            'numbering_line' => $line,
            'numbering_series' => sanitize_key($series),
            'sequence_year' => $year,
            'sequence_value' => $sequence_value,
            'padding' => $effective_padding,
            'formatted_number' => $formatted_number,
            'logical_key' => (string) ($normalized['logical_key'] ?? ''),
            'status' => (string) ($stored['status'] ?? 'assigned'),
            'assigned_at' => (string) ($stored['assigned_at'] ?? ''),
            'source' => $line === self::COURTESY_LINE ? 'courtesy_local' : 'free_local',
            'document_scope' => $line === self::COURTESY_LINE ? 'non_fiscal' : 'free_local',
            'error_code' => '',
        ];
    }

    /**
     */
    private static function get_line_assignment(int $document_id, string $line, string $series): ?array
    {
        if ($document_id <= 0 || !class_exists(__NAMESPACE__ . '\FB_Numbering_Series_Store')) {
            return null;
        }

        $stored = FB_Numbering_Series_Store::get_assignment(self::PLAN_SCOPE, $line, (string) $document_id);
        if (empty($stored) || absint($stored['sequence_value'] ?? 0) <= 0) {
            return null;
        }

        $year = absint($stored['sequence_year'] ?? 0);
        $padding = max(1, absint($stored['padding'] ?? self::DEFAULT_PADDING));
        $formatted_number = (string) ($stored['formatted_number'] ?? '');
        if ($formatted_number === '') {
            return null;
        }
        $normalized = self::normalize_formatted_number($formatted_number);

        return [
            'document_id' => $document_id,
            'numbering_line' => $line,
            'numbering_series' => sanitize_key($series),
            'sequence_year' => $year,
            'sequence_value' => absint($stored['sequence_value']),
            'padding' => $padding,
            'formatted_number' => $formatted_number,
            'logical_key' => (string) ($normalized['logical_key'] ?? ''),
            'status' => 'already_assigned',
            'assigned_at' => (string) ($stored['assigned_at'] ?? ''),
            'source' => $line === self::COURTESY_LINE ? 'courtesy_local' : 'free_local',
            'document_scope' => $line === self::COURTESY_LINE ? 'non_fiscal' : 'free_local',
            'error_code' => '',
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function get_line_year_state(int $year, string $line, string $series): array
    {
        if ($year <= 0 || !class_exists(__NAMESPACE__ . '\FB_Numbering_Series_Store')) {
            return [];
        }

        $state = FB_Numbering_Series_Store::get_state(self::PLAN_SCOPE, $line, $series, $year);
        if (empty($state)) {
            return [];
        }

        return [
            'numbering_line' => $line,
            'numbering_series' => sanitize_key($series),
            'sequence_year' => $year,
            'last_sequence_value' => absint($state['last_counter'] ?? 0),
            'padding' => absint($state['padding'] ?? self::DEFAULT_PADDING),
            'updated_at' => (string) ($state['updated_at'] ?? ''),
            'source' => 'free_local_table',
        ];
    }

    private static function resolve_year($issued_at): int
    {
        if ($issued_at instanceof \DateTimeInterface) {
            return (int) $issued_at->format('Y');
        }

        if (is_numeric($issued_at)) {
            return (int) gmdate('Y', (int) $issued_at);
        }

        if (is_string($issued_at) && trim($issued_at) !== '') {
            $timestamp = strtotime($issued_at);
            if ($timestamp !== false) {
                return (int) gmdate('Y', $timestamp);
            }
        }

        return 0;
    }

    /**
     * @param array<string,mixed> $config
     */
    private static function format_number(int $sequence_value, int $year, array $config): string
    {
        $padding = max(1, absint($config['padding'] ?? self::DEFAULT_PADDING));
        $plain = str_pad((string) $sequence_value, $padding, '0', STR_PAD_LEFT);

        return (string) ($config['prefix'] ?? '')
            . $plain
            . (string) ($config['separator'] ?? '/')
            . $year
            . (string) ($config['suffix'] ?? '');
    }

    /**
     * @return array<string,mixed>
     */
    private static function get_format_config(): array
    {
        $config = get_option(self::CONFIG_OPTION, []);
        if (!is_array($config)) {
            $config = [];
        }
        return [
            'prefix' => self::DEFAULT_PREFIX . '/',
            'series_key' => sanitize_key(self::DEFAULT_PREFIX),
            'suffix' => isset($config['suffix']) ? sanitize_text_field((string) $config['suffix']) : '',
            'separator' => isset($config['separator']) && $config['separator'] !== ''
                ? sanitize_text_field((string) $config['separator'])
                : '/',
            'padding' => self::DEFAULT_PADDING,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function normalize_formatted_number(string $formatted_number): array
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Document_Number_Normalizer')) {
            return FB_Document_Number_Normalizer::normalize($formatted_number);
        }

        return [
            'raw' => $formatted_number,
            'series' => '',
            'sequence_value' => 0,
            'sequence_year' => 0,
            'logical_key' => '',
            'is_valid' => false,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function error_result(int $document_id, int $year, string $line, string $error_code): array
    {
        $is_courtesy = $line === self::COURTESY_LINE;

        return [
            'document_id' => $document_id,
            'numbering_line' => $line,
            'numbering_series' => sanitize_key($is_courtesy ? self::COURTESY_PREFIX : self::DEFAULT_PREFIX),
            'sequence_year' => $year,
            'sequence_value' => 0,
            'padding' => self::DEFAULT_PADDING,
            'formatted_number' => '',
            'logical_key' => '',
            'status' => 'error',
            'assigned_at' => '',
            'source' => $is_courtesy ? 'courtesy_local' : 'free_local',
            'document_scope' => $is_courtesy ? 'non_fiscal' : 'free_local',
            'error_code' => sanitize_key($error_code) ?: 'numbering_failed',
        ];
    }
}
