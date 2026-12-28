<?php

declare(strict_types=1);

namespace Sandpost;

use DateTimeImmutable;

/**
 * A message in a list. `Sandbox::message($summary->id)` gives all of it.
 */
final readonly class MessageSummary
{
    /**
     * @param list<string> $to envelope recipients
     */
    public function __construct(
        public string $id,
        public ?string $subject,
        /** The envelope sender. */
        public string $from,
        public array $to,
        public DateTimeImmutable $receivedAt,
        /** `received` while it is being parsed, then `parsed` or `failed`. */
        public string $status,
        public int $size,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            subject: $data['subject'],
            from: $data['from'],
            to: $data['to'],
            receivedAt: new DateTimeImmutable($data['received_at']),
            status: $data['status'],
            size: $data['size'],
        );
    }
}
