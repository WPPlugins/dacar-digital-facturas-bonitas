<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class NonceGenerator
{
    public static function generate(): string
    {
        return 'nonce_' . bin2hex(random_bytes(16));
    }
}
