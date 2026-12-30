<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class Hkdf
{
    public static function sha256(string $ikm, string $salt, string $info, int $length): string
    {
        if ($length < 1) {
            throw new ConnectorException('hkdf_length_invalid');
        }

        $hashLength = 32;
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $t = '';
        $okm = '';
        $blocks = (int) ceil($length / $hashLength);

        for ($i = 1; $i <= $blocks; $i++) {
            $t = hash_hmac('sha256', $t . $info . chr($i), $prk, true);
            $okm .= $t;
        }

        return substr($okm, 0, $length);
    }
}
