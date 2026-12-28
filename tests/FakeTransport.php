<?php

declare(strict_types=1);

namespace Sandpost\Tests;

use Sandpost\Response;
use Sandpost\Transport;

/** Answers with prepared responses and remembers each request. */
final class FakeTransport implements Transport
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, timeout: int}> */
    public array $requests = [];

    /** @param list<Response> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(string $method, string $url, array $headers, int $timeout): Response
    {
        $this->requests[] = compact('method', 'url', 'headers', 'timeout');

        return array_shift($this->responses) ?? throw new \LogicException('No response prepared.');
    }
}
