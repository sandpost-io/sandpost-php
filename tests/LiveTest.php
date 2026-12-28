<?php

declare(strict_types=1);

namespace Sandpost\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Sandpost\Exception\TimeoutException;
use Sandpost\Sandbox;

/**
 * Sends a real email over SMTP and waits for it through the API. Runs only
 * when SANDPOST_API_TOKEN, SANDPOST_SANDBOX_ID, SANDPOST_SMTP_HOST,
 * SANDPOST_SMTP_PORT, SANDPOST_SMTP_USERNAME and SANDPOST_SMTP_PASSWORD are
 * set; SANDPOST_API_URL too, for a server other than api.sandpost.io, and
 * SANDPOST_SMTP_CAFILE for a gateway whose certificate is not public, such
 * as a local one.
 *
 * tests/parallel.php runs many of these at once.
 */
#[Group('live')]
final class LiveTest extends TestCase
{
    public function testAnEmailSentOverSmtpCanBeWaitedFor(): void
    {
        foreach (['SANDPOST_API_TOKEN', 'SANDPOST_SANDBOX_ID', 'SANDPOST_SMTP_HOST', 'SANDPOST_SMTP_PORT', 'SANDPOST_SMTP_USERNAME', 'SANDPOST_SMTP_PASSWORD'] as $name) {
            if (getenv($name) === false) {
                self::markTestSkipped("Set $name to run against a real Sandpost.");
            }
        }
        $sandbox = Sandbox::fromEnvironment();
        $inbox = $sandbox->uniqueAddress('php-client');

        $sent = new \DateTimeImmutable();
        Smtp::send($inbox->address, 'Your sign-in code', "Hi,\r\n\r\nYour code is 482913.\r\nOr open https://shop.test/sign-in?t=abc.\r\n");

        $email = $inbox->waitForMessage('sign-in code', timeout: 20);
        self::assertSame([$inbox->address], $email->envelopeTo);
        self::assertSame('482913', $email->code());
        self::assertSame('https://shop.test/sign-in?t=abc', $email->link('sign-in')?->href);
        self::assertStringContainsString('Your code is 482913.', $sandbox->raw($email));
        self::assertGreaterThanOrEqual($sent->getTimestamp() - 5, $email->receivedAt->getTimestamp());

        $sandbox->delete($email);
        try {
            $inbox->waitForMessage(timeout: 1);
            self::fail('The deleted message was found.');
        } catch (TimeoutException) {
        }
    }
}
