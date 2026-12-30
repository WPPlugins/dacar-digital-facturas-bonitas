<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal documentary contract for the current V1 transition.
 *
 * This object gives the plugin a common documentary layer before full
 * snapshot/cycle/storage work lands in later phases.
 */
class FB_Document
{
    public const FAMILY_INVOICE = 'invoice';
    public const FAMILY_COMMERCIAL = 'commercial_document';

    public const TYPE_SIMPLIFIED = 'simplified_invoice';
    public const TYPE_STANDARD = 'standard_invoice';
    public const TYPE_RECTIFIED = 'rectified_invoice';
    public const TYPE_MANUAL = 'manual_document';
    public const TYPE_COURTESY = 'courtesy_document';

    public const ORIGIN_WC_ORDER = 'woocommerce_order';
    public const ORIGIN_WP_MANUAL = 'wordpress_manual';

    public const CONTEXT_LIVE = 'live';
    public const CONTEXT_PREVIEW = 'preview';
    public const CONTEXT_REGENERATION = 'regeneration';
    public const CONTEXT_DRAFT = 'draft';

    public const SCOPE_FISCAL_CANDIDATE = 'fiscal_candidate';
    public const SCOPE_COMMERCIAL = 'commercial';
    public const SCOPE_NON_FISCAL = 'non_fiscal';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_FINALIZED = 'finalized';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_RECTIFIED = 'rectified';

    /** @var array<string,mixed> */
    private $data = [];

