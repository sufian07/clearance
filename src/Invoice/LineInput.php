<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Validator\Constraints as Assert;

/** Numbers arrive as text, such as "19.99", so JSON never turns them into floats. */
final readonly class LineInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 300)]
        public string $description,
        #[Assert\Regex('/^(?=.*[1-9])\d{1,5}(\.\d{1,3})?$/D', message: 'Use a number above 0, with up to 3 decimal places.')]
        public string $quantity,
        #[Assert\Regex('/^\d{1,7}(\.\d{1,2})?$/D', message: 'Use a number with up to 2 decimal places.')]
        public string $unitPrice,
        #[Assert\Regex('/^(\d{1,2}(\.\d{1,2})?|100)$/D', message: 'Use a percentage from 0 to 100, with up to 2 decimal places.')]
        public string $taxRate,
        #[Assert\Length(max: 200)]
        public ?string $exemptionReason = null,
    ) {
    }
}
