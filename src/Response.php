<?php

declare(strict_types=1);

namespace Sandpost;

final readonly class Response
{
    /**
     * @param int|null $retryAfter seconds from a `Retry-After` header, if any
     */
    public function __construct(
        public int $status,
        public string $body,
        public ?int $retryAfter = null,
    ) {
    }
}
