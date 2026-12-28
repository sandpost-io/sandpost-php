<?php

declare(strict_types=1);

namespace Sandpost;

use DateTimeInterface;
use Sandpost\Exception\ApiException;
use Sandpost\Exception\TimeoutException;

/**
 * One Sandpost sandbox, reached with an API token made for it in the web
 * app. A token reaches its own sandbox only.
 *
 *     $sandbox = Sandbox::fromEnvironment();
 *     $inbox = $sandbox->uniqueAddress('signup');
 *     // ... your app sends mail to $inbox->address ...
 *     $email = $inbox->waitForMessage(subject: 'Confirm your account');
 *     $email->links[0]->href;
 */
final class Sandbox
{
    public const string DEFAULT_URL = 'https://api.sandpost.io';

    /** The longest the server lets a wait last, in seconds. */
    public const int MAX_WAIT = 60;

    private readonly string $url;
    private readonly Transport $transport;

    public function __construct(
        private readonly string $token,
        public readonly string $id,
        ?string $url = null,
        ?Transport $transport = null,
    ) {
        if (!str_starts_with($token, 'sandpost_')) {
            throw new \InvalidArgumentException('A Sandpost API token starts with "sandpost_".');
        }
        $this->url = rtrim($url ?? self::DEFAULT_URL, '/');
        $this->transport = $transport ?? new CurlTransport();
    }

    /**
     * Reads SANDPOST_API_TOKEN, SANDPOST_SANDBOX_ID and, if set,
     * SANDPOST_API_URL: keep the token in your CI's secrets.
     */
    public static function fromEnvironment(?Transport $transport = null): self
    {
        $token = self::environment('SANDPOST_API_TOKEN');
        $id = self::environment('SANDPOST_SANDBOX_ID');
        if ($token === null || $id === null) {
            throw new \RuntimeException('Set SANDPOST_API_TOKEN and SANDPOST_SANDBOX_ID.');
        }

        return new self($token, $id, self::environment('SANDPOST_API_URL'), $transport);
    }

    /**
     * A new address that only this test uses, such as
     * `signup-7f3a9c2e1b@example.test`, so tests that run at the same time
     * never pick up each other's mail. Sandpost accepts mail for any
     * address; use `$domain` if your app checks the domain.
     */
    public function uniqueAddress(string $label = 'test', string $domain = 'example.test'): Inbox
    {
        $label = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $label) ?? '', '-'));

        return new Inbox($this, sprintf('%s-%s@%s', $label === '' ? 'test' : $label, bin2hex(random_bytes(5)), $domain));
    }

    /**
     * Waits for the first message that matches, and returns it. Mail that
     * arrived before the call counts too, so a fast email is never missed.
     *
     * @param string|null $to      an envelope recipient, so Bcc counts too
     * @param string|null $subject part of the subject, ignoring case
     * @param int         $timeout seconds, at most 60
     *
     * @throws TimeoutException if nothing matches in time
     */
    public function waitForMessage(
        ?string $to = null,
        ?string $subject = null,
        ?DateTimeInterface $since = null,
        int $timeout = 30,
    ): Message {
        if ($timeout < 0 || $timeout > self::MAX_WAIT) {
            throw new \InvalidArgumentException(sprintf('The timeout must be from 0 to %d seconds.', self::MAX_WAIT));
        }
        $query = $this->filter($to, $subject, $since) + ['timeout' => $timeout];
        try {
            // The request may be held for the whole wait.
            $data = $this->json('GET', "/v1/sandboxes/{$this->id}/messages/wait", $query, $timeout + 15);
        } catch (ApiException $exception) {
            if ($exception->error === 'timeout') {
                throw new TimeoutException(sprintf('No message matched within %d seconds.', $timeout), previous: $exception);
            }
            throw $exception;
        }

        return Message::fromArray($data);
    }

    /**
     * The newest messages that match, newest first.
     *
     * @return list<MessageSummary>
     */
    public function messages(
        ?string $to = null,
        ?string $subject = null,
        ?DateTimeInterface $since = null,
        int $limit = 50,
    ): array {
        $query = $this->filter($to, $subject, $since) + ['limit' => $limit];
        $data = $this->json('GET', "/v1/sandboxes/{$this->id}/messages", $query);

        return array_map(MessageSummary::fromArray(...), $data['messages']);
    }

    public function message(string $id): Message
    {
        return Message::fromArray($this->json('GET', '/v1/messages/'.rawurlencode($id)));
    }

    /** The message's original source. */
    public function raw(Message|MessageSummary|string $message): string
    {
        return $this->request('GET', '/v1/messages/'.rawurlencode(self::id($message)).'/raw')->body;
    }

    /** An attachment's content. */
    public function download(Message $message, Attachment $attachment): string
    {
        return $this->request('GET', sprintf('/v1/messages/%s/attachments/%d', rawurlencode($message->id), $attachment->id))->body;
    }

    public function delete(Message|MessageSummary|string $message): void
    {
        $this->request('DELETE', '/v1/messages/'.rawurlencode(self::id($message)));
    }

    /** Deletes every message in the sandbox, and returns how many. */
    public function empty(): int
    {
        return $this->json('DELETE', "/v1/sandboxes/{$this->id}/messages")['deleted'];
    }

    /**
     * @return array<string, string>
     */
    private function filter(?string $to, ?string $subject, ?DateTimeInterface $since): array
    {
        return array_filter([
            'to' => $to,
            'subject' => $subject,
            'since' => $since?->format(DateTimeInterface::RFC3339_EXTENDED),
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return array<string, mixed>
     */
    private function json(string $method, string $path, array $query = [], int $timeout = 30): array
    {
        $response = $this->request($method, $path, $query, $timeout);

        return json_decode($response->body, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string|int> $query
     */
    private function request(string $method, string $path, array $query = [], int $timeout = 30): Response
    {
        $url = $this->url.$path.($query === [] ? '' : '?'.http_build_query($query, encoding_type: \PHP_QUERY_RFC3986));
        $response = $this->transport->send($method, $url, [
            'Authorization' => 'Bearer '.$this->token,
            'Accept' => 'application/json',
            'User-Agent' => 'sandpost-php',
        ], $timeout);
        if ($response->status >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }

    private static function id(Message|MessageSummary|string $message): string
    {
        return \is_string($message) ? $message : $message->id;
    }

    private static function environment(string $name): ?string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
