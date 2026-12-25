<?php

declare(strict_types=1);

namespace App\Entity;

use App\Invoice\Decimal;
use App\Invoice\LineInput;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
class InvoiceLine
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    public private(set) Uuid $id;

    #[ORM\Column(length: 300)]
    public private(set) string $description;

    /** Thousandths: 2.5 hours is 2500. */
    #[ORM\Column]
    public private(set) int $quantityThousandths;

    #[ORM\Column(type: Types::BIGINT)]
    public private(set) int $unitPriceCents;

    /** Hundredths of a percent: 20% is 2000. */
    #[ORM\Column]
    public private(set) int $taxRateBasisPoints;

    #[ORM\Column(length: 200, nullable: true)]
    public private(set) ?string $exemptionReason;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'lines')]
        #[ORM\JoinColumn(nullable: false)]
        private Invoice $invoice,
        #[ORM\Column]
        public private(set) int $position,
        LineInput $input,
    ) {
        $this->id = Uuid::v7();
        $this->description = trim($input->description);
        $this->quantityThousandths = Decimal::parse($input->quantity, 3);
        $this->unitPriceCents = Decimal::parse($input->unitPrice, 2);
        $this->taxRateBasisPoints = Decimal::parse($input->taxRate, 2);
        $reason = trim($input->exemptionReason ?? '');
        $this->exemptionReason = '' === $reason ? null : $reason;
    }

    public function netCents(): int
    {
        return Decimal::divide($this->quantityThousandths * $this->unitPriceCents, 1000);
    }

    public function getInvoice(): Invoice
    {
        return $this->invoice;
    }
}
