<?php

namespace Acindyan\Anpay\Http;

final class Response
{
    /** @param  array<string, string>  $headers lower-cased names */
    public function __construct(public readonly int $status, public readonly string $body, public readonly array $headers = []) {}

    public function json(): array
    {
        $data = json_decode($this->body, true);

        return is_array($data) ? $data : [];
    }
}
