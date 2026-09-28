<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Normaliza numeros documentales a una identidad logica comparable.
 *
 * No busca documentos ni decide existencia. Solo parsea el texto recibido.
 */
class FB_Document_Number_Normalizer
{
    /**
     * @return array<string,mixed>
     */
    public static function normalize($raw): array
    {
        $raw = trim((string) $raw);
        $empty = [
            'raw' => $raw,
            'series' => '',
            'sequence_value' => 0,
            'sequence_year' => 0,
            'logical_key' => '',
            'is_valid' => false,
        ];

        if ($raw === '') {
            return $empty;
        }

        if (preg_match('/(?:\/\/|--|\/-|-\/)/', $raw) === 1
            || preg_match('/^[^A-Za-z0-9]|[^A-Za-z0-9]$/', $raw) === 1) {
            return $empty;
        }

        $tokens = preg_split('/[^A-Za-z0-9]+/', $raw);
        if (!is_array($tokens) || count($tokens) < 3 || count($tokens) > 4) {
            return $empty;
        }

        $year_token = (string) array_pop($tokens);
        $sequence_token = (string) array_pop($tokens);
        if (preg_match('/^\d{4}$/', $year_token) !== 1
            || (int) $year_token < 1900
            || (int) $year_token > 2199
            || preg_match('/^\d+$/', $sequence_token) !== 1
            || (int) $sequence_token < 1) {
            return $empty;
        }

        $series_result = FB_Numbering_Series::canonicalize(implode('/', $tokens), false);
        if (empty($series_result['ok'])) {
            return $empty;
        }

        $series = (string) $series_result['series'];
        $year = (int) $year_token;
        $sequence_value = (int) $sequence_token;
        $logical_key = $series . '|' . $year . '|' . $sequence_value;

        return [
            'raw' => $raw,
            'series' => $series,
            'sequence_value' => $sequence_value,
            'sequence_year' => $year,
            'logical_key' => $logical_key,
            'is_valid' => true,
        ];
    }
}
