<?php

declare(strict_types=1);

namespace Sandpost\Exception;

/** No message matched before a wait's timeout. */
final class TimeoutException extends \RuntimeException implements SandpostException
{
}
