<?php

namespace Acindyan\Anpay;

/**
 * A verified webhook event. Types: checkout.paid, checkout.failed, checkout.cancelled,
 * checkout.expired, checkout.offline_pending, checkout.offline_rejected, checkout.refunded,
 * dispute.opened, limit.alert, credit.blocked. The same event can arrive more than once: use $id to ignore repeats.
 */
final class Event
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly int $created,
        public readonly array $data,
        public readonly array $raw,
    ) {}

    public static function fromArray(array $d): self
    {
        return new self((string) ($d['id'] ?? ''), (string) ($d['type'] ?? ''), (int) ($d['created'] ?? 0), (array) ($d['data'] ?? []), $d);
    }

    /** The checkout session in the event, for checkout.* events. */
    public function session(): ?CheckoutSession
    {
        return str_starts_with($this->type, 'checkout.') && isset($this->data['id']) ? CheckoutSession::fromArray($this->data) : null;
    }
}
