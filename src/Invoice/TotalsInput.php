<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TotalsInput
{
    private const string AMOUNT = '/^\d{1,13}(\.\d{1,2})?$/D';
    private const string HELP = 'Use a number with up to 2 decimal places.';

    public function __construct(
        #[Assert\Regex(self::AMOUNT, message: self::HELP)]
        public string $net,
        #[Assert\Regex(self::AMOUNT, message: self::HELP)]
        public string $tax,
        #[Assert\Regex(self::AMOUNT, message: self::HELP)]
        public string $gross,
    ) {
    }
}
