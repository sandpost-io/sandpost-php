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
     *
     * @throws Exception\TransportException when no response arrives
     */
    public function send(string $method, string $url, array $headers, int $timeout): Response;
}
