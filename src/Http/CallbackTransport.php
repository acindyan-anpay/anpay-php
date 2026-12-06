<?php

namespace Acindyan\Anpay\Http;

use Closure;

/** Transport backed by a callable: fn (string $method, string $url, array $headers, ?string $body): Response. For tests. */
final class CallbackTransport implements Transport
{
    public function __construct(private readonly Closure $handler) {}

    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response
    {
        return ($this->handler)($method, $url, $headers, $body);
    }
}
