<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class RequestId
{
    public static function generate(): string
    {
        return 'req_' . bin2hex(random_bytes(16));
    }
}
