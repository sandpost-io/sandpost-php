<?php

declare(strict_types=1);

namespace Sandpost\Tests;

/**
 * A minimal SMTP client for the live tests, with STARTTLS, reading
 * SANDPOST_SMTP_HOST, _PORT, _USERNAME, _PASSWORD (unless given) and, for a certificate
 * that is not public, _CAFILE.
 */
final class Smtp
{
    /**
     * Sends a plain-text message, trying again for up to a minute while the
     * gateway answers with a temporary (4xx) refusal, as mailers do.
     */
    public static function send(string $to, string $subject, string $body, ?string $username = null, ?string $password = null): void
    {
        $deadline = microtime(true) + 60;
        while (true) {
            try {
                self::attempt($to, $subject, $body, $username ?? (string) getenv('SANDPOST_SMTP_USERNAME'), $password ?? (string) getenv('SANDPOST_SMTP_PASSWORD'));

                return;
            } catch (TemporaryFailure $failure) {
                if (microtime(true) > $deadline) {
                    throw $failure;
                }
                usleep(random_int(200_000, 1_000_000));
            }
        }
    }

    private static function attempt(string $to, string $subject, string $body, string $username, string $password): void
    {
        $host = (string) getenv('SANDPOST_SMTP_HOST');
        $socket = stream_socket_client(sprintf('tcp://%s:%s', $host, getenv('SANDPOST_SMTP_PORT')), $code, $error, 10);
        if ($socket === false) {
            throw new \RuntimeException("Could not connect: $error");
        }
        try {
            $expect = static function (string $code) use ($socket): void {
                do {
                    $line = (string) fgets($socket);
                } while (($line[3] ?? ' ') === '-');
                if (!str_starts_with($line, $code)) {
                    throw str_starts_with($line, '4')
                        ? new TemporaryFailure(trim($line))
                        : new \RuntimeException(sprintf('Expected %s, got: %s', $code, trim($line)));
                }
            };
            $say = static function (string $line, string $code) use ($socket, $expect): void {
                fwrite($socket, $line."\r\n");
                $expect($code);
            };
            $expect('220');
            $say('EHLO php-client.test', '250');
            $say('STARTTLS', '220');
            stream_context_set_option($socket, 'ssl', 'peer_name', $host);
            $cafile = getenv('SANDPOST_SMTP_CAFILE');
            if ($cafile !== false) {
                stream_context_set_option($socket, 'ssl', 'cafile', $cafile);
            }
            if (!stream_socket_enable_crypto($socket, true, \STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | \STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new \RuntimeException('TLS failed.');
            }
            $say('EHLO php-client.test', '250');
            $say('AUTH PLAIN '.base64_encode("\0".$username."\0".$password), '235');
            $say('MAIL FROM:<shop@example.test>', '250');
            $say("RCPT TO:<$to>", '250');
            $say('DATA', '354');
            $say("From: Shop <shop@example.test>\r\nTo: $to\r\nSubject: $subject\r\n\r\n$body\r\n.", '250');
            $say('QUIT', '221');
        } finally {
            fclose($socket);
        }
    }
}

final class TemporaryFailure extends \RuntimeException
{
}
