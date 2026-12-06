<?php

namespace Acindyan\Anpay;

use Acindyan\Anpay\Exceptions\SignatureVerificationException;

/**
 * The customer coming back to your return_url:
 *   ?anpay_session=cs_…&status=paid|failed|cancelled|expired|offline_pending&reason=…&sig=…
 *
 * The signature proves anpay sent them, but a return is never proof of payment
 * on its own: confirm with $anpay->checkoutSessions->retrieve($result->sessionId)
 * (or Anpay::confirmReturn) before delivering.
 */
final class ReturnResult
{
    public function __construct(public readonly string $sessionId, public readonly string $status, public readonly ?string $reason) {}

    /** @param  array<string, mixed>  $query  usually $_GET */
    public static function verify(array $query, string $webhookSecret): self
    {
        $sig = (string) ($query['sig'] ?? '');
        if ($sig === '' || substr_count($sig, '.') !== 1) {
            throw new SignatureVerificationException('The return link has no anpay signature.');
        }
        [$payload, $mac] = explode('.', $sig);
        $expected = self::b64(hash_hmac('sha256', $payload, $webhookSecret, true));
        if (! hash_equals($expected, $mac)) {
            throw new SignatureVerificationException('The return link signature does not match.');
        }
        $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        if (! is_array($claims) || (int) ($claims['exp'] ?? 0) < time()) {
            throw new SignatureVerificationException('The return link has expired.');
        }
        // The plain query values must match what anpay signed.
        if (($query['anpay_session'] ?? null) !== ($claims['sid'] ?? null) || ($query['status'] ?? null) !== ($claims['status'] ?? null)) {
            throw new SignatureVerificationException('The return link was changed.');
        }

        return new self((string) $claims['sid'], (string) $claims['status'], $claims['reason'] ?? null);
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
