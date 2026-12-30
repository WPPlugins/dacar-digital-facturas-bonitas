<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Feature_Typography
{
    private const DEFAULT_FONT = 'inter';

    private const BASIC_FIXED_PACK = [
        'inter',
        'montserrat',
        'playfair-display',
        'source-sans-3',
    ];

    private const PRO_SELECTABLE_PACK = [
        'inter',
        'montserrat',
        'playfair-display',
        'source-sans-3',
        'merriweather',
        'lato',
        'eb-garamond',
        'oswald',
    ];

    private const PROPLUS_CLOUD_CATALOG = [
        'arimo',
        'tinos',
        'carlito',
        'caladea',
        'cousine',
        'libre-baskerville',
        'eb-garamond',
        'crimson-text',
        'pt-sans',
        'pt-serif',
        'noto-sans',
        'noto-serif',
        'source-sans-3',
        'source-serif-4',
        'lato',
        'open-sans',
        'roboto',
        'roboto-slab',
        'merriweather',
        'playfair-display',
        'alegreya',
        'alegreya-sans',
        'bitter',
        'spectral',
        'cardo',
        'cormorant-garamond',
        'gentium-plus',
        'old-standard-tt',
        'vollkorn',
        'literata',
        'inter',
        'poppins',
        'montserrat',
        'raleway',
        'nunito',
        'work-sans',
        'dm-sans',
        'manrope',
        'rubik',
        'mulish',
        'urbanist',
        'karla',
        'fira-sans',
        'ibm-plex-sans',
        'ibm-plex-serif',
        'exo-2',
        'oxygen',
        'hind',
        'assistant',
        'titillium-web',
        'bebas-neue',
        'oswald',
        'anton',
        'archivo-black',
        'league-spartan',
        'rock-salt',
        'pacifico',
        'lobster',
        'abril-fatface',
        'fredoka',
    ];

    /** Display metadata for the template 02 logo; existing payload weights stay valid. */
    public static function single_weight_logo_fonts(): array
    {
        return ['abril-fatface', 'anton', 'archivo-black', 'bebas-neue', 'lobster', 'pacifico', 'rock-salt'];
    }

    public static function build(array $typography, array $capabilities): array
    {
        $warnings = [];
        $mode = self::normalize_mode(isset($capabilities['typography_mode']) ? (string) $capabilities['typography_mode'] : 'fixed');
        $requested = self::font_slug($typography['font_family'] ?? self::DEFAULT_FONT);

        $selected = self::DEFAULT_FONT;
        $available = [self::DEFAULT_FONT];
        $selectable = false;
        $cloud_catalog = false;

        if ($mode === 'fixed') {
            if ($requested !== self::DEFAULT_FONT) {
                $warnings[] = 'typography_free_fixed_font';
            }
        } elseif ($mode === 'curated_basic') {
            $available = self::BASIC_FIXED_PACK;
            $selectable = !empty($capabilities['typography_user_selectable']);
            if ($selectable && in_array($requested, $available, true)) {
                $selected = $requested;
            } elseif ($requested !== self::DEFAULT_FONT && in_array($requested, $available, true)) {
                $warnings[] = 'typography_basic_pack_not_user_selectable';
            } elseif ($requested !== self::DEFAULT_FONT) {
                $warnings[] = 'typography_basic_font_degraded';
            }
        } elseif ($mode === 'curated_pro') {
            $available = self::PRO_SELECTABLE_PACK;
            $selectable = true;
            if (in_array($requested, $available, true)) {
                $selected = $requested;
            } else {
                $warnings[] = 'typography_pro_font_degraded';
            }
        } elseif ($mode === 'curated_proplus') {
            $available = self::PROPLUS_CLOUD_CATALOG;
            $selected = $requested !== '' ? $requested : self::DEFAULT_FONT;
            $selectable = true;
            $cloud_catalog = true;
            if (!in_array($selected, $available, true)) {
                $selected = self::DEFAULT_FONT;
                $warnings[] = 'typography_proplus_font_degraded';
            }
        }

        return [
            'contract' => 'typography_v1',
            'mode' => $mode,
            'font_family' => $selected,
            'requested_font_family' => $requested,
            'available_fonts' => $available,
            'fixed_pack' => $mode === 'curated_basic' ? self::BASIC_FIXED_PACK : [],
            'policy' => [
                'free_fixed' => $mode === 'fixed',
                'basic_fixed_pack' => $mode === 'curated_basic',
                'pro_selectable_pack' => $mode === 'curated_pro',
                'proplus_cloud_catalog' => $mode === 'curated_proplus',
                'user_selectable' => $selectable,
                'zones_enabled' => false,
                'regions_enabled' => false,
                'cloud_catalog' => $cloud_catalog,
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    public static function available_fonts_for_mode(string $mode): array
    {
        $mode = self::normalize_mode($mode);

        if ($mode === 'curated_basic') {
            return self::BASIC_FIXED_PACK;
        }

        if ($mode === 'curated_pro') {
            return self::PRO_SELECTABLE_PACK;
        }

        if ($mode === 'curated_proplus') {
            return self::PROPLUS_CLOUD_CATALOG;
        }

        return [self::DEFAULT_FONT];
    }

    private static function normalize_mode(string $mode): string
    {
        return in_array($mode, ['fixed', 'curated_basic', 'curated_pro', 'curated_proplus'], true)
            ? $mode
            : 'fixed';
    }

    private static function font_slug($value): string
    {
        $value = is_string($value) ? sanitize_key($value) : '';
        return $value !== '' ? $value : self::DEFAULT_FONT;
    }
}
