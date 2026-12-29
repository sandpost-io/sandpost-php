# Sandpost for PHP

Wait for, read and check real emails in your tests. Your app sends mail to
a [Sandpost](https://sandpost.io) sandbox over SMTP, as it would in
production; your tests read it through the API.

```sh
composer require --dev sandpost/sandpost
```

PHP 8.3 or newer, with the curl extension. No other dependencies.

## Setup

1. In the Sandpost web app, open a sandbox and set your app's SMTP settings
   to its credentials.
2. Under **API tokens**, make a token. Store it in your CI's secrets as
   `SANDPOST_API_TOKEN`, with the sandbox's ID as `SANDPOST_SANDBOX_ID`.

## Use

```php
use Sandpost\Sandbox;

$sandbox = Sandbox::fromEnvironment();

// A new address for this test only, so tests running at the same time
// never see each other's mail.
$inbox = $sandbox->uniqueAddress('signup');

$this->signUp(email: $inbox->address);

$email = $inbox->waitForMessage(subject: 'Confirm your account', timeout: 30);

$email->subject;                 // "Confirm your account"
$email->link('confirm')?->href;  // the first link whose address or text has "confirm"
$email->code();                  // a likely one-time code, such as "482913"
$email->text;                    // plain text body
$email->html;                    // HTML body
$email->bcc;                     // recipients in neither To nor Cc
```

`waitForMessage()` also finds mail that arrived before it was called, so a
fast email is never missed. It waits at most 60 seconds, and throws
`Sandpost\Exception\TimeoutException` if nothing matches.

Codes are a guess: digits or capital letters and digits mixed, next to
words such as "code" or "verification", or alone on a line.

## A sandbox per CI run

With a **project token** (made from the project's **API tokens** link on the
dashboard) CI can create its own sandbox and delete it afterwards. Set
`SANDPOST_API_TOKEN` and `SANDPOST_PROJECT_ID`:

```php
use Sandpost\Project;

$project = Project::fromEnvironment();
$sandbox = $project->createSandbox('ci-'.getenv('CI_JOB_ID'));

// The SMTP login, password included: this is the only time it is known.
$sandbox->smtp->dsn();     // smtp://sbx-...:...@smtp.sandpost.io:587, for MAILER_DSN
$sandbox->smtp->username;
$sandbox->smtp->password;

try {
    // ... run the tests, reading mail with $sandbox as above ...
} finally {
    $project->deleteSandbox($sandbox);
}
```

`$project->sandboxes()` lists the project's sandboxes, to delete any a
crashed job left behind. An organization may have 100.

## More

```php
$sandbox->waitForMessage(to: 'ann@example.test', subject: 'Welcome');
$sandbox->messages(to: 'ann@example.test', since: new DateTimeImmutable('-5 minutes'));
$sandbox->message($id);
$sandbox->raw($email);                                   // the original source
$sandbox->download($email, $email->attachments[0]);      // an attachment's content
$sandbox->delete($email);
$sandbox->empty();                                       // every message in the sandbox
```

Errors from the API are `Sandpost\Exception\ApiException`, with the HTTP
status and the API's error code (`unauthorized`, `not_found`, ...). Every
exception the library throws about Sandpost implements
`Sandpost\Exception\SandpostException`.

Over the organization's request rate, the API answers 429 with
`Retry-After`; the library waits that long, up to 10 seconds, and tries
again, three times at most.

## Tests

```sh
composer install
vendor/bin/phpunit
```

`tests/LiveTest.php` sends a real email and waits for it, when the
variables it lists are set. `php tests/parallel.php 100 20` runs 100 such
tests at once, 20 times, and checks that each gets its own message.
