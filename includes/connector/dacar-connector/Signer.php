<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class Signer
{
    public static function bodySha256Hex(string $body): string
    {
        return hash('sha256', $body);
    }

    public static function signatureHex(ConnectorConfig $config, string $nonce, string $canonicalRequest): string
    {
        $key = Hkdf::sha256($config->sharedSecret(), $nonce, ConnectorConfig::HKDF_INFO, 32);
        return hash_hmac('sha256', $canonicalRequest, $key);
    }
}
