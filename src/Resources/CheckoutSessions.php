<?php

namespace Acindyan\Anpay\Resources;

use Acindyan\Anpay\Anpay;
use Acindyan\Anpay\CheckoutSession;

final class CheckoutSessions
{
    public function __construct(private readonly Anpay $client) {}

    /**
     * Start a checkout. Send the customer to $session->url.
     *
     * Required: amount (integer minor units: 150000 = LKR 1,500.00), currency (LKR|USD),
     * description (what is being paid for, shown to the customer and the gateway), return_url (allowlisted).
     * Optional: cancel_url, customer_ref (your order id), customer {first_name, last_name, email, phone,
     * address, city, country}, metadata (string values), preferred_gateway, expires_in_minutes,
     * line_items [{name, quantity, unit_amount}] that add up to amount (build them with LineItems::fit()).
     *
     * Pass your own $idempotencyKey (for example "order-1001") so a retried request never creates a second checkout.
     */
    public function create(array $params, ?string $idempotencyKey = null): CheckoutSession
    {
        return CheckoutSession::fromArray($this->client->request('POST', 'v1/checkout-sessions', $params, $idempotencyKey));
    }

    /** The authoritative state. Use it (or a webhook) before delivering an order. */
    public function retrieve(string $id): CheckoutSession
    {
        return CheckoutSession::fromArray($this->client->request('GET', 'v1/checkout-sessions/'.rawurlencode($id)));
    }

    /** Stops an unpaid checkout. A paid one throws ConflictException (refund it instead). */
    public function cancel(string $id, ?string $idempotencyKey = null): CheckoutSession
    {
        return CheckoutSession::fromArray($this->client->request('POST', 'v1/checkout-sessions/'.rawurlencode($id).'/cancel', [], $idempotencyKey ?? 'cancel-'.$id));
    }
}
