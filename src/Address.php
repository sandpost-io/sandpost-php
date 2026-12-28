<?php

declare(strict_types=1);

namespace Sandpost;

/**
 * An address from a header, such as `Ann <ann@example.test>`.
 */
final readonly class Address
{
    public function __construct(
        public ?string $name,
        public ?string $address,
    ) {
    }

    /**
     * @param array{name: ?string, address: ?string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['address']);
    }

    public function __toString(): string
    {
        return $this->name === null ? (string) $this->address : sprintf('%s <%s>', $this->name, $this->address);
    }
}
