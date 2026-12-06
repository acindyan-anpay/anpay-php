<?php

namespace Acindyan\Anpay\Http;

/**
 * Sends one HTTP request. Swap it in tests, or to use your own HTTP stack.
 * Throw Acindyan\Anpay\Exceptions\ApiConnectionException when anpay can't be reached.
 */
interface Transport
{
    /** @param  array<string, string>  $headers */
    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response;
}
