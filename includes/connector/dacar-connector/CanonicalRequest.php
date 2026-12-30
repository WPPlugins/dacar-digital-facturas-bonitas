<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class CanonicalRequest
{
    public static function build(
        string $method,
        string $path,
        array $query,
        string $installationId,
        string $ts,
        string $nonce,
        string $bodySha256Hex
    ): string {
        $method = strtoupper(trim($method));
        if ($method === '') {
            throw new ConnectorException('method_required');
        }
        self::validatePath($path);

        return implode("\n", [
            $method,
            $path,
            self::normalizeQuery($query),
            $installationId,
            $ts,
            $nonce,
            strtolower($bodySha256Hex),
        ]);
    }

    public static function normalizeQuery(array $query): string
    {
        if ($query === []) {
            return '';
        }

        $pairs = [];
        foreach ($query as $key => $value) {
            $key = self::scalarToString($key);
            if (is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($item)) {
                        throw new ConnectorException('query_nested_array_unsupported');
                    }
                    $pairs[] = [$key, self::scalarToString($item)];
                }
                continue;
            }
            $pairs[] = [$key, self::scalarToString($value)];
        }

        usort($pairs, static function (array $a, array $b): int {
            $keyCmp = strcmp($a[0], $b[0]);
            if ($keyCmp !== 0) {
                return $keyCmp;
            }
            return strcmp($a[1], $b[1]);
        });

        $out = [];
        foreach ($pairs as [$key, $value]) {
            $out[] = rawurlencode($key) . '=' . rawurlencode($value);
        }
        return implode('&', $out);
    }

    private static function validatePath(string $path): void
    {
        if ($path === '' || $path[0] !== '/') {
            throw new ConnectorException('path_invalid');
        }
        if (strpos($path, '://') !== false || strpos($path, '#') !== false || strpos($path, '?') !== false) {
            throw new ConnectorException('path_must_not_include_scheme_query_or_fragment');
        }
    }

    private static function scalarToString($value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            return (string) $value;
        }
        throw new ConnectorException('value_must_be_scalar');
    }
}
