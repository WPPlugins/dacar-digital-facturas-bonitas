<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Numbering_Series
{
    public const ERROR_INVALID = 'fb_numbering_series_invalid';
    public const ERROR_RESERVED = 'fb_numbering_series_reserved';

    /**
     * @return array{ok:bool,series:string,prefix:string,error_code:string}
     */
    public static function canonicalize($value, bool $reject_reserved = true): array
    {
        if (!is_scalar($value)) {
            return self::error(self::ERROR_INVALID);
        }

        $series = strtoupper(trim((string) $value));
        if (substr($series, -1) === '/') {
            $series = substr($series, 0, -1);
        }
        if (preg_match('/^[A-Z0-9]{1,7}(?:\/[A-Z0-9]{1,7})?$/', $series) !== 1) {
            return self::error(self::ERROR_INVALID);
        }
        if ($reject_reserved && self::has_reserved_root($series)) {
            return self::error(self::ERROR_RESERVED);
        }

        return [
            'ok' => true,
            'series' => $series,
            'prefix' => $series . '/',
            'error_code' => '',
        ];
    }

    public static function has_reserved_root(string $series): bool
    {
        $root = explode('/', strtoupper($series), 2)[0] ?? '';
        return in_array($root, ['FSFR', 'DCFR'], true);
    }

    private static function error(string $code): array
    {
        return ['ok' => false, 'series' => '', 'prefix' => '', 'error_code' => $code];
    }
}
