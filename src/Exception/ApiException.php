<?php

declare(strict_types=1);

namespace Sandpost\Exception;

use Sandpost\Response;

/**
 * The API answered with an error, such as `unauthorized` (a wrong or
 * revoked token) or `not_found`.
 */
class ApiException extends \RuntimeException implements SandpostException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $error,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $data = json_decode($response->body, true);
        $error = \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : 'http_'.$response->status;
        $message = \is_array($data) && \is_string($data['message'] ?? null) ? $data['message'] : 'Sandpost answered with an error.';

        return new self(sprintf('%s (%s, HTTP %d)', $message, $error, $response->status), $response->status, $error);
    }
}
