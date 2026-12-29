<?php

declare(strict_types=1);

namespace Sandpost\Tests;

use PHPUnit\Framework\TestCase;
use Sandpost\Exception\ApiException;
use Sandpost\Project;
use Sandpost\Response;
use Sandpost\Smtp;

final class ProjectTest extends TestCase
{
    private const string TOKEN = 'sandpost_project';
    private const string PROJECT = '01a2bc56-176a-754d-bfba-062a4bebba0c';
    private const string SANDBOX = '01a2bcac-920e-776e-abe3-077ae6b68704';

    public function testCreatesASandboxWithItsSmtpLogin(): void
    {
        $transport = new FakeTransport([
            new Response(201, json_encode([
                'id' => self::SANDBOX, 'project_id' => self::PROJECT, 'name' => 'ci-42',
                'created_at' => '2026-12-29T10:00:00.000000Z',
                'smtp' => ['host' => 'smtp.sandpost.io', 'port' => 587, 'username' => 'sbx-abc', 'password' => 'p@ss/word'],
            ], \JSON_THROW_ON_ERROR)),
            new Response(200, '{"messages":[],"next":null}'),
        ]);
        $project = new Project(self::TOKEN, self::PROJECT, transport: $transport);

        $sandbox = $project->createSandbox('ci-42');

        $request = $transport->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://api.sandpost.io/v1/projects/'.self::PROJECT.'/sandboxes', $request['url']);
        self::assertSame('{"name":"ci-42"}', $request['body']);
        self::assertSame('application/json', $request['headers']['Content-Type']);
        self::assertSame(self::SANDBOX, $sandbox->id);
        self::assertSame('p@ss/word', $sandbox->smtp?->password);
        self::assertSame('smtp://sbx-abc:p%40ss%2Fword@smtp.sandpost.io:587', $sandbox->smtp?->dsn());
        self::assertStringNotContainsString('p@ss', print_r($sandbox->smtp, true));

        // The sandbox reads its mail with the same token.
        $sandbox->messages();
        self::assertSame('Bearer sandpost_project', $transport->requests[1]['headers']['Authorization']);
        self::assertStringContainsString('/v1/sandboxes/'.self::SANDBOX.'/messages', $transport->requests[1]['url']);
    }

    public function testListsAndDeletesSandboxes(): void
    {
        $transport = new FakeTransport([
            new Response(200, json_encode(['sandboxes' => [[
                'id' => self::SANDBOX, 'project_id' => self::PROJECT, 'name' => 'old-run',
                'created_at' => '2026-12-20T10:00:00.000000Z',
                'smtp' => ['host' => 'smtp.sandpost.io', 'port' => 587, 'username' => 'sbx-abc'],
            ]]], \JSON_THROW_ON_ERROR)),
            new Response(204, ''),
        ]);
        $project = new Project(self::TOKEN, self::PROJECT, transport: $transport);

        $sandboxes = $project->sandboxes();
        self::assertSame('old-run', $sandboxes[0]->name);
        self::assertNull($sandboxes[0]->smtp->password);
        self::assertSame('2026-12-20', $sandboxes[0]->createdAt->format('Y-m-d'));

        $project->deleteSandbox($sandboxes[0]);
        self::assertSame('DELETE', $transport->requests[1]['method']);
        self::assertStringEndsWith('/v1/sandboxes/'.self::SANDBOX, $transport->requests[1]['url']);
        self::assertNull($transport->requests[1]['body']);
    }

    public function testTheLimitIsAnApiError(): void
    {
        $project = new Project(self::TOKEN, self::PROJECT, transport: new FakeTransport([
            new Response(429, '{"error":"too_many_sandboxes","message":"The organization has 100 sandboxes."}'),
        ]));

        try {
            $project->createSandbox('one more');
            self::fail('No exception.');
        } catch (ApiException $exception) {
            self::assertSame('too_many_sandboxes', $exception->error);
            self::assertSame(429, $exception->status);
        }
    }

    public function testADsnWithoutAPasswordHasNone(): void
    {
        self::assertSame('smtp://sbx-abc@smtp.sandpost.io:587', (new Smtp('smtp.sandpost.io', 587, 'sbx-abc'))->dsn());
    }
}
