<?php

namespace Acindyan\Anpay\Integration;

use Acindyan\Anpay\CheckoutSession;

/**
 * What a shop platform (WooCommerce, WHMCS, …) gives OrderPayments: its own
 * orders or invoices. $ref is the platform's order/invoice id as a string.
 *
 * Every mark…() call can come more than once (return and webhook, webhook
 * retries), so each must be safe to repeat.
 */
interface OrderStore
{
    /**
     * @return array{amount: int, currency: string, paid: bool}|null
     *   amount in minor units (what is still owed), or null when there is no such order for this gateway
     */
    public function find(string $ref): ?array;

    /** Record the payment unless it is already recorded. */
    public function markPaid(string $ref, CheckoutSession $session): void;

    /** Bank slip uploaded, waiting for the business to check it. Don't deliver yet. */
    public function markOfflinePending(string $ref, CheckoutSession $session): void;

    /** The current checkout ended unpaid (failed, cancelled, expired, slip rejected). Only called while unpaid. */
    public function markFailed(string $ref, CheckoutSession $session): void;

    /** anpay reports a refund (refunded or partially_refunded). */
    public function markRefunded(string $ref, CheckoutSession $session): void;

    /** A paid session doesn't match the order (amount or currency). Hold it for a person to check; never deliver. */
    public function flagMismatch(string $ref, CheckoutSession $session, string $why): void;

    /** @return array{id: string, try: int}|null the checkout last started for this order */
    public function currentSession(string $ref): ?array;

    public function rememberSession(string $ref, string $sessionId, int $try): void;

    public function eventSeen(string $eventId): bool;

    public function markEventSeen(string $eventId): void;
}
