<?php

declare(strict_types=1);

namespace Sandpost;

use Sandpost\Exception\TransportException;

/**
 * Sends requests with PHP's curl extension, over HTTPS with the system's
 * certificate authorities.
 */
final class CurlTransport implements Transport
{
    public function send(string $method, string $url, array $headers, int $timeout, ?string $body = null): Response
    {
        $handle = curl_init($url);
        $retryAfter = null;
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        curl_setopt_array($handle, [
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_CONNECTTIMEOUT => 10,
            \CURLOPT_TIMEOUT => $timeout,
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTPS | \CURLPROTO_HTTP,
            \CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
                if (preg_match('/^retry-after:\s*(\d+)\s*$/i', $line, $match) === 1) {
                    $retryAfter = (int) $match[1];
                }

                return \strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, \CURLOPT_POSTFIELDS, $body);
        }
        $answer = curl_exec($handle);
        if ($answer === false) {
            throw new TransportException(sprintf('Sandpost could not be reached: %s', curl_error($handle)));
        }

        return new Response(curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), (string) $answer, $retryAfter);
    }
}
