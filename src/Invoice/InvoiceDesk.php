<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;
use App\Filing\SubmitInvoice;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/** Takes invoices in, checks them, and queues the good ones for filing. */
final readonly class InvoiceDesk
{
    public function __construct(
        private ManagerRegistry $doctrine,
        private InvoiceRules $rules,
        #[Target('invoice')]
        private WorkflowInterface $workflow,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    /** @throws DuplicateInvoice */
    public function receive(InvoiceInput $input): Receipt
    {
        if (null !== $existing = $this->findExisting($input)) {
            return $existing;
        }

        try {
            return $this->manager()->wrapInTransaction(function (EntityManagerInterface $em) use ($input): Receipt {
                $invoice = new Invoice($input, $this->clock->now());
                $em->persist($invoice);
                $this->checkAndQueue($invoice);

                return new Receipt($invoice, true);
            });
        } catch (UniqueConstraintViolationException $e) {
            // Another request stored the same number a moment ago. Doctrine closes
            // its entity manager after a failed write, so look again with a new one.
            $this->doctrine->resetManager();

            return $this->findExisting($input) ?? throw $e;
        }
    }

    /** @throws \DomainException when the invoice cannot be corrected */
    public function correct(Uuid $id, InvoiceInput $input): Invoice
    {
        return $this->change($id, 'correct', static fn (Invoice $invoice) => $invoice->correct($input));
    }

    /** @throws \DomainException when the invoice was not rejected */
    public function resubmit(Uuid $id): Invoice
    {
        return $this->change($id, 'resubmit', static fn () => null);
    }

    /** @param \Closure(Invoice): mixed $edit */
    private function change(Uuid $id, string $transition, \Closure $edit): Invoice
    {
        return $this->manager()->wrapInTransaction(function (EntityManagerInterface $em) use ($id, $transition, $edit): Invoice {
            $invoice = $em->find(Invoice::class, $id, LockMode::PESSIMISTIC_WRITE)
                ?? throw new \DomainException('There is no such invoice.');
            if (!$this->workflow->can($invoice, $transition)) {
                throw new \DomainException(\sprintf('This is not possible while the invoice is %s.', $invoice->getMarking()));
            }
            $edit($invoice);
            $this->workflow->apply($invoice, $transition);
            $this->checkAndQueue($invoice);

            return $invoice;
        });
    }

    private function checkAndQueue(Invoice $invoice): void
    {
        $problems = $this->rules->problems($invoice);
        $invoice->setProblems($problems);
        if ([] !== $problems) {
            $this->workflow->apply($invoice, 'fail_checks', ['reason' => implode(', ', array_unique(array_column($problems, 'code')))]);

            return;
        }
        $this->workflow->apply($invoice, 'pass_checks');
        // Same database, same transaction: the message exists only if the invoice does.
        $this->bus->dispatch(new SubmitInvoice($invoice->getId()));
    }

    private function findExisting(InvoiceInput $input): ?Receipt
    {
        $invoice = $this->manager()->getRepository(Invoice::class)->findOneBy([
            'supplierTaxId' => $input->supplier->taxId,
            'number' => $input->number,
        ]);
        if (null === $invoice) {
            return null;
        }
        if ($invoice->getFingerprint() !== $input->fingerprint()) {
            throw new DuplicateInvoice($invoice->getId());
        }

        return new Receipt($invoice, false);
    }

    private function manager(): EntityManagerInterface
    {
        $manager = $this->doctrine->getManager();
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
