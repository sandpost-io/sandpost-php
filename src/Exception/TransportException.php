<?php

declare(strict_types=1);

namespace Sandpost\Exception;

/** Sandpost could not be reached. */
final class TransportException extends \RuntimeException implements SandpostException
{
}
