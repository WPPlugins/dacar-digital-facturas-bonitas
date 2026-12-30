<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class TransportResponse
{
    private int $statusCode;
    private array $headers;
    private string $body;
    private string $errorCode;
    private string $errorMessagePublic;

    public function __construct(
        int $statusCode,
        array $headers,
        string $body,
        string $errorCode = '',
        string $errorMessagePublic = ''
    ) {
        $this->statusCode = $statusCode;
        $this->headers = $headers;
        $this->body = $body;
        $this->errorCode = $errorCode;
        $this->errorMessagePublic = $errorMessagePublic;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function errorMessagePublic(): string
    {
        return $this->errorMessagePublic;
    }

    public function isTransportError(): bool
    {
        return $this->errorCode !== '';
    }
}
