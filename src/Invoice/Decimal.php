<?php

declare(strict_types=1);

namespace App\Invoice;

/**
 * Money and quantities as whole numbers: "19.99" with 2 places is 1999.
 * Floats never appear, so nothing is lost to binary rounding.
 */
final class Decimal
{
    public static function parse(string $value, int $places): int
    {
        if (1 !== preg_match('/^(\d{1,15})(?:\.(\d{1,'.$places.'}))?$/D', $value, $parts)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a number with up to %d decimal places.', $value, $places));
        }

        return (int) ($parts[1].str_pad($parts[2] ?? '', $places, '0'));
    }

    public static function format(int $value, int $places): string
    {
        $digits = str_pad((string) abs($value), $places + 1, '0', \STR_PAD_LEFT);

        return ($value < 0 ? '-' : '').substr($digits, 0, -$places).'.'.substr($digits, -$places);
    }

    /** Divides and rounds half up. For amounts of zero or more. */
    public static function divide(int $amount, int $by): int
    {
        return intdiv($amount, $by) + (2 * ($amount % $by) >= $by ? 1 : 0);
    }
}
