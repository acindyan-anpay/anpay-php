<?php

namespace Acindyan\Anpay\Integration;

use Acindyan\Anpay\Anpay;
use Acindyan\Anpay\CheckoutSession;
use Acindyan\Anpay\Exceptions\InvalidRequestException;
use Acindyan\Anpay\Exceptions\NotFoundException;
use Acindyan\Anpay\Webhook;

/**
 * The payment side every shop plugin shares: start one checkout per order,
 * and turn returns and webhooks into order updates. A payment is recorded only
 * when anpay says the session is paid AND its order, amount and currency match
 * the order (never trust the return link or the amount on its own).
 *
 * One order = one checkout at a time, for the whole amount (anpay never splits
 * an order across gateways). A new checkout is started only after the last one ended.
 */
final class OrderPayments
{
    public const PAID = 'paid';
    public const OFFLINE_PENDING = 'offline_pending';
    public const FAILED = 'failed';
    public const OPEN = 'open';
    public const REFUNDED = 'refunded';
    public const MISMATCH = 'mismatch';
    public const IGNORED = 'ignored';
    public const DUPLICATE = 'duplicate';

    public function __construct(
        private readonly Anpay $anpay,
        private readonly OrderStore $store,
        private readonly string $webhookSecret,
        private readonly string $keyPrefix = 'order',
    ) {}

    /**
     * The checkout to send the customer to. Re-uses the order's open checkout when it
     * still fits, so a double click or a page reload never makes a second one.
     *
     * @param  array<string, string|null>  $customer  real details from the order only (first_name, last_name, email, phone, address, city, country)
     * @param  array<int, array{name: string, quantity?: int, unit_amount: int}>  $lineItems  the order's lines in minor units, shipping, fees and
     *                                                                                    tax as lines of their own and discounts as negative lines; dropped when they don't add up
     */
    public function start(string $ref, string $description, string $returnUrl, array $customer = [], array $metadata = [], ?string $cancelUrl = null, array $lineItems = []): CheckoutSession
    {
        $order = $this->store->find($ref) ?? throw new InvalidRequestException('That order was not found.', 404, 'order_not_found');
        if ($order['paid']) {
            throw new InvalidRequestException('That order is already paid.', 409, 'order_paid');
        }
        $current = $this->store->currentSession($ref);
        if ($current) {
            try {
                $s = $this->anpay->checkoutSessions->retrieve($current['id']);
                if ($s->isPaid()) {
                    $this->apply($s);
                    throw new InvalidRequestException('That order is already paid.', 409, 'order_paid');
                }
                if ($s->isOpen() && $this->fits($s, $order)) {
                    return $s;
                }
                if ($s->isOpen()) {
                    $this->anpay->checkoutSessions->cancel($s->id); // the order changed: the old amount must not be paid
                }
            } catch (NotFoundException) {
            }
        }

        $try = ($current['try'] ?? 0) + 1;
        $body = [
            'amount' => $order['amount'],
            'currency' => strtoupper($order['currency']),
            'description' => mb_substr($description, 0, 255),
            'return_url' => $returnUrl,
            'customer_ref' => $ref,
            'metadata' => array_map('strval', $metadata) + ['order_ref' => $ref],
        ];
        if ($cancelUrl) {
            $body['cancel_url'] = $cancelUrl;
        }
        if ($c = self::customer($customer)) {
            $body['customer'] = $c;
        }
        if ($lines = \Acindyan\Anpay\LineItems::fit($lineItems, (int) $order['amount'])) {
            $body['line_items'] = $lines;
        }
        $key = substr($this->keyPrefix.'-'.$ref.'-'.$try.'-'.$order['amount'].strtoupper($order['currency']), 0, 120);
        $s = $this->anpay->checkoutSessions->create($body, idempotencyKey: $key);
        $this->store->rememberSession($ref, $s->id, $try);

        return $s;
    }

    /**
     * The customer is back. Returns [order ref, outcome, session].
     *
     * @return array{0: string, 1: string, 2: CheckoutSession}
     */
    public function handleReturn(array $query): array
    {
        $s = $this->anpay->confirmReturn($query, $this->webhookSecret);

        return [(string) $s->customerRef, $this->apply($s), $s];
    }

