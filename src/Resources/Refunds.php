<?php

namespace Acindyan\Anpay\Resources;

use Acindyan\Anpay\Anpay;
use Acindyan\Anpay\Refund;

final class Refunds
{
    public function __construct(private readonly Anpay $client) {}

    /**
     * Refund a paid checkout through the gateway that took it. Leave $amount null to refund
     * everything not yet refunded. Throws InvalidRequestException (amount_invalid,
     * refund_window_passed, manual_refund_required…), ConflictException (fully_refunded)
     * or ApiException with status 502 (gateway_refused: nothing was refunded).
     *
     * Pass your own $idempotencyKey (for example "order-1001-refund-1") so a retry never refunds twice.
     */
    public function create(string $checkoutSessionId, ?int $amount, string $reason, ?string $idempotencyKey = null): Refund
    {
        $body = ['checkout_session' => $checkoutSessionId, 'reason' => $reason];
        if ($amount !== null) {
            $body['amount'] = $amount;
        }

        return Refund::fromArray($this->client->request('POST', 'v1/refunds', $body, $idempotencyKey));
    }

    public function retrieve(string $id): Refund
    {
        return Refund::fromArray($this->client->request('GET', 'v1/refunds/'.rawurlencode($id)));
    }
}
