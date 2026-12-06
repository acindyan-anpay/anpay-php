<?php

namespace Acindyan\Anpay;

use InvalidArgumentException;

/** anpay amounts are integer minor units. Never use floats for money. */
final class Money
{
    public const EXPONENTS = ['LKR' => 2, 'USD' => 2];

    /** "1500.00" or "1500" → 150000 */
    public static function toMinor(string|int $amount, string $currency): int
    {
        $exp = self::exponent($currency);
        $s = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.(\d+))?$/', $s, $m) || strlen($m[1] ?? '') > $exp) {
            throw new InvalidArgumentException("Invalid amount {$s} for {$currency}.");
        }
        [$int, $frac] = array_pad(explode('.', $s), 2, '');

        return (int) $int * (10 ** $exp) + (int) str_pad($frac, $exp, '0');
    }

    /** 150000 → "1500.00" */
    public static function toDecimal(int $minor, string $currency): string
    {
        $exp = self::exponent($currency);

        return number_format($minor / (10 ** $exp), $exp, '.', '');
    }

    /** 150000 → "LKR 1,500.00" */
    public static function format(int $minor, string $currency): string
    {
        $exp = self::exponent($currency);

        return strtoupper($currency).' '.number_format($minor / (10 ** $exp), $exp);
    }

    private static function exponent(string $currency): int
    {
        $c = strtoupper($currency);
        if (! isset(self::EXPONENTS[$c])) {
            throw new InvalidArgumentException("Unsupported currency {$currency}.");
        }

        return self::EXPONENTS[$c];
    }
}
