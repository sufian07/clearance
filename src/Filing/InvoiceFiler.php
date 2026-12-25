<?php

declare(strict_types=1);

namespace App\Filing;

use App\Entity\Invoice;
use App\Entity\Submission;
use App\Invoice\UblWriter;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Files an invoice at most once.
 *
 * Each filing has three steps: claim it in the database, call the authority, record
 * the answer. The call happens outside any transaction, so a slow authority never
 * holds a database lock. A crash at any point leaves a row that says "sent, answer
 * not known", and the next status check settles it.
 */
final readonly class InvoiceFiler
{
    /** Longer than a call can take, so a check never races a call still running. */
    public const int SECONDS_BEFORE_FIRST_CHECK = 30;
    public const int MAX_ATTEMPTS = 5;

    public function __construct(
        private EntityManagerInterface $em,
        private AuthorityClient $authority,
        private UblWriter $ubl,
        #[Target('invoice')]
        private WorkflowInterface $workflow,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    ) {
    }

    public function file(Uuid $invoiceId): void
    {
        $submission = $this->claim($invoiceId);
        if (null === $submission) {
            return;
        }
        $answer = $this->authority->file($submission->id, $this->ubl->write($submission->getInvoice()));
        $this->record($submission->id, $submission->attempts, $answer);
    }

    public function check(Uuid $submissionId): void
    {
        $submission = $this->em->find(Submission::class, $submissionId);
        if (null === $submission || !$submission->isOpen() || 0 === $submission->attempts) {
            return;
        }
        $attempt = $submission->attempts;
        $this->record($submissionId, $attempt, $this->authority->status($submissionId));
    }

    /**
     * Only one worker can win this: the row lock makes the others wait, and by then
     * the invoice is no longer ready. Returns null for the losers.
     */
    public function claim(Uuid $invoiceId): ?Submission
    {
        return $this->em->wrapInTransaction(function () use ($invoiceId): ?Submission {
            $invoice = $this->em->find(Invoice::class, $invoiceId, LockMode::PESSIMISTIC_WRITE);
            if (null === $invoice || !$this->workflow->can($invoice, 'send')) {
                return null;
            }
            $now = $this->clock->now();
            $submission = $invoice->openSubmission() ?? $invoice->startSubmission($now);
            $submission->sent($now->modify(\sprintf('+%d seconds', self::SECONDS_BEFORE_FIRST_CHECK)));
            $this->workflow->apply($invoice, 'send', ['reason' => \sprintf('Attempt %d', $submission->attempts)]);

            return $submission;
        });
    }

    private function record(Uuid $submissionId, int $attempt, Answer $answer): void
    {
        $this->em->wrapInTransaction(function () use ($submissionId, $attempt, $answer): void {
            $submission = $this->em->find(Submission::class, $submissionId);
            \assert(null !== $submission);
            $invoice = $submission->getInvoice();
            // Always lock the invoice first, as claim() does, so two workers cannot deadlock.
            $this->em->lock($invoice, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($invoice);
            $this->em->refresh($submission);
            if (!$submission->isOpen() || !\in_array($invoice->getMarking(), ['submitted', 'unknown'], true)) {
                return; // Another worker already recorded an answer.
            }
            if ($submission->attempts !== $attempt && AnswerKind::NotFound === $answer->kind) {
                return; // It was sent again since we asked, so "not found" is out of date.
            }

            match ($answer->kind) {
                AnswerKind::Accepted => $this->accept($invoice, $submission, $answer),
                AnswerKind::Rejected => $this->reject($invoice, $submission, $answer),
                AnswerKind::Pending => $this->wait($submission),
                AnswerKind::NotFound => $this->sendAgain($invoice, $submission),
                AnswerKind::Unclear => $this->loseContact($invoice, $submission, $answer->detail),
            };
        });
    }

    private function accept(Invoice $invoice, Submission $submission, Answer $answer): void
    {
        $submission->close('accepted', $answer->reference, null);
        $this->workflow->apply($invoice, 'accept', ['reason' => $answer->reference]);
    }

    private function reject(Invoice $invoice, Submission $submission, Answer $answer): void
    {
        $submission->close('rejected', $answer->reference, $answer->detail);
        $this->workflow->apply($invoice, 'reject', ['reason' => $answer->detail]);
    }

    private function wait(Submission $submission): void
    {
        $submission->acknowledge();
        $submission->checkLater($this->nextCheck($submission), 'The authority has it and is still deciding.');
    }

    private function sendAgain(Invoice $invoice, Submission $submission): void
    {
        if ($submission->acknowledged) {
            $this->loseContact($invoice, $submission, 'The authority confirmed this filing before, but now says it has no record of it.');

            return;
        }
        if ($submission->attempts >= self::MAX_ATTEMPTS) {
            $this->loseContact($invoice, $submission, \sprintf('Sent %d times and never arrived. Someone needs to look at this.', $submission->attempts));

            return;
        }
        $submission->neverArrived();
        $this->workflow->apply($invoice, 'requeue', ['reason' => 'The authority never received it']);
        $this->bus->dispatch(new SubmitInvoice($invoice->getId()));
    }

    private function loseContact(Invoice $invoice, Submission $submission, ?string $detail): void
    {
        $submission->checkLater($this->nextCheck($submission), $detail);
        if ($this->workflow->can($invoice, 'lose_contact')) {
            $this->workflow->apply($invoice, 'lose_contact', ['reason' => $detail]);
        }
    }

    /** 10 seconds, then 20, 40 and so on, up to an hour. */
    private function nextCheck(Submission $submission): \DateTimeImmutable
    {
        $seconds = min(3600, 10 * 2 ** min($submission->checks, 9));

        return $this->clock->now()->modify(\sprintf('+%d seconds', $seconds));
    }
}
