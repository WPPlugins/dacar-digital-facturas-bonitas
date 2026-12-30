<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class EnvelopeBuilder
{
    public static function buildJson(
        ConnectorConfig $config,
        array $data,
        int $ts,
        string $nonce,
        string $requestId
    ): string {
        $envelope = [
            'contract_version' => ConnectorConfig::CONTRACT_VERSION,
            'meta' => [
                'installation_id' => $config->installationId(),
                'ts' => $ts,
                'nonce' => self::requireNonEmpty($nonce, 'nonce_required'),
                'request_id' => self::requireNonEmpty($requestId, 'request_id_required'),
                'client_version' => $config->clientVersion(),
            ],
            'data' => self::normalizeData($data),
        ];

        $json = json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        if (!is_string($json)) {
            throw new ConnectorException('json_encode_failed');
        }
        if (strlen($json) > $config->maxBodyBytes()) {
            throw new ConnectorException('body_too_large');
        }
        return $json;
    }

    private static function normalizeData(array $data)
    {
        if ($data === []) {
            return (object) [];
        }
        if (self::isList($data)) {
            throw new ConnectorException('data_must_be_object');
        }
        return $data;
    }

    private static function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }
        return true;
    }

    private static function requireNonEmpty(string $value, string $message): string
    {
        if (trim($value) === '') {
            throw new ConnectorException(esc_html($message));
        }
        return $value;
    }
}
