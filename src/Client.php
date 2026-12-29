<?php

declare(strict_types=1);

namespace Sandpost;

use Sandpost\Exception\ApiException;

/**
 * Sends requests to the API with a token. Shared by `Project` and
 * `Sandbox`.
 *
 * @internal
 */
final class Client
{
    public const string DEFAULT_URL = 'https://api.sandpost.io';
    /** Times a request over the organization's rate is tried again. */
    private const int RATE_RETRIES = 3;
    /** The longest wait before trying again, in seconds. */
    private const int MAX_RETRY_AFTER = 10;

    private readonly string $url;
    private readonly Transport $transport;

    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        ?string $url = null,
        ?Transport $transport = null,
    ) {
        if (!str_starts_with($token, 'sandpost_')) {
            throw new \InvalidArgumentException('A Sandpost API token starts with "sandpost_".');
        }
        $this->url = rtrim($url ?? self::DEFAULT_URL, '/');
        $this->transport = $transport ?? new CurlTransport();
    }

    /**
     * @param array<string, string|int> $query
     * @param array<string, mixed>|null $body  sent as JSON
     *
     * @return array<string, mixed>
     */
    public function json(string $method, string $path, array $query = [], int $timeout = 30, ?array $body = null): array
    {
        $response = $this->request($method, $path, $query, $timeout, $body);

        return json_decode($response->body, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string|int> $query
     * @param array<string, mixed>|null $body  sent as JSON
     */
    public function request(string $method, string $path, array $query = [], int $timeout = 30, ?array $body = null): Response
    {
        $url = $this->url.$path.($query === [] ? '' : '?'.http_build_query($query, encoding_type: \PHP_QUERY_RFC3986));
        $headers = [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
            'User-Agent' => 'sandpost-php',
        ];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        $encoded = $body === null ? null : json_encode($body, \JSON_THROW_ON_ERROR);
        // Over the organization's request rate, the API answers 429 with
        // Retry-After: wait that long and try again, a few times.
        for ($retries = 0; ; ++$retries) {
            $response = $this->transport->send($method, $url, $headers, $timeout, $encoded);
            if ($response->status !== 429 || $response->retryAfter === null || $retries === self::RATE_RETRIES) {
                break;
            }
            sleep(min(max($response->retryAfter, 1), self::MAX_RETRY_AFTER));
        }
        if ($response->status >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }

    public static function environment(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
