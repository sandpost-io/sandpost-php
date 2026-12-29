<?php

declare(strict_types=1);

namespace Sandpost\Tests;

use PHPUnit\Framework\TestCase;
use Sandpost\Exception\ApiException;
use Sandpost\Exception\TimeoutException;
use Sandpost\Response;
use Sandpost\Sandbox;

final class SandboxTest extends TestCase
{
    private const string TOKEN = 'sandpost_abc';
    private const string SANDBOX = '01a2bcac-920e-776e-abe3-077ae6b68704';

    public function testWaitsForAMessageAndReadsIt(): void
    {
        $transport = new FakeTransport([new Response(200, self::message())]);
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, 'http://127.0.0.1:3002/', $transport);

        $email = $sandbox->waitForMessage(to: 'signup-1@example.test', subject: 'Confirm & go', timeout: 20);

        $request = $transport->requests[0];
        self::assertSame('GET', $request['method']);
        self::assertSame(
            'http://127.0.0.1:3002/v1/sandboxes/'.self::SANDBOX.'/messages/wait?to=signup-1%40example.test&subject=Confirm%20%26%20go&timeout=20',
            $request['url'],
        );
        self::assertSame('Bearer sandpost_abc', $request['headers']['Authorization']);
        // The request outlasts the wait, so the server's answer arrives.
        self::assertGreaterThan(20, $request['timeout']);