    /**
     * @param array<string,mixed> $data
     */
    private function __construct(array $data)
    {
        $this->data = self::normalize_contract($data);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $args
     */
    public static function from_payload(FB_Document_Origin $origin, $resource_id, array $payload, array $args = []): self
    {
        $context = self::normalize_context($args['document_context'] ?? self::CONTEXT_LIVE);
        $status = self::normalize_status($args['document_status'] ?? self::STATUS_DRAFT);

        if ($origin->key() === FB_Document_Origin::WOOCOMMERCE) {
            $line = isset($payload['document']['numbering_line'])
                ? sanitize_key((string) $payload['document']['numbering_line'])
                : '';

            if ($line === '') {
                $line = 'simplificada';
            }
            $is_courtesy = self::is_courtesy_line($line);
            $document_type = self::map_line_to_type($line);

            return new self([
                'document_family' => $is_courtesy ? self::FAMILY_COMMERCIAL : self::FAMILY_INVOICE,
                'document_type' => $document_type,
                'type' => $document_type,
                'document_origin' => self::ORIGIN_WC_ORDER,
                'document_context' => $context,
                'document_scope' => $is_courtesy ? self::SCOPE_NON_FISCAL : self::SCOPE_FISCAL_CANDIDATE,
                'document_status' => $status,
                'document_label' => self::map_type_to_label($document_type),
                'numbering_line' => $line,
            ]);
        }

        return new self([
            'document_family' => self::FAMILY_COMMERCIAL,
            'document_type' => self::TYPE_MANUAL,
            'type' => self::TYPE_MANUAL,
            'document_origin' => self::ORIGIN_WP_MANUAL,
            'document_context' => $context,
            'document_scope' => self::SCOPE_COMMERCIAL,
            'document_status' => $status,
            'document_label' => self::resolve_manual_label($payload),
            'numbering_line' => '',
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function from_array(array $data): self
    {
        return new self($data);
    }

    public function mark_issued(): self
    {
        $this->data['document_status'] = self::STATUS_ISSUED;

        return $this;
    }

    /**
     * @param array<string,mixed> $numbering
     */
    public function apply_numbering(array $numbering): self
    {
        $line = isset($numbering['numbering_line']) ? sanitize_key((string) $numbering['numbering_line']) : '';
        if ($line !== '') {
            $this->data['numbering_line'] = $line;
            $this->data['document_type'] = self::map_line_to_type($line);
            $this->data['type'] = $this->data['document_type'];
            $this->data['document_label'] = self::map_type_to_label($this->data['document_type']);
            if (self::is_courtesy_line($line)) {
                $this->data['document_family'] = self::FAMILY_COMMERCIAL;
                $this->data['document_scope'] = self::SCOPE_NON_FISCAL;
            } elseif (in_array($line, ['simplificada', 'free_simplificada', 'normal', 'rectificativa'], true)) {
                $this->data['document_family'] = self::FAMILY_INVOICE;
                $this->data['document_scope'] = self::SCOPE_FISCAL_CANDIDATE;
            }
        }

        if (!empty($numbering['assigned_at'])) {
            $this->data['issued_at'] = self::normalize_issued_at($numbering['assigned_at']);
            $this->data['issue_date'] = $this->data['issued_at'];
        }

        if (!empty($numbering['formatted_number'])) {
            $this->data['full_number'] = sanitize_text_field((string) $numbering['formatted_number']);
            $this->data['series'] = self::derive_series_from_full_number($this->data['full_number']);
        }
        if (!empty($numbering['logical_key'])) {
            $this->data['logical_key'] = sanitize_text_field((string) $numbering['logical_key']);
        }
        if (isset($numbering['sequence_value'])) {
            $this->data['number'] = (string) absint($numbering['sequence_value']);
        }

        return $this->mark_issued();
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function attach_to_payload(array $payload): array
    {
        $payload['document'] = $this->to_array();
        if (class_exists(__NAMESPACE__ . '\\FB_Payload') && method_exists(__NAMESPACE__ . '\\FB_Payload', 'normalize_document_payload')) {
            $payload = FB_Payload::normalize_document_payload($payload);
        }

        return $payload;
    }

    /**
     * @return array<string,mixed>
     */
    public function to_array(): array
    {
        return $this->data;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private static function normalize_contract(array $data): array
    {
        $document_type = self::normalize_type($data['document_type'] ?? ($data['type'] ?? ''));
        $issued_at = self::normalize_issued_at($data['issued_at'] ?? '');
        $issue_date = self::normalize_issued_at($data['issue_date'] ?? '');
        if ($issue_date === '') {
            $issue_date = $issued_at;
        }

        return [
            'document_family' => self::normalize_family($data['document_family'] ?? ''),
            'document_type' => $document_type,
            'type' => $document_type,
            'document_origin' => self::normalize_origin($data['document_origin'] ?? ''),
            'document_context' => self::normalize_context($data['document_context'] ?? self::CONTEXT_LIVE),
            'document_scope' => self::normalize_scope($data['document_scope'] ?? ''),
            'document_status' => self::normalize_status($data['document_status'] ?? self::STATUS_DRAFT),
            'document_label' => self::normalize_label($data['document_label'] ?? ''),
            'numbering_line' => sanitize_key((string) ($data['numbering_line'] ?? '')),
            'issued_at' => $issued_at,
            'series' => self::normalize_label($data['series'] ?? ''),
            'number' => self::normalize_label($data['number'] ?? ''),
            'full_number' => self::normalize_label($data['full_number'] ?? ''),
            'logical_key' => self::normalize_label($data['logical_key'] ?? ''),
            'issue_date' => $issue_date,
            'operation_date' => self::normalize_issued_at($data['operation_date'] ?? '') ?: $issue_date,
            'operation_description' => self::normalize_label($data['operation_description'] ?? ''),
            'source' => self::normalize_label($data['source'] ?? ''),
        ];
    }

    private static function normalize_family($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::FAMILY_INVOICE,
            self::FAMILY_COMMERCIAL,
        ];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private static function normalize_type($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::TYPE_SIMPLIFIED,
            self::TYPE_STANDARD,
            self::TYPE_RECTIFIED,
            self::TYPE_MANUAL,
            self::TYPE_COURTESY,
        ];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private static function normalize_origin($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::ORIGIN_WC_ORDER,
            self::ORIGIN_WP_MANUAL,
        ];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private static function normalize_context($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::CONTEXT_LIVE,
            self::CONTEXT_PREVIEW,
            self::CONTEXT_REGENERATION,
            self::CONTEXT_DRAFT,
        ];

        return in_array($value, $allowed, true) ? $value : self::CONTEXT_LIVE;
    }

    private static function normalize_scope($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::SCOPE_FISCAL_CANDIDATE,
            self::SCOPE_COMMERCIAL,
            self::SCOPE_NON_FISCAL,
        ];

        return in_array($value, $allowed, true) ? $value : '';
    }

    private static function normalize_status($value): string
    {
        $value = sanitize_key((string) $value);
        $allowed = [
            self::STATUS_DRAFT,
            self::STATUS_ISSUED,
            self::STATUS_FINALIZED,
            self::STATUS_CANCELLED,
            self::STATUS_RECTIFIED,
        ];

        return in_array($value, $allowed, true) ? $value : self::STATUS_DRAFT;
    }

    private static function normalize_label($value): string
    {
        return trim(sanitize_text_field((string) $value));
    }

    private static function normalize_issued_at($value): string
    {
        if ($value instanceof \WC_DateTime || $value instanceof \DateTimeInterface) {
            return (string) $value->format('Y-m-d H:i:s');
        }

        if (is_numeric($value)) {
            return gmdate('Y-m-d H:i:s', (int) $value);
        }

        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return '';
        }

        return gmdate('Y-m-d H:i:s', $timestamp);
    }

    private static function map_line_to_type(string $line): string
    {
        switch ($line) {
            case 'free_cortesia':
            case 'documento_cortesia':
            case 'courtesy':
                return self::TYPE_COURTESY;
            case 'normal':
                return self::TYPE_STANDARD;
            case 'rectificativa':
                return self::TYPE_RECTIFIED;
            case 'free_simplificada':
            case 'simplificada':
            default:
                return self::TYPE_SIMPLIFIED;
        }
    }

    private static function is_courtesy_line(string $line): bool
    {
        return in_array(sanitize_key($line), ['free_cortesia', 'documento_cortesia', 'courtesy'], true);
    }

    private static function map_type_to_label(string $type): string
    {
        switch ($type) {
            case self::TYPE_STANDARD:
                return 'Factura normal';
            case self::TYPE_RECTIFIED:
                return 'Factura rectificativa';
            case self::TYPE_MANUAL:
                return 'Documento manual';
            case self::TYPE_COURTESY:
                return 'Documento de cortesía';
            case self::TYPE_SIMPLIFIED:
            default:
                return 'Factura simplificada';
        }
    }

    private static function derive_series_from_full_number(string $full_number): string
    {
        $full_number = trim($full_number);
        if ($full_number === '') {
            return '';
        }

        if (preg_match('/^([A-Za-z]+)[\\/-]/', $full_number, $matches)) {
            return strtoupper($matches[1]);
        }

        return '';
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function resolve_manual_label(array $payload): string
    {
        $label = '';
        if (isset($payload['doc']) && is_array($payload['doc']) && isset($payload['doc']['label'])) {
            $label = trim((string) $payload['doc']['label']);
        }

        return $label !== '' ? $label : 'Documento manual';
    }
}
