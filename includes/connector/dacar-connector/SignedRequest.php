<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class SignedRequest
{
    private string $method;
    private string $path;
    private array $query;
    private string $body;
    private array $headers;
    private string $requestId;
    private string $canonicalRequest;
    private string $bodySha256Hex;
    private string $signatureHex;

    public function __construct(
        string $method,
        string $path,
        array $query,
        string $body,
        array $headers,
        string $requestId,
        string $canonicalRequest,
        string $bodySha256Hex,
        string $signatureHex
    ) {
        $this->method = $method;
        $this->path = $path;
        $this->query = $query;
        $this->body = $body;
        $this->headers = $headers;
        $this->requestId = $requestId;
        $this->canonicalRequest = $canonicalRequest;
        $this->bodySha256Hex = $bodySha256Hex;
        $this->signatureHex = $signatureHex;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(): array
    {
        return $this->query;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function requestId(): string
    {
        return $this->requestId;
    }

    public function canonicalRequest(): string
    {
        return $this->canonicalRequest;
    }

    public function bodySha256Hex(): string
    {
        return $this->bodySha256Hex;
    }

    public function signatureHex(): string
    {
        return $this->signatureHex;
    }
}
