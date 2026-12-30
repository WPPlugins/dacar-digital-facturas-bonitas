<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal documentary pipeline coordinator for the V1 transition.
 *
 * It does not replace the whole plugin architecture yet.
 * It only makes the current flow readable as:
 * origin -> data -> document -> numbering -> composition -> output
 */
class FB_Document_Flow
{
    public const FLOW_LIVE = 'live';
    public const FLOW_REGENERATION = 'regeneration';
    public const FLOW_PREVIEW = 'preview';

    public static function start(FB_Document_Origin $origin, $resource_id, $force = false): ?FB_Document_Build_Result
    {
        $adapter = class_exists(__NAMESPACE__ . '\\FB_Document_Adapter_Resolver')
            ? FB_Document_Adapter_Resolver::resolve($origin)
            : null;
        $document_decision = self::resolve_document_decision($adapter, $origin, $resource_id);
        $payload = FB_Payload_Resolver::resolve($origin, $resource_id, [
            'document_decision' => $document_decision,
        ]);
        if (empty($payload)) {
            return null;
        }

        $flow_type = self::resolve_flow_type($force);
        $document_context = ($adapter && method_exists($adapter, 'resolve_document_context'))
            ? (string) $adapter->resolve_document_context($force)
            : (($flow_type === self::FLOW_REGENERATION) ? FB_Document::CONTEXT_REGENERATION : FB_Document::CONTEXT_LIVE);
        $adapter_meta = ($adapter && method_exists($adapter, 'get_origin_meta'))
            ? (array) $adapter->get_origin_meta($resource_id)
            : [
                'adapter_key' => '',
                'origin_type' => $origin->key(),
                'resource_id' => absint($resource_id),
            ];

        if ($flow_type === self::FLOW_REGENERATION) {
            $decision_line = isset($document_decision['numbering_line']) ? sanitize_key((string) $document_decision['numbering_line']) : '';
            if (self::is_courtesy_line($decision_line) && class_exists(__NAMESPACE__ . '\\FB_Courtesy_Document_Persistence')) {
                $payload = FB_Courtesy_Document_Persistence::hydrate_payload_from_persistence($origin, $resource_id, $payload);
            } elseif (class_exists(__NAMESPACE__ . '\\FB_Document_Persistence')) {
                $payload = FB_Document_Persistence::hydrate_payload_from_persistence($origin, $resource_id, $payload);
            }
        }

        $base_document = FB_Document::from_payload($origin, $resource_id, $payload, [
            'document_context' => $document_context,
            'document_status' => FB_Document::STATUS_DRAFT,
        ]);
        if (isset($payload['document']) && is_array($payload['document']) && !empty($payload['document'])) {
            $document = FB_Document::from_array(array_merge(
                $base_document->to_array(),
                $payload['document'],
                [
                    'document_context' => $document_context,
                ]
            ));
        } else {
            $document = $base_document;
        }

        $payload = $document->attach_to_payload($payload);
        $stage = !empty($payload['meta']['document_persistence']['hydrated']) ? 'document_hydrated' : 'document_resolved';
        $payload = self::inject_flow_meta($payload, $origin, $resource_id, $flow_type, $stage, $adapter_meta);

        return new FB_Document_Build_Result(
            $document,
            $payload,
            $flow_type,
            [
                'origin' => $origin->key(),
                'resource_id' => absint($resource_id),
                'adapter_key' => (string) ($adapter_meta['adapter_key'] ?? ''),
                'stage' => $stage,
            ]
        );
    }

    /**
     * @param array<string,mixed> $builder_options
     */
    public static function compose(FB_Document_Build_Result $result, string $context = 'pdf', array $builder_options = []): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Builder')) {
            return '';
        }

        return FB_Builder::build($result->get_payload(), $context, $builder_options);
    }

    /**
     * @param array<string,mixed> $renderer_options
     */
    public static function render_output(string $html, string $context = 'pdf', array $renderer_options = []): string
    {
        if (!class_exists(__NAMESPACE__ . '\\FB_Renderer')) {
            return '';
        }

        return FB_Renderer::render($html, $context, $renderer_options);
    }

    private static function resolve_flow_type($force): string
    {
        return !empty($force) ? self::FLOW_REGENERATION : self::FLOW_LIVE;
    }

    private static function is_courtesy_line(string $line): bool
    {
        return in_array(sanitize_key($line), ['free_cortesia', 'documento_cortesia', 'courtesy'], true);
    }

    /**
     * @return array<string,mixed>
     */
    private static function resolve_document_decision($adapter, FB_Document_Origin $origin, $resource_id): array
    {
        if ($adapter && method_exists($adapter, 'resolve_document_decision')) {
            return (array) $adapter->resolve_document_decision($resource_id);
        }

        return [
            'origin' => $origin->key(),
            'numbering_line' => '',
            'document_type' => '',
            'document_label' => '',
            'reason' => 'no_document_policy',
        ];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private static function inject_flow_meta(array $payload, FB_Document_Origin $origin, $resource_id, string $flow_type, string $stage, array $adapter_meta = []): array
    {
        if (!isset($payload['meta']) || !is_array($payload['meta'])) {
            $payload['meta'] = [];
        }

        $payload['meta']['flow'] = [
            'flow_type' => $flow_type,
            'stage' => $stage,
            'origin' => $origin->key(),
            'resource_id' => absint($resource_id),
            'adapter_key' => (string) ($adapter_meta['adapter_key'] ?? ''),
            'origin_type' => (string) ($adapter_meta['origin_type'] ?? $origin->key()),
        ];

        return $payload;
    }
}
