<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** What the fake authority has on file. Only App\FakeAuthority may use it. */
#[ORM\Entity]
#[ORM\Table(name: 'fake_authority_filing')]
#[ORM\Index(name: 'fake_authority_invoice', columns: ['supplier_tax_id', 'number'])]
class FakeFiling
{
    public const string ACCEPTED = 'accepted';
    public const string REJECTED = 'rejected';
    public const string PENDING = 'pending';
    /** The request "got lost". The authority acts as if it never saw it. */
    public const string LOST = 'lost';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 36)]
        public private(set) string $filingKey,
        #[ORM\Column(length: 30)]
        public private(set) string $supplierTaxId,
        #[ORM\Column(length: 50)]
        public private(set) string $number,
        #[ORM\Column(length: 20)]
        public string $status,
        #[ORM\Column(length: 500, nullable: true)]
        public ?string $reason,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $receivedAt,
    ) {
    }

    public function reference(): string
    {
        return 'FAKE-'.strtoupper(substr(hash('sha256', $this->filingKey), 0, 12));
    }
}
