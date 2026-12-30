<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class ConnectorConfig
{
    public const CONTRACT_VERSION = 'dacar_connector_php_go_v1';
    public const HKDF_INFO = 'dacar-connector-php-go-v1';
    public const DEFAULT_MAX_BODY_BYTES = 1048576;

    private string $installationId;
    private string $sharedSecret;
    private string $clientVersion;
    private int $maxBodyBytes;

    public function __construct(
        string $installationId,
        string $sharedSecret,
        string $clientVersion,
        int $maxBodyBytes = self::DEFAULT_MAX_BODY_BYTES
    ) {
        $this->installationId = self::validateInstallationId($installationId);
        $this->sharedSecret = self::validateSharedSecret($sharedSecret);
        $this->clientVersion = self::validateClientVersion($clientVersion);
        $this->maxBodyBytes = self::validateMaxBodyBytes($maxBodyBytes);
    }

    public function installationId(): string
    {
        return $this->installationId;
    }

    public function sharedSecret(): string
    {
        return $this->sharedSecret;
    }

    public function clientVersion(): string
    {
        return $this->clientVersion;
    }

    public function maxBodyBytes(): int
    {
        return $this->maxBodyBytes;
    }

    private static function validateInstallationId(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new ConnectorException('installation_id_required');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $value)) {
            throw new ConnectorException('installation_id_invalid');
        }
        if (preg_match('/(@|\/|\\\\|\s|:\/\/|\.)/', $value)) {
            throw new ConnectorException('installation_id_not_opaque');
        }
        return $value;
    }

    private static function validateSharedSecret(string $value): string
    {
        if ($value === '') {
            throw new ConnectorException('shared_secret_required');
        }
        return $value;
    }

    private static function validateClientVersion(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new ConnectorException('client_version_required');
        }
        return $value;
    }

    private static function validateMaxBodyBytes(int $value): int
    {
        if ($value < 1) {
            throw new ConnectorException('max_body_bytes_invalid');
        }
        return $value;
    }
}
