<?php

declare(strict_types=1);

namespace Sandpost;

/**
 * Sends a request to the API. `CurlTransport` is the one to use; tests can
 * replace it.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @param int                   $timeout seconds the whole request may take
     * @param string|null           $body    the request body, if any
     *
     * @throws Exception\TransportException when no response arrives
     */
    public function send(string $method, string $url, array $headers, int $timeout, ?string $body = null): Response;
}
