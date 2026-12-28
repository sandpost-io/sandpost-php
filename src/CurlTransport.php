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
    public function send(string $method, string $url, array $headers, int $timeout): Response
    {
        $handle = curl_init($url);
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
        ]);
        $body = curl_exec($handle);
        if ($body === false) {
            throw new TransportException(sprintf('Sandpost could not be reached: %s', curl_error($handle)));
        }

        return new Response(curl_getinfo($handle, \CURLINFO_RESPONSE_CODE), (string) $body);
    }
}
