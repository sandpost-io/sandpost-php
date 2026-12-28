<?php

declare(strict_types=1);

namespace Sandpost;

use DateTimeInterface;
use Sandpost\Exception\TimeoutException;

/**
 * An address used by one test, made by `Sandbox::uniqueAddress()`.
 */
final readonly class Inbox
{
    public function __construct(
        private Sandbox $sandbox,
        public string $address,
    ) {
    }

    /**
     * Waits for the first message to this address that matches.
     *
     * @throws TimeoutException if nothing matches in time
     */
    public function waitForMessage(?string $subject = null, ?DateTimeInterface $since = null, int $timeout = 30): Message
    {
        return $this->sandbox->waitForMessage($this->address, $subject, $since, $timeout);
    }

    /**
     * Messages to this address, newest first.
     *
     * @return list<MessageSummary>
     */
    public function messages(?string $subject = null, int $limit = 50): array
    {
        return $this->sandbox->messages($this->address, $subject, limit: $limit);
    }

    public function __toString(): string
    {
        return $this->address;
    }
}
