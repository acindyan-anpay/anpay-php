<?php

namespace Acindyan\Anpay;

/** A checkout session as anpay reports it. Amounts are integer minor units. */
final class CheckoutSession
{
    public const OPEN_STATES = ['open', 'routing', 'awaiting_gateway'];

    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $reason,
        public readonly ?string $reasonMessage,
        public readonly int $amount,
        public readonly string $currency,
        public readonly string $description,
        public readonly ?string $customerRef,
        public readonly array $metadata,
        public readonly string $url,
        public readonly bool $livemode,
        public readonly ?string $expiresAt,
        public readonly ?string $paidAt,
        /** {attempt, gateway, gateway_txn_id, auth_code, confirmed_at} once paid */
        public readonly ?array $payment,
        /** [{attempt, gateway, status, reason}] */
        public readonly array $attempts,
        public readonly array $raw,
        /** Minor units refunded so far */
        public readonly int $amountRefunded = 0,
        /** [{name, quantity, unit_amount, amount}] when the checkout was created with line_items */
        public readonly ?array $lineItems = null,
    ) {}

    public static function fromArray(array $d): self
    {
        return new self(
            (string) ($d['id'] ?? ''), (string) ($d['status'] ?? ''), $d['reason'] ?? null, $d['reason_message'] ?? null,
            (int) ($d['amount'] ?? 0), (string) ($d['currency'] ?? ''), (string) ($d['description'] ?? ''), $d['customer_ref'] ?? null,
            (array) ($d['metadata'] ?? []), (string) ($d['url'] ?? ''), (bool) ($d['livemode'] ?? false),
            $d['expires_at'] ?? null, $d['paid_at'] ?? null, $d['payment'] ?? null, (array) ($d['attempts'] ?? []), $d,
            (int) ($d['amount_refunded'] ?? 0),
            isset($d['line_items']) && is_array($d['line_items']) ? $d['line_items'] : null,
        );
    }

    /** Deliver only when this is true (confirmed by the gateway and checked server-side by anpay). */
    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Paid, including after a partial or full refund. */
    public function wasPaid(): bool
    {
        return in_array($this->status, ['paid', 'partially_refunded', 'refunded'], true);
    }

    /** Bank transfer or deposit uploaded and waiting for the business to check the slip. Don't deliver yet. */
    public function isOfflinePending(): bool
    {
        return $this->status === 'awaiting_gateway' && $this->reason === 'offline_pending';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    public function isFinal(): bool
    {
        return ! $this->isOpen();
    }

    /** "LKR 1,500.00" */
    public function formattedAmount(): string
    {
        return Money::format($this->amount, $this->currency);
    }
}