        self::assertSame('Confirm your account', $email->subject);
        self::assertSame('Shop <shop@example.test>', (string) $email->from);
        self::assertSame(['audit@example.test'], $email->bcc);
        self::assertSame('482913', $email->code());
        self::assertSame('https://shop.test/confirm?t=abc', $email->link('confirm')?->href);
        self::assertSame('https://shop.test/help', $email->link('HELP')?->href);
        self::assertNull($email->link('nowhere'));
        self::assertSame('terms.pdf', $email->attachments[0]->filename);
        self::assertSame('2026-12-28T13:05:00+00:00', $email->receivedAt->format(\DATE_ATOM));
        self::assertNull($email->sentAt);
    }

    public function testAWaitThatRunsOutThrows(): void
    {
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: new FakeTransport([
            new Response(408, '{"error":"timeout","message":"No message matched before the timeout."}'),
        ]));

        $this->expectException(TimeoutException::class);
        $this->expectExceptionMessage('within 5 seconds');
        $sandbox->waitForMessage(to: 'x@example.test', timeout: 5);
    }

    public function testErrorsCarryTheApisCode(): void
    {
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: new FakeTransport([
            new Response(401, '{"error":"unauthorized","message":"Send an API token."}'),
            new Response(502, '<html>Bad gateway</html>'),
        ]));

        try {
            $sandbox->messages();
            self::fail('No exception.');
        } catch (ApiException $exception) {
            self::assertSame(401, $exception->status);
            self::assertSame('unauthorized', $exception->error);
            self::assertStringContainsString('Send an API token.', $exception->getMessage());
        }

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('http_502');
        $sandbox->messages();
    }

    public function testARequestOverTheRateIsTriedAgainAfterRetryAfter(): void
    {
        $tooMany = '{"error":"too_many_requests","message":"Too many requests."}';
        $transport = new FakeTransport([new Response(429, $tooMany, 1), new Response(200, '{"messages":[]}')]);
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: $transport);

        $started = microtime(true);
        self::assertSame([], $sandbox->messages());
        self::assertGreaterThanOrEqual(1.0, microtime(true) - $started);
        self::assertCount(2, $transport->requests);
    }

    public function testA429WithoutRetryAfterIsNotTriedAgain(): void
    {
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: new FakeTransport([
            new Response(429, '{"error":"too_many_waits","message":"At most 200 waits."}'),
        ]));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('too_many_waits');
        $sandbox->waitForMessage(to: 'x@example.test', timeout: 5);
    }

    public function testUniqueAddressesDifferAndAreTidy(): void
    {
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: new FakeTransport([]));

        $first = $sandbox->uniqueAddress('Sign up!');
        $second = $sandbox->uniqueAddress('Sign up!');
        self::assertMatchesRegularExpression('/^sign-up-[0-9a-f]{10}@example\.test$/', $first->address);
        self::assertNotSame($first->address, $second->address);
        self::assertStringEndsWith('@shop.test', $sandbox->uniqueAddress('', 'shop.test')->address);
        self::assertStringStartsWith('test-', $sandbox->uniqueAddress('***')->address);
    }

    public function testAnInboxWaitsForItsOwnAddress(): void
    {
        $transport = new FakeTransport([new Response(200, self::message())]);
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: $transport);
        $inbox = $sandbox->uniqueAddress('reset');

        $inbox->waitForMessage('Reset');

        self::assertStringContainsString('to='.rawurlencode($inbox->address).'&subject=Reset&timeout=30', $transport->requests[0]['url']);
    }

    public function testListsDeletesAndEmpties(): void
    {
        $list = json_encode(['messages' => [[
            'id' => 'm1', 'subject' => null, 'from' => 'a@example.test', 'to' => ['b@example.test'],
            'received_at' => '2026-12-28T13:05:00.000000Z', 'status' => 'received', 'size' => 120,
        ]], 'next' => null], \JSON_THROW_ON_ERROR);
        $transport = new FakeTransport([new Response(200, $list), new Response(204, ''), new Response(200, '{"deleted":3}')]);
        $sandbox = new Sandbox(self::TOKEN, self::SANDBOX, transport: $transport);

        $messages = $sandbox->messages(since: new \DateTimeImmutable('2026-12-28T12:00:00Z'), limit: 10);
        self::assertSame('received', $messages[0]->status);
        self::assertStringEndsWith('?since=2026-12-28T12%3A00%3A00.000%2B00%3A00&limit=10', $transport->requests[0]['url']);

        $sandbox->delete($messages[0]);
        self::assertSame('DELETE', $transport->requests[1]['method']);
        self::assertStringEndsWith('/v1/messages/m1', $transport->requests[1]['url']);
        self::assertSame(3, $sandbox->empty());
    }

    public function testRefusesWhatCannotWork(): void
    {
        try {
            new Sandbox('ghp_secret', self::SANDBOX);
            self::fail('No exception.');
        } catch (\InvalidArgumentException) {
        }
        $this->expectException(\InvalidArgumentException::class);
        (new Sandbox(self::TOKEN, self::SANDBOX, transport: new FakeTransport([])))->waitForMessage(timeout: 61);
    }

    private static function message(): string
    {
        return json_encode([
            'id' => '01a2bd12-4632-76f5-b938-287d79aa4c8f',
            'sandbox_id' => self::SANDBOX,
            'status' => 'parsed',
            'received_at' => '2026-12-28T13:05:00.000000Z',
            'sent_at' => null,
            'expires_at' => '2027-01-04T13:05:00.000000Z',
            'size' => 812,
            'subject' => 'Confirm your account',
            'from' => ['name' => 'Shop', 'address' => 'shop@example.test'],
            'to' => [['name' => 'Ann', 'address' => 'ann@example.test']],
            'cc' => [],
            'bcc' => ['audit@example.test'],
            'reply_to' => [],
            'envelope' => ['from' => 'shop@example.test', 'to' => ['ann@example.test', 'audit@example.test']],
            'text' => 'Your verification code is 482913.',
            'html' => null,
            'links' => [
                ['href' => 'https://shop.test/confirm?t=abc', 'text' => 'Confirm'],
                ['href' => 'https://shop.test/help', 'text' => 'Help'],
            ],
            'codes' => ['482913'],
            'attachments' => [[
                'id' => 2, 'filename' => 'terms.pdf', 'content_type' => 'application/pdf',
                'size' => 9, 'inline' => false, 'content_id' => null,
            ]],
        ], \JSON_THROW_ON_ERROR);
    }
}
