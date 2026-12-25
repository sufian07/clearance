<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * One filing of one version of an invoice. Its ID is the key the authority sees.
 * Sending again after a timeout reuses the submission, and so the key, which lets
 * the authority recognise a repeat. A corrected invoice gets a new submission.
 */
#[ORM\Entity]
#[ORM\Index(name: 'submission_due', columns: ['next_check_at'])]
class Submission
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    public private(set) Uuid $id;

    /** How many times it was sent. */
    #[ORM\Column]
    public private(set) int $attempts = 0;

    /** How many times in a row we asked and got no clear answer. */
    #[ORM\Column]
    public private(set) int $checks = 0;

    /** The authority has confirmed that it holds this filing. */
    #[ORM\Column]
    public private(set) bool $acknowledged = false;

    #[ORM\Column(length: 20, nullable: true)]
    public private(set) ?string $outcome = null;

    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $reference = null;

    #[ORM\Column(length: 500, nullable: true)]
    public private(set) ?string $detail = null;

    /** When to ask the authority next. Null once there is nothing left to ask. */
    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $nextCheckAt = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'submissions')]
        #[ORM\JoinColumn(nullable: false)]
        private Invoice $invoice,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
        $this->id = Uuid::v7();
    }

    public function getInvoice(): Invoice
    {
        return $this->invoice;
    }

    public function isOpen(): bool
    {
        return null === $this->outcome;
    }

    /** Set before sending: if the worker dies mid-call, the check still happens. */
    public function sent(\DateTimeImmutable $checkAt): void
    {
        ++$this->attempts;
        $this->nextCheckAt = $checkAt;
    }

    public function acknowledge(): void
    {
        $this->acknowledged = true;
    }

    public function checkLater(\DateTimeImmutable $at, ?string $detail): void
    {
        ++$this->checks;
        $this->nextCheckAt = $at;
        $this->detail = $detail;
    }

    public function postponeCheck(\DateTimeImmutable $at): void
    {
        $this->nextCheckAt = $at;
    }

    public function neverArrived(): void
    {
        $this->checks = 0;
        $this->nextCheckAt = null;
        $this->detail = null;
    }

    public function close(string $outcome, ?string $reference, ?string $detail): void
    {
        $this->outcome = $outcome;
        $this->reference = $reference;
        $this->detail = $detail;
        $this->nextCheckAt = null;
        $this->acknowledged = true;
    }
}
