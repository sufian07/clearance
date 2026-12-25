<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;

/**
 * Tax is rounded once per rate, not once per line. Rounding each line would
 * drift: three lines of 0.33 at 20% give 0.21 per line but 0.20 on the total.
 */
final class TaxCalculator
{
    /** @return list<TaxGroup> */
    public static function groups(Invoice $invoice): array
    {
        $nets = [];
        foreach ($invoice->getLines() as $line) {
            $key = $line->taxRateBasisPoints.'|'.$line->exemptionReason;
            $nets[$key] ??= [$line->taxRateBasisPoints, $line->exemptionReason, 0];
            $nets[$key][2] += $line->netCents();
        }

        return array_map(
            static fn (array $group) => new TaxGroup($group[0], $group[1], $group[2], self::tax($group[2], $group[0])),
            array_values($nets),
        );
    }

    public static function tax(int $netCents, int $rateBasisPoints): int
    {
        // Split first, so a large net times the rate cannot overflow an integer.
        return intdiv($netCents, 10_000) * $rateBasisPoints
            + Decimal::divide(($netCents % 10_000) * $rateBasisPoints, 10_000);
    }
}
