<?php

declare(strict_types=1);

namespace Sandpost;

use Sandpost\Exception\ApiException;

/**
 * A Sandpost project, reached with a project token made on the project's
 * page in the web app. It creates and deletes sandboxes, and reads mail in
 * all of them: a CI job can make a sandbox for each run and delete it at
 * the end.
 *
 *     $project = Project::fromEnvironment();
 *     $sandbox = $project->createSandbox('ci-'.getenv('CI_JOB_ID'));
 *     // ... configure your app with $sandbox->smtp, run the tests ...
 *     $project->deleteSandbox($sandbox);
 */
final class Project
{
    private readonly Client $client;

    public function __construct(
        #[\SensitiveParameter] private readonly string $token,
        public readonly string $id,
        private readonly ?string $url = null,
        private readonly ?Transport $transport = null,
    ) {
        $this->client = new Client($token, $url, $transport);
    }

    /**
     * Reads SANDPOST_API_TOKEN, SANDPOST_PROJECT_ID and, if set,
     * SANDPOST_API_URL.
     */
    public static function fromEnvironment(?Transport $transport = null): self
    {
        $token = Client::environment('SANDPOST_API_TOKEN');
        $id = Client::environment('SANDPOST_PROJECT_ID');
        if ($token === null || $id === null) {
            throw new \RuntimeException('Set SANDPOST_API_TOKEN and SANDPOST_PROJECT_ID.');
        }

        return new self($token, $id, Client::environment('SANDPOST_API_URL'), $transport);
    }

    /**
     * Creates a sandbox. Its `smtp` holds the SMTP login for your
     * application, password included: this is the only time it is known.
     *
     * @throws ApiException `too_many_sandboxes` at the organization's limit
     */
    public function createSandbox(string $name): Sandbox
    {
        $data = $this->client->json('POST', "/v1/projects/{$this->id}/sandboxes", body: ['name' => $name]);

        return new Sandbox($this->token, $data['id'], $this->url, $this->transport, Smtp::fromArray($data['smtp']));
    }

    /**
     * The project's sandboxes, oldest first.
     *
     * @return list<SandboxInfo>
     */
    public function sandboxes(): array
    {
        $data = $this->client->json('GET', "/v1/projects/{$this->id}/sandboxes");

        return array_map(SandboxInfo::fromArray(...), $data['sandboxes']);
    }

    /** A sandbox of the project, to read its mail. */
    public function sandbox(SandboxInfo|string $sandbox): Sandbox
    {
        return new Sandbox($this->token, \is_string($sandbox) ? $sandbox : $sandbox->id, $this->url, $this->transport);
    }

    /**
     * Deletes a sandbox with all its mail. Its SMTP login stops working at
     * once.
     */
    public function deleteSandbox(Sandbox|SandboxInfo|string $sandbox): void
    {
        $id = \is_string($sandbox) ? $sandbox : $sandbox->id;
        $this->client->request('DELETE', '/v1/sandboxes/'.rawurlencode($id));
    }
}
