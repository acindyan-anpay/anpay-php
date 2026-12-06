<?php

namespace Acindyan\Anpay\Exceptions;

/**
 * anpay answered with an error. $errorCode is anpay's machine-readable code
 * (invalid_request, url_not_allowed, already_paid, …); $fields holds
 * per-field validation messages when there are any.
 */
class ApiException extends AnpayException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly array $fields = [],
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $status);
    }

    /** Picks the most specific subclass for a status / code. */
    public static function from(int $status, array $body): self
    {
        $e = $body['error'] ?? [];
        $code = (string) ($e['code'] ?? 'unknown');
        $msg = (string) ($e['message'] ?? 'anpay returned HTTP '.$status);
        $fields = (array) ($e['fields'] ?? []);

        return match (true) {
            $status === 401 => new AuthenticationException($msg, $status, $code, $fields),
            $status === 403 => new PermissionException($msg, $status, $code, $fields),
            $status === 404 => new NotFoundException($msg, $status, $code, $fields),
            $status === 409 && str_starts_with($code, 'idempotency') => new IdempotencyException($msg, $status, $code, $fields),
            $status === 409 => new ConflictException($msg, $status, $code, $fields),
            $status === 429 => new RateLimitException($msg, $status, $code, $fields),
            $status === 400 || $status === 422 => new InvalidRequestException($msg, $status, $code, $fields),
            default => new self($msg, $status, $code, $fields),
        };
    }
}