    /** A webhook from anpay. Throws SignatureVerificationException when it isn't genuine (answer 400). */
    public function handleWebhook(string $payload, ?string $signatureHeader): string
    {
        $event = Webhook::constructEvent($payload, $signatureHeader, $this->webhookSecret);
        if ($this->store->eventSeen($event->id)) {
            return self::DUPLICATE;
        }
        $s = $event->session();
        $outcome = $s ? $this->apply($s) : self::IGNORED;
        $this->store->markEventSeen($event->id); // only after it was handled, so a failure is retried

        return $outcome;
    }

    /**
     * Refund the order's paid checkout (from the shop's own refund screen). $amount null = all
     * that is not refunded yet. $key makes a retry safe: use the shop's own refund id when it has one.
     */
    public function refund(string $ref, ?int $amount, string $reason, string $key): \Acindyan\Anpay\Refund
    {
        $current = $this->store->currentSession($ref) ?? throw new InvalidRequestException('This order has no anpay payment.', 404, 'not_found');
        $s = $this->anpay->checkoutSessions->retrieve($current['id']);
        if (! $s->wasPaid()) {
            throw new InvalidRequestException('This order\'s anpay checkout is not paid.', 422, 'not_paid');
        }

        return $this->anpay->refunds->create($s->id, $amount, trim($reason) !== '' ? $reason : 'Refund', substr($this->keyPrefix.'-'.$ref.'-refund-'.$key, 0, 120));
    }

    /** Applies what anpay reports about a session to its order. */
    public function apply(CheckoutSession $s): string
    {
        $ref = (string) $s->customerRef;
        $order = $ref === '' ? null : $this->store->find($ref);
        if (! $order) {
            return self::IGNORED;
        }
        $current = $this->store->currentSession($ref);
        $isCurrent = $current && $current['id'] === $s->id;

        if ($s->isPaid()) {
            if ($order['paid']) {
                $this->store->markPaid($ref, $s); // repeat: the store ignores it, or notes a second payment

                return self::PAID;
            }
            if (! $this->fits($s, $order)) {
                $this->store->flagMismatch($ref, $s, 'anpay was paid '.$s->formattedAmount().' but the order is for '
                    .\Acindyan\Anpay\Money::format($order['amount'], $order['currency']).'.');

                return self::MISMATCH;
            }
            $this->store->markPaid($ref, $s);

            return self::PAID;
        }
        if (in_array($s->status, ['refunded', 'partially_refunded'], true)) {
            $this->store->markRefunded($ref, $s);

            return self::REFUNDED;
        }
        if ($s->isOfflinePending()) {
            if ($isCurrent && ! $order['paid']) {
                $this->store->markOfflinePending($ref, $s);
            }

            return self::OFFLINE_PENDING;
        }
        if ($s->isOpen()) {
            return self::OPEN;
        }
        // failed, cancelled, expired, rejected: only the order's current checkout changes it.
        if ($isCurrent && ! $order['paid']) {
            $this->store->markFailed($ref, $s);
        }

        return self::FAILED;
    }

    private function fits(CheckoutSession $s, array $order): bool
    {
        return $s->amount === (int) $order['amount'] && strtoupper($s->currency) === strtoupper((string) $order['currency']);
    }

    /** Keeps only well-formed real details, so a typo in the order never blocks the payment. */
    private static function customer(array $c): array
    {
        $out = [];
        foreach (['first_name' => 80, 'last_name' => 80, 'address' => 255, 'city' => 80] as $k => $max) {
            if (($v = trim((string) ($c[$k] ?? ''))) !== '') {
                $out[$k] = mb_substr($v, 0, $max);
            }
        }
        $email = trim((string) ($c['email'] ?? ''));
        if ($email !== '' && strlen($email) <= 191 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $out['email'] = $email;
        }
        $phone = trim((string) ($c['phone'] ?? ''));
        if (preg_match('/^[0-9+\-\s()]{6,32}$/', $phone)) {
            $out['phone'] = $phone;
        }
        $country = strtoupper(trim((string) ($c['country'] ?? '')));
        if (preg_match('/^[A-Z]{2}$/', $country)) {
            $out['country'] = $country;
        }

        return $out;
    }
}
