<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/** One step in an invoice's history. Written once, never edited. */
#[ORM\Entity]
class StatusChange
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'history')]
        #[ORM\JoinColumn(nullable: false)]
        private Invoice $invoice,
        #[ORM\Column(length: 20, nullable: true)]
        public private(set) ?string $fromStatus,
        #[ORM\Column(length: 20)]
        public private(set) string $toStatus,
        #[ORM\Column(length: 500, nullable: true)]
        public private(set) ?string $reason,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $at,
    ) {
        $this->id = Uuid::v7();
    }

    public function getInvoice(): Invoice
    {
        return $this->invoice;
    }
}
