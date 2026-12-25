<?php

declare(strict_types=1);

namespace App\Entity;

use App\Invoice\Decimal;
use App\Invoice\InvoiceInput;
use App\Invoice\InvoiceStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'invoice_supplier_number', columns: ['supplier_tax_id', 'number'])]
#[ORM\Index(name: 'invoice_status', columns: ['status', 'id'])]
class Invoice
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 50)]
    private string $number;

    #[ORM\Column(length: 200)]
    private string $supplierName;

    #[ORM\Column(length: 30)]
    private string $supplierTaxId;

    #[ORM\Column(length: 200)]
    private string $customerName;

    #[ORM\Column(length: 30)]
    private string $customerTaxId;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $issueDate;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(type: Types::BIGINT)]
    private int $netCents;

    #[ORM\Column(type: Types::BIGINT)]
    private int $taxCents;

    #[ORM\Column(type: Types::BIGINT)]
    private int $grossCents;

    #[ORM\Column(length: 64)]
    private string $fingerprint;

    #[ORM\Column(length: 20, enumType: InvoiceStatus::class)]
    private InvoiceStatus $status = InvoiceStatus::Received;

    /** @var list<array{code: string, message: string}> */
    #[ORM\Column(type: Types::JSON)]
    private array $problems = [];

    /** @var Collection<int, InvoiceLine> */
    #[ORM\OneToMany(targetEntity: InvoiceLine::class, mappedBy: 'invoice', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $lines;

    /** @var Collection<int, Submission> */
    #[ORM\OneToMany(targetEntity: Submission::class, mappedBy: 'invoice', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $submissions;

    /** @var Collection<int, StatusChange> */
    #[ORM\OneToMany(targetEntity: StatusChange::class, mappedBy: 'invoice', cascade: ['persist'])]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    private Collection $history;

    public function __construct(InvoiceInput $input, #[ORM\Column] private \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->lines = new ArrayCollection();
        $this->submissions = new ArrayCollection();
        $this->history = new ArrayCollection();
        $this->number = $input->number;
        $this->supplierTaxId = $input->supplier->taxId;
        $this->fill($input);
        $this->recordChange(null, 'received', null, $createdAt);
    }

    /** Replaces everything except the supplier's tax ID and the number, which identify the invoice. */
    public function correct(InvoiceInput $input): void
    {
        if ($input->number !== $this->number || $input->supplier->taxId !== $this->supplierTaxId) {
            throw new \DomainException('The number and the supplier tax ID identify the invoice, so they cannot change.');
        }
        $this->lines->clear();
        $this->fill($input);
    }

    private function fill(InvoiceInput $input): void
    {
        $this->supplierName = trim($input->supplier->name);
        $this->customerName = trim($input->customer->name);
        $this->customerTaxId = $input->customer->taxId;
        $this->issueDate = new \DateTimeImmutable($input->issueDate);
        $this->currency = $input->currency;
        $this->netCents = Decimal::parse($input->totals->net, 2);
        $this->taxCents = Decimal::parse($input->totals->tax, 2);
        $this->grossCents = Decimal::parse($input->totals->gross, 2);
        $this->fingerprint = $input->fingerprint();
        $this->problems = [];
        foreach ($input->lines as $index => $line) {
            $this->lines->add(new InvoiceLine($this, $index + 1, $line));
        }
    }

    /** The submission still waiting for an answer, if there is one. */
    public function openSubmission(): ?Submission
    {
        return $this->submissions->findFirst(static fn (int $i, Submission $s) => $s->isOpen());
    }

    public function startSubmission(\DateTimeImmutable $now): Submission
    {
        $submission = new Submission($this, $now);
        $this->submissions->add($submission);

        return $submission;
    }

    public function recordChange(?string $from, string $to, ?string $reason, \DateTimeImmutable $at): void
    {
        $this->history->add(new StatusChange($this, $from, $to, $reason, $at));
    }

    /** Used by the state machine only. Everything else goes through its transitions. */
    public function getMarking(): string
    {
        return $this->status->value;
    }

    public function setMarking(string $marking): void
    {
        $this->status = InvoiceStatus::from($marking);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getSupplierName(): string
    {
        return $this->supplierName;
    }

    public function getSupplierTaxId(): string
    {
        return $this->supplierTaxId;
    }

    public function getCustomerName(): string
    {
        return $this->customerName;
    }

    public function getCustomerTaxId(): string
    {
        return $this->customerTaxId;
    }

    public function getIssueDate(): \DateTimeImmutable
    {
        return $this->issueDate;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getNetCents(): int
    {
        return $this->netCents;
    }

    public function getTaxCents(): int
    {
        return $this->taxCents;
    }

    public function getGrossCents(): int
    {
        return $this->grossCents;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return list<array{code: string, message: string}> */
    public function getProblems(): array
    {
        return $this->problems;
    }

    /** @param list<array{code: string, message: string}> $problems */
    public function setProblems(array $problems): void
    {
        $this->problems = $problems;
    }

    /** @return list<InvoiceLine> */
    public function getLines(): array
    {
        return array_values($this->lines->toArray());
    }

    /** @return list<Submission> */
    public function getSubmissions(): array
    {
        return array_values($this->submissions->toArray());
    }

    /** @return list<StatusChange> */
    public function getHistory(): array
    {
        return array_values($this->history->toArray());
    }
}
