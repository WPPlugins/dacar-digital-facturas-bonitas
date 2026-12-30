<?php

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

class FB_Bonitas_Visual_Config_Payload
{
    public const SCHEMA = 'fb-bonitas-visual-config-v1';
    public const SCHEMA_VERSION = 1;
    public const TEMPLATE_VERSION = 'fb_template_official_mvp_2026_v1';
    private const WATERMARK_TEXT_MAX_CHARS = 20;

    public static function build(array $settings): array
    {
        $settings = class_exists(__NAMESPACE__ . '\\FB_Bonitas_Settings')
            ? FB_Bonitas_Settings::read($settings)
            : $settings;

        return [
            'schema' => self::SCHEMA,
            'schema_version' => self::SCHEMA_VERSION,
            'template_id' => self::template_id($settings),
            'template_version' => self::TEMPLATE_VERSION,
            'visual' => self::visual($settings),
            'asset_refs' => self::asset_refs($settings),
        ];
    }

    public static function session_create_payload(array $settings): array
    {
        $proposal = self::build($settings);

        return [
            'template_id' => $proposal['template_id'],
            'template_version' => $proposal['template_version'],
            'client_schema' => self::SCHEMA,
            'ui_context' => [
                'source' => 'admin_template_card',
                'locale' => self::locale(),
            ],
        ];
    }

    public static function session_preview_payload(string $session_ref, array $settings, string $preview_document_type = 'simplified'): array
    {
        // Capture before settings/asset hooks can switch an administrative locale.
        $site_locale = function_exists('get_locale') ? (string) get_locale() : 'en_US';
        $preview = self::preview_document($preview_document_type, $site_locale);
        return self::with_asset_uploads($settings, [
            'session_ref' => sanitize_text_field($session_ref),
            'visual_config_proposal' => self::build($settings),
            'preview_document' => $preview,
		]);
    }

    public static function config_save_payload(array $settings, string $expected_config_hash): array
    {
		$expected_config_hash = strtolower(trim($expected_config_hash));
		if ($expected_config_hash !== '' && !preg_match('/^sha256:[a-f0-9]{64}$/', $expected_config_hash)) {
			throw new \InvalidArgumentException('fb_visual_expected_config_hash_invalid');
		}
		return self::with_asset_uploads($settings, [
            'visual_config_proposal' => self::build($settings),
			'expected_config_hash' => $expected_config_hash,
		]);
    }

	private static function with_asset_uploads(array $settings, array $payload): array
	{
		self::assert_visual_layer_exclusion($settings);
		if (
			isset($payload['visual_config_proposal'])
			&& is_array($payload['visual_config_proposal'])
			&& ($payload['visual_config_proposal']['asset_refs'] ?? null) === []
		) {
			$payload['visual_config_proposal']['asset_refs'] = (object) [];
		}
		if (!class_exists(__NAMESPACE__ . '\\FB_Bonitas_Visual_Asset_Transport')) {
			throw new \RuntimeException('fb_visual_asset_transport_unavailable');
		}
		$uploads = FB_Bonitas_Visual_Asset_Transport::uploads($settings);
		if ($uploads !== []) {
			$payload['asset_uploads'] = $uploads;
		}
		return $payload;
	}

    private static function visual(array $settings): array
    {
        $branding = self::array_value($settings, 'branding');
        $colors = self::array_value($settings, 'colors');
        $typography = self::array_value($settings, 'typography');
        $watermark = self::array_value($settings, 'watermark');
        $footer = self::array_value($settings, 'footer');

        return [
            'branding' => self::branding($branding),
            'colors' => self::colors($colors),
            'typography' => [
                'font_family' => self::key($typography['font_family'] ?? 'inter', 'inter'),
            ],
            'footer' => [
                'text' => self::footer_text($footer['text'] ?? ''),
            ],
            'watermark' => self::watermark($watermark),
            'corporate_background' => self::corporate_background($settings),
        ];
    }

    private static function branding(array $branding): array
    {
        $logo_ref = '';
        $logo_text_size = self::allowed_key($branding['logo_text_size'] ?? 'm', ['s', 'm', 'l'], 'm');
        $logo_image_size = self::allowed_key($branding['logo_image_size'] ?? 'm', ['s', 'm', 'l'], 'm');
        if (self::allowed_key($branding['logo_mode'] ?? 'text', ['text', 'image'], 'text') === 'image') {
            $logo_ref = self::asset_ref_string(self::array_value($branding, 'logo'));
        }

        return [
            'mode' => self::allowed_key($branding['logo_mode'] ?? 'text', ['text', 'image'], 'text'),
            'text' => self::text($branding['text'] ?? ''),
            'align' => self::allowed_key($branding['align'] ?? 'left', ['left', 'center', 'right'], 'left'),
            'logo_asset_ref' => $logo_ref,
            'logo_text_size' => $logo_text_size,
            'logo_image_size' => $logo_image_size,
            'size' => self::branding_size($logo_text_size, $logo_image_size),
            'logo_fit' => 'contain',
            'logo_text_weight' => self::allowed_key($branding['logo_text_weight'] ?? 'semibold', ['regular', 'semibold', 'bold'], 'semibold'),
            'logo_on_corporate_background' => !empty($branding['logo_on_corporate_background']),
        ];
    }

