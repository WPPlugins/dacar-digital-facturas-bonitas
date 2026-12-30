<?php
declare(strict_types=1);

namespace Dacar\Connector;

final class HttpTransport
{
    private int $totalTimeoutSeconds;
    private int $maxResponseBytes;

    public function __construct(int $totalTimeoutSeconds = 10, int $maxResponseBytes = 1048576)
    {
        if ($totalTimeoutSeconds < 1) {
            throw new ConnectorException('transport_timeout_invalid');
        }
        if ($maxResponseBytes < 1 || $maxResponseBytes >= PHP_INT_MAX) {
            throw new ConnectorException('transport_max_response_bytes_invalid');
        }
        $this->totalTimeoutSeconds = $totalTimeoutSeconds;
        $this->maxResponseBytes = $maxResponseBytes;
    }

    public function send(string $baseUrl, SignedRequest $request): TransportResponse
    {
        if (!class_exists(DestinationPolicy::class, false)) {
            require_once __DIR__ . '/DestinationPolicy.php';
        }

        $url = DestinationPolicy::buildUrl($baseUrl, $request->path(), $request->query());
        $function = DestinationPolicy::requestFunction($baseUrl);
        if (!function_exists($function) || !function_exists('is_wp_error') ||
            !function_exists('wp_remote_retrieve_response_code') ||
            !function_exists('wp_remote_retrieve_headers') ||
            !function_exists('wp_remote_retrieve_body')) {
            return new TransportResponse(
                0,
                [],
                '',
                'transport_wordpress_http_unavailable',
                'Transport is unavailable.'
            );
        }

        $response = $function($url, [
            'method' => $request->method(),
            'headers' => $request->headers(),
            'body' => $request->body(),
            'timeout' => $this->totalTimeoutSeconds,
            'redirection' => 0,
            'httpversion' => '1.1',
            'blocking' => true,
            'sslverify' => true,
            'compress' => false,
            'decompress' => false,
            'stream' => false,
            'limit_response_size' => $this->maxResponseBytes + 1,
        ]);

        if (is_wp_error($response)) {
            $code = method_exists($response, 'get_error_code')
                ? (string) $response->get_error_code()
                : '';
            $publicCode = $code === 'http_request_not_executed'
                ? 'transport_request_blocked'
                : 'transport_connection_failed';
            return new TransportResponse(0, [], '', $publicCode, 'Transport request failed.');
        }
        if (!is_array($response)) {
            return new TransportResponse(0, [], '', 'transport_response_invalid', 'Transport response invalid.');
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $headers = $this->normalizeResponseHeaders(wp_remote_retrieve_headers($response));
        $body = wp_remote_retrieve_body($response);
        if (!is_string($body) || $status < 100 || $status > 599) {
            return new TransportResponse(0, [], '', 'transport_response_invalid', 'Transport response invalid.');
        }
        if ($this->hasUnsupportedContentEncoding($headers)) {
            return new TransportResponse(0, [], '', 'transport_response_encoding_unsupported', 'Transport response encoding unsupported.');
        }
        if (strlen($body) > $this->maxResponseBytes) {
            return new TransportResponse(0, [], '', 'transport_response_too_large', 'Transport response too large.');
        }

        return new TransportResponse($status, $headers, $body);
    }

    private function normalizeResponseHeaders($headers): array
    {
        if (is_object($headers) && method_exists($headers, 'getAll')) {
            $headers = $headers->getAll();
        } elseif ($headers instanceof \Traversable) {
            $headers = iterator_to_array($headers);
        }
        if (!is_array($headers)) {
            return [];
        }

        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower(trim((string) $name));
            if ($key === '') {
                continue;
            }
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $item) {
                if (is_scalar($item)) {
                    $normalized[$key][] = trim((string) $item);
                }
            }
        }
        return $normalized;
    }

    private function hasUnsupportedContentEncoding(array $headers): bool
    {
        foreach ($headers['content-encoding'] ?? [] as $encoding) {
            $encoding = strtolower(trim((string) $encoding));
            if ($encoding !== '' && $encoding !== 'identity') {
                return true;
            }
        }
        return false;
    }
}
