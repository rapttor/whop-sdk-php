<?php

declare(strict_types=1);

namespace Rapttor\WhopSdk\Http;

use Rapttor\WhopSdk\Exceptions\APIConnectionError;
use Rapttor\WhopSdk\Exceptions\APIStatusError;
use Rapttor\WhopSdk\Exceptions\APITimeoutError;
use Rapttor\WhopSdk\Exceptions\AuthenticationError;
use Rapttor\WhopSdk\Exceptions\BadRequestError;
use Rapttor\WhopSdk\Exceptions\InternalServerError;
use Rapttor\WhopSdk\Exceptions\NotFoundError;
use Rapttor\WhopSdk\Exceptions\PermissionDeniedError;
use Rapttor\WhopSdk\Exceptions\RateLimitError;
use Rapttor\WhopSdk\Exceptions\UnprocessableEntityError;

/**
 * cURL-based HTTP client with automatic retries and exponential back-off.
 *
 * @internal
 */
final class HttpClient
{
    private const SDK_VERSION = '1.0.0';

    /** Status codes that are automatically retried. */
    private const RETRYABLE_STATUS_CODES = [408, 409, 429];

    /**
     * @param array<string, string> $defaultHeaders
     */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl,
        private readonly int $maxRetries,
        private readonly int $timeout,
        private readonly array $defaultHeaders,
    ) {}

    // ── Option overrides ───────────────────────────────────────────────────────

    /**
     * @param array{
     *     max_retries?: int,
     *     timeout?: int,
     *     headers?: array<string, string>
     * } $options
     */
    public function withOptions(array $options): self
    {
        return new self(
            apiKey: $this->apiKey,
            baseUrl: $this->baseUrl,
            maxRetries: $options['max_retries'] ?? $this->maxRetries,
            timeout: $options['timeout'] ?? $this->timeout,
            defaultHeaders: array_merge($this->defaultHeaders, $options['headers'] ?? []),
        );
    }

    // ── Public HTTP verbs ──────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = [], array $options = []): array
    {
        return $this->request('GET', $path, [], $query, $options);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function post(string $path, array $body = [], array $options = []): array
    {
        return $this->request('POST', $path, $body, [], $options);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function patch(string $path, array $body = [], array $options = []): array
    {
        return $this->request('PATCH', $path, $body, [], $options);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function delete(string $path, array $options = []): array
    {
        return $this->request('DELETE', $path, [], [], $options);
    }

    // ── Core request logic ─────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function request(
        string $method,
        string $path,
        array $body,
        array $query,
        array $options,
    ): array {
        $maxRetries = (int) ($options['max_retries'] ?? $this->maxRetries);
        $timeout    = (int) ($options['timeout']     ?? $this->timeout);

        $url = $this->buildUrl($path, $query);

        /** @var array<string, string> $extraHeaders */
        $extraHeaders = $options['extra_headers'] ?? [];
        $headers = $this->buildHeaders($extraHeaders);

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                [$statusCode, $responseBody] = $this->executeCurl($method, $url, $headers, $body, $timeout);

                if ($statusCode >= 200 && $statusCode < 300) {
                    /** @var array<string, mixed> */
                    return empty($responseBody) ? [] : (array) json_decode($responseBody, true);
                }

                $willRetry = ($this->isRetryableStatus($statusCode)) && $attempt <= $maxRetries;

                if ($willRetry) {
                    $this->backOff($attempt);
                    continue;
                }

                $this->throwForStatus($statusCode, $responseBody);

            } catch (APIConnectionError | APITimeoutError $e) {
                if ($attempt <= $maxRetries) {
                    $this->backOff($attempt);
                    continue;
                }
                throw $e;
            }
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $url = $this->baseUrl . $path;

        $filtered = array_filter($query, static fn (mixed $v): bool => $v !== null);

        if (!empty($filtered)) {
            $url .= '?' . http_build_query($filtered);
        }

        return $url;
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array<string, string>
     */
    private function buildHeaders(array $extraHeaders): array
    {
        return array_merge(
            $this->defaultHeaders,
            $extraHeaders,
            [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'User-Agent'    => 'rapttor/whop-sdk-php-php/' . self::SDK_VERSION,
            ],
        );
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $body
     * @return array{int, string}
     */
    private function executeCurl(
        string $method,
        string $url,
        array $headers,
        array $body,
        int $timeout,
    ): array {
        $ch = curl_init();

        $formattedHeaders = [];
        foreach ($headers as $key => $value) {
            $formattedHeaders[] = "{$key}: {$value}";
        }

        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => $formattedHeaders,
            CURLOPT_CUSTOMREQUEST  => $method,
        ]);

        if (in_array($method, ['POST', 'PATCH', 'PUT'], true) && !empty($body)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body));
        }

        /** @var string|false $response */
        $response   = curl_exec($ch);
        $errno      = curl_errno($ch);
        $error      = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno === CURLE_OPERATION_TIMEOUTED) {
            throw new APITimeoutError("Request to {$url} timed out after {$timeout}s.");
        }

        if ($errno !== 0 || $response === false) {
            throw new APIConnectionError("cURL error #{$errno}: {$error}", null);
        }

        return [$statusCode, $response];
    }

    private function isRetryableStatus(int $statusCode): bool
    {
        return in_array($statusCode, self::RETRYABLE_STATUS_CODES, true) || $statusCode >= 500;
    }

    /** @return never */
    private function throwForStatus(int $statusCode, string $body): void
    {
        /** @var array<string, mixed> $data */
        $data    = (array) (json_decode($body, true) ?? []);
        $message = (string) ($data['message'] ?? $data['error'] ?? "HTTP {$statusCode}");

        throw match (true) {
            $statusCode === 400 => new BadRequestError($message, $statusCode, $body),
            $statusCode === 401 => new AuthenticationError($message, $statusCode, $body),
            $statusCode === 403 => new PermissionDeniedError($message, $statusCode, $body),
            $statusCode === 404 => new NotFoundError($message, $statusCode, $body),
            $statusCode === 422 => new UnprocessableEntityError($message, $statusCode, $body),
            $statusCode === 429 => new RateLimitError($message, $statusCode, $body),
            $statusCode >= 500  => new InternalServerError($message, $statusCode, $body),
            default             => new APIStatusError($message, $statusCode, $body),
        };
    }

    private function backOff(int $attempt): void
    {
        // Exponential: 0.5 s, 1 s, 2 s, … capped at 8 s
        $seconds = min(0.5 * (2 ** ($attempt - 1)), 8.0);
        usleep((int) ($seconds * 1_000_000));
    }
}
