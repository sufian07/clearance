<?php

declare(strict_types=1);

namespace App\Invoice;

/** Everything on an invoice taxed at one rate, for one reason. */
final readonly class TaxGroup
{
    public function __construct(
        public int $rateBasisPoints,
        public ?string $exemptionReason,
        public int $netCents,
        public int $taxCents,
    ) {
    }
}