    private static function branding_size(string $text_size, string $image_size): array
    {
        $text_pixels = ['s' => 20, 'm' => 24, 'l' => 28];
        $image_pixels = ['s' => 42, 'm' => 64, 'l' => 90];

        return [
            'text_preset' => $text_size,
            'image_preset' => $image_size,
            'text_px' => $text_pixels[$text_size],
            'image_max_height_px' => $image_pixels[$image_size],
        ];
    }

    private static function colors(array $colors): array
    {
        $page = self::hex($colors['bg_main_raw'] ?? ($colors['bg_main'] ?? '#FFFFFF'), '#FFFFFF');
        $mode = self::color_mode($colors);
        $text = self::hex($colors['text_main'] ?? '#000000', '#000000');
        if (in_array($mode, ['picker_pro', 'picker_proplus'], true)) {
            // Resolve presentation, not stored text settings, with the canonical rule.
            $resolved = FB_Bonitas_Feature_Colors::build($colors, ['colors_mode' => $mode]);
            $page = self::hex($resolved['bg_main'], $page);
            $text = self::hex($resolved['text_main'], $text);
        }

        return [
            'mode' => $mode,
            'page_background' => $page,
            'header_background' => $page,
            'body_background' => $page,
            'footer_background' => $page,
            'text_main' => $text,
            'background_intensity' => self::allowed_key($colors['bg_intensity'] ?? 'soft', ['soft', 'medium', 'strong'], 'soft'),
        ];
    }

    private static function color_mode(array $colors): string
    {
        $raw = self::allowed_key($colors['mode'] ?? '', ['palette_free', 'palette_basic', 'picker_pro', 'picker_proplus'], '');
        if ($raw !== '') {
            return $raw;
        }

        return 'palette_basic';
    }

    private static function watermark(array $watermark): array
    {
        $enabled = !empty($watermark['enabled']);
        $type = self::allowed_key($watermark['type'] ?? 'none', ['none', 'text', 'image'], 'none');
        $mode = self::allowed_key($watermark['mode'] ?? 'standard', ['standard', 'premium'], 'standard');
        $asset_ref = $enabled && $type === 'image' ? self::asset_ref_string(self::array_value($watermark, 'image')) : '';

        return [
            'enabled' => $enabled,
            'type' => $type,
            'mode' => $mode,
            'text' => self::normalize_watermark_text(self::text($watermark['text'] ?? '')),
            'asset_ref' => $asset_ref,
            'opacity' => self::float_range($watermark['opacity'] ?? 0.08, 0, 1, 0.08),
            'size' => $mode === 'premium' ? 'large' : 'small',
            'position' => $mode === 'premium' ? 'products_area' : 'standard',
        ];
    }

    private static function assert_visual_layer_exclusion(array $settings): void
    {
        $watermark = self::array_value($settings, 'watermark');
        if (!empty($watermark['enabled']) && !empty($settings['corporate_bg_enabled'])) {
            throw new \RuntimeException('fb_visual_layers_conflict');
        }
    }

    private static function corporate_background(array $settings): array
    {
        $enabled = !empty($settings['corporate_bg_enabled']);

        return [
            'enabled' => $enabled,
            'asset_ref' => $enabled ? self::asset_ref_string(self::array_value($settings, 'corporate_bg_image')) : '',
            'opacity' => self::float_range(((float) ($settings['corporate_bg_opacity'] ?? 10)) / 100, 0, 1, 0.10),
            'readability_mode' => self::allowed_key($settings['corporate_bg_mode'] ?? 'safe', ['safe', 'impact'], 'safe'),
            'text_color' => self::allowed_key($settings['corporate_bg_text_color'] ?? 'white', ['white', 'black'], 'white'),
        ];
    }

