<?php

namespace Acindyan\Anpay;

/** A refund as anpay reports it. Amounts are integer minor units. */
final class Refund
{
    public function __construct(
        public readonly string $id,
        public readonly string $checkoutSession,
        public readonly int $amount,
        public readonly string $currency,
        /** pending | awaiting_approval | succeeded | failed | rejected */
        public readonly string $status,
        /** gateway | void (full refund before settlement) | manual (a bank transfer the business paid back itself) */
        public readonly string $method,
        public readonly ?string $reason,
        public readonly ?string $gatewayRefundId,
        public readonly ?string $failureMessage,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $d): self
    {
        return new self((string) ($d['id'] ?? ''), (string) ($d['checkout_session'] ?? ''), (int) ($d['amount'] ?? 0), (string) ($d['currency'] ?? ''),
            (string) ($d['status'] ?? ''), (string) ($d['method'] ?? 'gateway'), $d['reason'] ?? null, $d['gateway_refund_id'] ?? null,
            $d['failure_message'] ?? null, $d);
    }

    public function isSucceeded(): bool
    {
        return $this->status === 'succeeded';
    }

    public function formattedAmount(): string
    {
        return Money::format($this->amount, $this->currency);
    }
}
