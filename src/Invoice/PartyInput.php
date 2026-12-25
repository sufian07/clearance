<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PartyInput
{
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim')]
        #[Assert\Length(max: 200)]
        public string $name,
        #[Assert\NotBlank]
        #[Assert\Regex('/^[A-Z0-9-]{4,30}$/D', message: 'Use 4 to 30 capital letters, digits or hyphens.')]
        public string $taxId,
    ) {
    }
}
