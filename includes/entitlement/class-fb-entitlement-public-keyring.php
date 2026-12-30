<?php
/**
 * Public release keys for signed Premium entitlements.
 *
 * REC-12-00E installs the first production public key. Test keys are injected
 * directly into the verifier and never become release authorities.
 */

namespace DacarDigital\FacturasBonitas;

if (!defined('ABSPATH')) {
    exit;
}

final class FB_Entitlement_Public_Keyring
{
    private const KEYS = [
        "fb-com-r07-20261227" => "-----BEGIN PUBLIC KEY-----\nMIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEA2pm8DrXnBj1QUKePviXV\nvisPrlWGgw+OfZsdHAtTSkQnqEEDubKbKzCgn7PfRW09S8yWoUrbYeNlleQqtpb7\nzd7zxk2WSigthMb/1Fu9iXIQsi3JOGRyjU7bxuZzLO4jmRYtaVP734eCyM+6Wp5g\nCgEC2VjAkrkjXESR4Kdgn9JYC2it/C4uu2007EMM7u9ROy0tqOzqzhCHfUdXRIvb\nFCwg6AomFIWH9EzOcewVm3jK2UUjdq0CClkjEmipMkf4oZX+8YYUHVm1KJzU1lov\nTH7EYFAk8ITbQ50S0pP67JiZxfq5AictVccbCvUoK3W+fHvgzXKhgfe/kli2c77z\nSj5K/9JULol7dqnIQprleE55NZlWC8deTK2wZ8xRAWxpyB1e4cAHGZnMxNF5LWrK\nCY7FKAzWnl7sDfniMukX9iTseCAyH+ei4GHtH4FsfE4SpHQC1+va3Yt3h07Wkptd\n3ui+GT1i5c2hDS8YcGxKaBAcp/VIpgvWAAmXvMSHRqnfAgMBAAE=\n-----END PUBLIC KEY-----\n"
    ];

    public static function all(): array
    {
        return self::KEYS;
    }
}
