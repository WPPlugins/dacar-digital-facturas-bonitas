<?php
namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minimal result container for the current documentary build flow.
 */
class FB_Document_Build_Result
{
    /** @var FB_Document */
    private $document;

    /** @var array<string,mixed> */
    private $payload;

    /** @var string */
    private $flow_type;

    /** @var array<string,mixed> */
    private $meta;

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $meta
     */
    public function __construct(FB_Document $document, array $payload, string $flow_type, array $meta = [])
    {
        $this->document = $document;
        $this->payload = $payload;
        $this->flow_type = $flow_type;
        $this->meta = $meta;
    }

    public function get_document(): FB_Document
    {
        return $this->document;
    }

    /**
     * @return array<string,mixed>
     */
    public function get_payload(): array
    {
        return $this->payload;
    }

    public function get_flow_type(): string
    {
        return $this->flow_type;
    }

    /**
     * @return array<string,mixed>
     */
    public function get_meta(): array
    {
        return $this->meta;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public function with_payload(array $payload): self
    {
        $clone = clone $this;
        $clone->payload = $payload;

        return $clone;
    }

    public function with_document(FB_Document $document): self
    {
        $clone = clone $this;
        $clone->document = $document;

        return $clone;
    }

    /**
     * @param array<string,mixed> $meta
     */
    public function with_meta(array $meta): self
    {
        $clone = clone $this;
        $clone->meta = $meta;

        return $clone;
    }
}
