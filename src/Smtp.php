<?php

declare(strict_types=1);

namespace Sandpost;

/**
 * A sandbox's SMTP settings, for the application under test. The password
 * is only known right after `Project::createSandbox()`: Sandpost keeps a
 * hash of it, and cannot show it again.
 */
final readonly class Smtp
{
    public function __construct(
        public string $host,
        public int $port,
        public string $username,
        #[\SensitiveParameter] public ?string $password = null,
    ) {
    }

    /**
     * @param array{host: string, port: int, username: string, password?: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['host'], $data['port'], $data['username'], $data['password'] ?? null);
    }

    /**
     * As a URL, such as `smtp://user:pass@smtp.sandpost.io:587`, the form
     * Symfony Mailer's MAILER_DSN and many other libraries take.
     */
    public function dsn(): string
    {
        $password = $this->password === null ? '' : ':'.rawurlencode($this->password);

        return sprintf('smtp://%s%s@%s:%d', rawurlencode($this->username), $password, $this->host, $this->port);
    }

    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'port' => $this->port, 'username' => $this->username, 'password' => $this->password === null ? null : '(hidden)'];
    }
}