    private static function asset_refs(array $settings): array
    {
        $refs = [];
        $branding = self::array_value($settings, 'branding');
        $watermark = self::array_value($settings, 'watermark');

        if (self::allowed_key($branding['logo_mode'] ?? 'text', ['text', 'image'], 'text') === 'image') {
            $logo = self::asset_ref_string(self::array_value($branding, 'logo'));
            if ($logo !== '') {
                $refs['logo'] = $logo;
            }
        }

        if (!empty($watermark['enabled']) && self::allowed_key($watermark['type'] ?? 'none', ['none', 'text', 'image'], 'none') === 'image') {
            $wm = self::asset_ref_string(self::array_value($watermark, 'image'));
            if ($wm !== '') {
                $refs['watermark'] = $wm;
            }
        }

        if (!empty($settings['corporate_bg_enabled'])) {
            $corp = self::asset_ref_string(self::array_value($settings, 'corporate_bg_image'));
            if ($corp !== '') {
                $refs['corporate_background'] = $corp;
            }
        }

        return $refs;
    }

    private static function asset_ref_string(array $asset): string
    {
        foreach (['ref', 'remote_ref', 'asset_ref'] as $key) {
            if (isset($asset[$key]) && is_scalar($asset[$key])) {
                $ref = sanitize_key((string) $asset[$key]);
                if ($ref !== '') {
                    return $ref;
                }
            }
        }

        return '';
    }

    private static function preview_document(string $type, string $site_locale): array
    {
        $type = trim($type);
        if (!in_array($type, ['normal', 'simplified', 'courtesy'], true)) {
            throw new \InvalidArgumentException('fb_visual_preview_document_type_invalid');
        }

        $mode = FB_Document_Mode_State::effective();
        if (empty($mode['ok']) || !FB_Document_Policy::matches_base_country((array) ($mode['projection'] ?? []))) {
            throw new \RuntimeException('fb_preview_country_authority_mismatch');
        }
        if (($mode['projection']['country_code'] ?? '') !== 'ES' || !empty($mode['courtesy_effective'])) {
            $type = 'courtesy';
        }
        $currency = function_exists('get_woocommerce_currency') ? (string) get_woocommerce_currency() : 'EUR';
        $context = FB_Premium_Document_I18n::capture($currency, $site_locale);
        return [
            'mode' => $type,
            'document_type' => 'invoice_demo',
            'locale' => $context['effective_locale'],
            'currency' => $currency,
            'document_i18n' => $context,
            'document_pricing' => FB_Document_Submit_Payload::capture_pricing(),
        ];
    }

    private static function template_id(array $settings): string
    {
        $template = isset($settings['active_template']) && is_scalar($settings['active_template'])
            ? sanitize_key((string) $settings['active_template'])
            : '';

        if ($template === '' || $template === 'minimal-free-v3') {
            return 'basic-normal-01';
        }

        return $template;
    }

    private static function locale(): string
    {
        if (function_exists('get_locale')) {
            $locale = (string) get_locale();
            return preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale) ? $locale : 'es_ES';
        }

        return 'es_ES';
    }

    private static function array_value(array $source, string $key): array
    {
        return isset($source[$key]) && is_array($source[$key]) ? $source[$key] : [];
    }

    private static function allowed_key($value, array $allowed, string $fallback): string
    {
        $value = is_scalar($value) ? sanitize_key((string) $value) : '';
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private static function key($value, string $fallback): string
    {
        $value = is_scalar($value) ? sanitize_key((string) $value) : '';
        return $value !== '' ? $value : $fallback;
    }

    private static function text($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return sanitize_text_field($value);
    }

    private static function footer_text($value): string
    {
        if (class_exists(__NAMESPACE__ . '\\FB_Settings') && method_exists(FB_Settings::class, 'sanitize_footer_text')) {
            return FB_Settings::sanitize_footer_text($value, 240);
        }

        $value = is_scalar($value) ? str_replace(["\r\n", "\r"], "\n", (string) $value) : '';
        $lines = array_slice(explode("\n", $value), 0, 2);
        return trim(implode("\n", $lines));
    }

    private static function normalize_watermark_text(string $value): string
    {
        $value = trim($value);
        $value = function_exists('mb_strtoupper')
            ? mb_strtoupper($value, 'UTF-8')
            : strtoupper($value);

        if (function_exists('mb_substr')) {
            return rtrim(mb_substr($value, 0, self::WATERMARK_TEXT_MAX_CHARS, 'UTF-8'));
        }

        return rtrim(substr($value, 0, self::WATERMARK_TEXT_MAX_CHARS));
    }

    private static function hex($value, string $fallback): string
    {
        $value = is_scalar($value) ? strtoupper(trim((string) $value)) : '';
        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : $fallback;
    }

    private static function float_range($value, float $min, float $max, float $fallback): float
    {
        $number = is_numeric($value) ? (float) $value : $fallback;
        return max($min, min($max, $number));
    }
}
