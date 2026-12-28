<?php

namespace Acindyan\Anpay;

/**
 * Builds the optional line_items of a checkout: [{name, quantity, unit_amount}], amounts in
 * integer minor units. anpay shows them on its checkout, receipt and payment pages only (never
 * to a gateway), and rejects a list that does not add up to the session amount.
 *
 * fit() never blocks a payment: a total that is a few minor units off from per-line rounding
 * gets a "Rounding" line; anything further off, or an empty list, returns null and the checkout
 * goes with its description alone.
 */
final class LineItems
{
    public const MAX = 100;

    public const NAME_MAX = 120;

    /**
     * @param  array<int, array{name?: mixed, quantity?: mixed, unit_amount?: mixed}>  $items
     * @return list<array{name: string, quantity: int, unit_amount: int}>|null
     */
    public static function fit(array $items, int $amount): ?array
    {
        $out = [];
        foreach ($items as $i) {
            $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($i['name'] ?? ''))) ?? '');
            $qty = (int) ($i['quantity'] ?? 1);
            if ($name === '' || $qty < 1 || ! is_numeric($i['unit_amount'] ?? null)) {
                continue;
            }
            $unit = (int) $i['unit_amount'];
            if ($unit === 0) {
                continue; // free extras add nothing the customer needs to check
            }
            $out[] = ['name' => mb_substr($name, 0, self::NAME_MAX), 'quantity' => min($qty, 100000), 'unit_amount' => $unit];
        }
        if (! $out) {
            return null;
        }
        if (count($out) > self::MAX) {
            return null; // too long to show usefully: the description says it
        }

        $diff = $amount - array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_amount'], $out));
        if ($diff !== 0) {
            if (abs($diff) > count($out) || count($out) >= self::MAX) {
                return null;
            }
            $out[] = ['name' => 'Rounding', 'quantity' => 1, 'unit_amount' => $diff];
        }

        return $out;
    }
}
