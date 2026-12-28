<?php

declare(strict_types=1);

namespace Sandpost;

/**
 * An attachment's details. `Sandbox::download($message, $attachment)`
 * gives its content.
 */
final readonly class Attachment
{
    public function __construct(
        public int $id,
        public ?string $filename,
        public string $contentType,
        public int $size,
        /** Shown inside the message, such as an image in the HTML. */
        public bool $inline,
        public ?string $contentId,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            filename: $data['filename'],
            contentType: $data['content_type'],
            size: $data['size'],
            inline: $data['inline'],
            contentId: $data['content_id'],
        );
    }
}
