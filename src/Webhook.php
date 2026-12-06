<?php

namespace Acindyan\Anpay;

use Acindyan\Anpay\Exceptions\SignatureVerificationException;

/**
 * Verifies anpay's signed webhooks.
 *
 *   $event = Webhook::constructEvent(file_get_contents('php://input'), $_SERVER['HTTP_X_ANPAY_SIGNATURE'] ?? null, 'whsec_…');
 *
 * Header: X-Anpay-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the site's webhook secret>
 */
final class Webhook
{
    public const DEFAULT_TOLERANCE = 300;

    public static function constructEvent(string $payload, ?string $signatureHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): Event
    {
        self::verify($payload, $signatureHeader, $secret, $tolerance);
        $data = json_decode($payload, true);
        if (! is_array($data) || ! isset($data['id'], $data['type'])) {
            throw new SignatureVerificationException('The webhook body is not a valid anpay event.');
        }

        return Event::fromArray($data);
    }

    public static function verify(string $payload, ?string $signatureHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): void
    {
        if ($secret === '') {
            throw new SignatureVerificationException('No webhook secret configured.');
        }
        if (! $signatureHeader || ! preg_match('/t=(\d+),v1=([a-f0-9]{64})/', $signatureHeader, $m)) {
            throw new SignatureVerificationException('Missing or malformed X-Anpay-Signature header.');
        }
        if ($tolerance > 0 && abs(time() - (int) $m[1]) > $tolerance) {
            throw new SignatureVerificationException('The webhook signature is too old (or the server clock is wrong).');
        }
        if (! hash_equals(hash_hmac('sha256', $m[1].'.'.$payload, $secret), $m[2])) {
            throw new SignatureVerificationException('The webhook signature does not match.');
        }
    }

    /** Builds a signature header. Used for signed API requests and in tests. */
    public static function signature(string $secret, string $payload, ?int $time = null): string
    {
        $t = $time ?? time();

        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$payload, $secret);
    }
}
