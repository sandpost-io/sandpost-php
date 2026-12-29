<?php

declare(strict_types=1);

namespace Sandpost;

use DateTimeImmutable;

/**
 * A sandbox in a project's list.
 */
final readonly class SandboxInfo
{
    public function __construct(
        public string $id,
        public string $projectId,
        public string $name,
        public DateTimeImmutable $createdAt,
        /** Without the password. */
        public Smtp $smtp,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['id'],
            $data['project_id'],
            $data['name'],
            new DateTimeImmutable($data['created_at']),
            Smtp::fromArray($data['smtp']),
        );
    }
}
