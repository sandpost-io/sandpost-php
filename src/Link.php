<?php

declare(strict_types=1);

namespace Sandpost;

final readonly class Link
{
    public function __construct(
        public string $href,
        /** What the link says, for links in the HTML. */
        public ?string $text,
    ) {
    }

    /**
     * @param array{href: string, text: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['href'], $data['text']);
    }
}
