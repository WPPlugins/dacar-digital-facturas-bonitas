<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Render_Switch
{
    public const MODE_LOCAL_DOMPDF = 'local_dompdf';
    public const PAGINATION_NONE = 'none';

    public static function decide($plan_tier, array $template_meta = [], $context = 'pdf')
    {
        return [
            'mode' => self::MODE_LOCAL_DOMPDF,
            'render_mode' => self::MODE_LOCAL_DOMPDF,
            'pagination_mode' => self::PAGINATION_NONE,
            'context' => self::normalize_context($context),
            'source' => 'free_local',
        ];
    }

    public static function normalize_render_mode($value)
    {
        return self::MODE_LOCAL_DOMPDF;
    }

    public static function normalize_pagination_mode($value)
    {
        return self::PAGINATION_NONE;
    }

    private static function normalize_context($value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : 'pdf';
        return in_array($value, ['pdf', 'preview'], true) ? $value : 'pdf';
    }
}
