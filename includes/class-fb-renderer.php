<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * FB_Renderer
 *
 * Ensures the HTML sent to Dompdf is valid UTF-8 and includes charset metadata.
 */
class FB_Renderer {

    /**
     * Normalizes HTML encoding and injects UTF-8 meta tag.
     */
    public static function render($html, $context = 'pdf', array $options = [])
    {
        $html = self::to_string($html);
        $html = self::wrap_document($html, $context, $options);
        $html = self::normalize_utf8($html);

        return $html;
    }

    /**
     * Coerces input into a string to avoid type errors.
     */
    private static function to_string($html)
    {
        if (is_string($html)) {
            return $html;
        }

        if (is_null($html)) {
            return '';
        }

        if (is_scalar($html)) {
            return (string) $html;
        }

        if (is_object($html) && method_exists($html, '__toString')) {
            return (string) $html;
        }

        return '';
    }

    /**
     * Forces UTF-8 output using mbstring first, iconv as final fallback.
     */
    private static function normalize_utf8($html)
    {
        $normalized = $html;

        if (function_exists('mb_check_encoding') && !mb_check_encoding($normalized, 'UTF-8')) {
            if (function_exists('mb_convert_encoding')) {
                $normalized = mb_convert_encoding($normalized, 'UTF-8', 'auto');
            }
        }

        $needs_iconv = !function_exists('mb_check_encoding') || (function_exists('mb_check_encoding') && !mb_check_encoding($normalized, 'UTF-8'));

        if ($needs_iconv && function_exists('iconv')) {
            $converted = @iconv('CP1252', 'UTF-8//IGNORE', $normalized);
            if ($converted !== false) {
                $normalized = $converted;
            }
        }

        return $normalized;
    }

    /**
     * Ensures a UTF-8 charset meta tag is present, preferring the <head> block when available.
     */
    private static function ensure_charset_meta($html)
    {
        $meta_tag = '<meta charset="UTF-8">';

        if (preg_match('/<meta[^>]+charset=["\']?utf-?8["\']?/i', $html)) {
            return $html;
        }

        if (preg_match('/<head[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            $pos = $match[0][1] + strlen($match[0][0]);
            return substr($html, 0, $pos) . $meta_tag . substr($html, $pos);
        }

        return $meta_tag . $html;
    }

    /**
     * Wraps a fragment into a minimal full HTML document with UTF-8 meta tags.
     */
    private static function wrap_document($html_fragment, $context = 'pdf', array $options = [])
    {
        $body_content = $html_fragment;

        if ($body_content === '') {
            $body_content = '<!-- FB_Renderer: empty HTML fragment -->';
        }

        if (self::is_complete_html_document($body_content)) {
            return self::ensure_charset_meta($body_content);
        }

        $has_page_rule = preg_match('/@page\b/i', $body_content) === 1;
        $default_page_css = '@page { margin: 7mm 10mm 7mm 10mm; } ';
        $page_css = $has_page_rule ? '' : ($context === 'pdf' ? $default_page_css : '@page { margin: 16px 22px 16px 16px; } ');
        $base_lines_css = ($context === 'pdf') ? self::build_base_lines_css() : '';
        $media_safety_css = ($context === 'pdf') ? 'img{max-width:100%;height:auto;} table{border-collapse:collapse;}' : '';
        $head = '<head>'
            . '<meta charset="UTF-8">'
            . '<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">'
            . '<style>' . $page_css . 'body { margin: 0; padding: 0; }' . $base_lines_css . $media_safety_css . '</style>'
            . '</head>';

        return '<!doctype html><html>' . $head . '<body>' . $body_content . '</body></html>';
    }

    private static function is_complete_html_document($html)
    {
        return preg_match('/<!doctype\s+html\b/i', $html) === 1
            || (
                preg_match('/<html\b/i', $html) === 1
                && preg_match('/<body\b/i', $html) === 1
            );
    }

    /**
     * Base CSS para tablas de líneas en PDF (métrica fija Dompdf v1).
     * Se aplica sólo en contexto 'pdf' para no contaminar preview.
     */
    private static function build_base_lines_css()
    {
        return '/* FB: BASE LINES V1 — PDF ONLY */'
            . '.fb-block-body table.fb-lines{border-collapse:collapse;width:100%;}'
            . '.fb-block-body table.fb-lines td,.fb-block-body table.fb-lines th{box-sizing:border-box;word-break:break-word;}'
            . '.fb-block-body table.fb-lines thead tr{height:10mm!important;}'
            . '.fb-block-body table.fb-lines tbody tr.fb-item-row{height:11mm!important;}'
            . '.fb-block-body table.fb-lines td{padding-top:1.5mm!important;padding-bottom:1.5mm!important;vertical-align:top;}'
            . '.fb-block-body .fb-desc-wrap{height:6mm;overflow:hidden;}'
            . '.fb-block-body .fb-meta-wrap{height:3mm;overflow:hidden;}'
            . '/* FB: PDF FLOW RESET — prevent margin collapse pushing foot */'
            . '.fb-block-head,.fb-block-body,.fb-block-foot{margin:0!important;padding:0!important;}'
            . '.fb-block-head *,.fb-block-body *,.fb-block-foot *{margin-top:0!important;}'
            . '.fb-block-head *:last-child,.fb-block-body *:last-child,.fb-block-foot *:last-child{margin-bottom:0!important;}';
    }

}
