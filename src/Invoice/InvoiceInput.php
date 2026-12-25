<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Validator\Constraints as Assert;

/** What a caller sends. These checks cover shape only; InvoiceRules covers meaning. */
final readonly class InvoiceInput
{
    /** @param list<LineInput> $lines */
    public function __construct(
        #[Assert\Regex('/^[A-Za-z0-9][A-Za-z0-9\/._-]{0,49}$/D', message: 'Use up to 50 letters, digits or / . _ -')]
        public string $number,
        #[Assert\Date]
        #[Assert\NotBlank]
        public string $issueDate,
        // Only currencies with two decimal places, because amounts are stored in cents.
        #[Assert\Choice(['EUR', 'USD', 'GBP', 'NZD', 'MYR'])]
        public string $currency,
        #[Assert\Valid]
        public PartyInput $supplier,
        #[Assert\Valid]
        public PartyInput $customer,
        #[Assert\Valid]
        #[Assert\Count(min: 1, max: 100)]
        public array $lines,
        #[Assert\Valid]
        public TotalsInput $totals,
    ) {
    }

    /** Two identical requests have the same fingerprint, so a retry is not a duplicate. */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this, \JSON_THROW_ON_ERROR));
    }
}
