<?php

namespace Acindyan\Anpay\Resources;

use Acindyan\Anpay\Anpay;

final class Gateways
{
    public function __construct(private readonly Anpay $client) {}

    /**
     * What the customer would be offered right now for this amount, before creating a checkout.
     *
     * @return array{mode: string, gateways: array<int, array{gateway: string, label: string}>, offline: bool, reason: ?string, amount: string}
     */
    public function available(int $amount, string $currency, ?string $country = null): array
    {
        return $this->client->request('GET', 'v1/gateways/available', null, null, array_filter(
            ['amount' => $amount, 'currency' => strtoupper($currency), 'country' => $country ? strtoupper($country) : null]));
    }
}
