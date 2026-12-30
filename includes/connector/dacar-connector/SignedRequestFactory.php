<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class SignedRequestFactory
{
    private ConnectorConfig $config;

    public function __construct(ConnectorConfig $config)
    {
        $this->config = $config;
    }

    public function create(
        string $method,
        string $path,
        array $data = [],
        array $query = [],
        ?int $ts = null,
        ?string $nonce = null,
        ?string $requestId = null
    ): SignedRequest {
        $ts = $ts ?? time();
        $nonce = $nonce ?? NonceGenerator::generate();
        $requestId = $requestId ?? RequestId::generate();

        $body = EnvelopeBuilder::buildJson($this->config, $data, $ts, $nonce, $requestId);
        $bodyHash = Signer::bodySha256Hex($body);
        $canonical = CanonicalRequest::build(
            $method,
            $path,
            $query,
            $this->config->installationId(),
            (string) $ts,
            $nonce,
            $bodyHash
        );
        $signature = Signer::signatureHex($this->config, $nonce, $canonical);

        $headers = [
            'content-type' => 'application/json',
            'x-installation-id' => $this->config->installationId(),
            'x-ts' => (string) $ts,
            'x-nonce' => $nonce,
            'x-body-sha256' => $bodyHash,
            'x-signature' => $signature,
        ];

        return new SignedRequest(
            strtoupper(trim($method)),
            $path,
            $query,
            $body,
            $headers,
            $requestId,
            $canonical,
            $bodyHash,
            $signature
        );
    }
}
