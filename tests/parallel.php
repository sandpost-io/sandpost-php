<?php

declare(strict_types=1);

/*
 * The stage 3 check: many tests at once, each sending its own email over
 * SMTP and waiting for it through the API, must each get their own message
 * and nobody else's. With the live test's environment variables set:
 *
 *     php tests/parallel.php [tests per run = 100] [runs = 20]
 *
 * Each test is its own PHP process, as in a parallel test runner.
 */

use Sandpost\Sandbox;
use Sandpost\Tests\Smtp;

require __DIR__.'/../vendor/autoload.php';

if (($argv[1] ?? '') === '--one') {
    // One test: a unique address and a unique marker in subject and body.
    $sandbox = Sandbox::fromEnvironment();
    $inbox = $sandbox->uniqueAddress('parallel');
    $marker = bin2hex(random_bytes(8));
    Smtp::send($inbox->address, "Check $marker", "Your code is 482913.\r\nMarker: $marker\r\n");
    $email = $inbox->waitForMessage(timeout: 60);
    $problems = [];
    if ($email->envelopeTo !== [$inbox->address]) {
        $problems[] = 'recipients '.implode(', ', $email->envelopeTo);
    }
    if ($email->subject !== "Check $marker" || !str_contains((string) $email->text, $marker)) {
        $problems[] = 'someone else\'s message: '.$email->subject;
    }
    if ($email->code() !== '482913') {
        $problems[] = 'code '.var_export($email->code(), true);
    }
    echo $problems === [] ? "ok\n" : 'CROSSED '.$inbox->address.': '.implode('; ', $problems)."\n";
    exit($problems === [] ? 0 : 1);
}

$tests = (int) ($argv[1] ?? 100);
$runs = (int) ($argv[2] ?? 20);
$failedRuns = 0;
for ($run = 1; $run <= $runs; ++$run) {
    $started = microtime(true);
    $processes = [];
    for ($i = 0; $i < $tests; ++$i) {
        $process = proc_open([\PHP_BINARY, __FILE__, '--one'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $processes[] = [$process, $pipes];
    }
    $failures = [];
    foreach ($processes as [$process, $pipes]) {
        $output = trim(stream_get_contents($pipes[1]).stream_get_contents($pipes[2]));
        if (proc_close($process) !== 0) {
            $failures[] = $output;
        }
    }
    printf("run %2d: %d of %d passed in %.1f s\n", $run, $tests - count($failures), $tests, microtime(true) - $started);
    foreach (array_slice($failures, 0, 5) as $failure) {
        echo '  '.str_replace("\n", "\n  ", $failure)."\n";
    }
    $failedRuns += $failures === [] ? 0 : 1;
}
echo $failedRuns === 0 ? "All $runs runs passed.\n" : "$failedRuns of $runs runs failed.\n";
exit($failedRuns === 0 ? 0 : 1);
