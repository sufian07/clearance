<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\FakeFiling;
use App\Entity\Invoice;
use App\Filing\DueChecks;
use App\Filing\InvoiceFiler;
use App\Invoice\InvoiceDesk;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Samples;

final class FilingTest extends DatabaseTestCase
{
    public function testAccepted(): void
    {
        $invoice = $this->receive('TEST-ACCEPT');
        $this->work();

        self::assertSame('accepted', $invoice->getMarking());
        self::assertStringStartsWith('FAKE-', (string) $invoice->getSubmissions()[0]->reference);
        self::assertSame(['PUT'], $this->authority->calls);
        self::assertSame(0, $this->runDueChecks('+1 day'));
    }

    public function testRejectedThenCorrected(): void
    {
        $invoice = $this->receive('TEST-REJECT');
        $this->work();
        self::assertSame('rejected', $invoice->getMarking());
        self::assertSame('The customer tax ID is not registered.', $invoice->getSubmissions()[0]->detail);

        $this->service(InvoiceDesk::class)->correct($invoice->getId(), Samples::input());
        $this->work();

        self::assertSame('accepted', $invoice->getMarking());
        self::assertCount(2, $invoice->getSubmissions(), 'A corrected invoice is a new filing with a new key.');
    }

    /** The most important test here: the authority has it, but we never heard back. */
    public function testATimeoutNeverFilesTwice(): void
    {
        $invoice = $this->receive('TEST-SLOW');
        $this->work();
        self::assertSame('unknown', $invoice->getMarking());
        self::assertSame(0, $this->work(), 'Nothing may be sent again on a guess.');

        self::assertSame(1, $this->runDueChecks('+10 seconds'));

        self::assertSame('accepted', $invoice->getMarking());
        self::assertSame(['PUT', 'GET'], $this->authority->calls);
        self::assertSame(1, $this->em()->getRepository(FakeFiling::class)->count());
    }

    public function testAnInvoiceThatNeverArrivedIsSentAgainWithTheSameKey(): void
    {
        $invoice = $this->receive('TEST-LOST');
        $this->work();
        self::assertSame('unknown', $invoice->getMarking());

        $this->runDueChecks('+10 seconds');
        self::assertSame('ready', $invoice->getMarking());
        $this->work();

        self::assertSame('accepted', $invoice->getMarking());
        self::assertSame(['PUT', 'GET', 'PUT'], $this->authority->calls);
        self::assertCount(1, $invoice->getSubmissions());
        self::assertSame(2, $invoice->getSubmissions()[0]->attempts);
    }

    public function testADecisionThatComesLater(): void
    {
        $invoice = $this->receive('TEST-PENDING');
        $this->work();
        self::assertSame('submitted', $invoice->getMarking());

        $this->runDueChecks('+10 seconds');
        self::assertSame(['received', 'ready', 'submitted'], array_column($invoice->getHistory(), 'toStatus'));
        $this->runDueChecks('+20 seconds');
        self::assertSame('accepted', $invoice->getMarking());
    }

    public function testAWorkerThatDiesMidCallIsRecovered(): void
    {
        $invoice = $this->receive('TEST-ACCEPT');
        // The worker claims the invoice, then dies before calling the authority.
        self::assertNotNull($this->service(InvoiceFiler::class)->claim($invoice->getId()));
        self::assertSame(1, $this->work());
        self::assertSame([], $this->authority->calls, 'The redelivered message must not send it.');
        self::assertSame(0, $this->runDueChecks('+29 seconds'));

        $this->runDueChecks('+1 second');
        self::assertSame('ready', $invoice->getMarking());
        $this->work();
        self::assertSame('accepted', $invoice->getMarking());
    }

    public function testADeadWorkerWhoseCallArrivedIsRecovered(): void
    {
        $invoice = $this->receive('TEST-ACCEPT');
        $this->authority->beforeAnswer = static fn () => throw new \RuntimeException('Power cut');
        try {
            $this->work();
            self::fail('The worker should have died.');
        } catch (\Throwable $e) {
            self::assertStringContainsString('Power cut', $e->getMessage());
        }
        $this->authority->beforeAnswer = null;
        self::assertSame('submitted', $invoice->getMarking());

        $this->runDueChecks('+30 seconds');
        self::assertSame('accepted', $invoice->getMarking());
        self::assertSame(1, $this->em()->getRepository(FakeFiling::class)->count());
    }

    public function testStopsSendingAfterFiveAttempts(): void
    {
        $invoice = $this->receive('TEST-LOST');
        // The authority loses it every time.
        $lose = function (): void {
            foreach ($this->em()->getRepository(FakeFiling::class)->findAll() as $filing) {
                $filing->status = FakeFiling::LOST;
            }
            $this->em()->flush();
            $this->clock->sleep(4);
        };
        for ($i = 0; $i < 12; ++$i) {
            $this->authority->beforeAnswer = $lose;
            $this->work();
            $this->authority->beforeAnswer = null;
            $this->clock->modify('+1 hour');
            $this->service(InvoiceFiler::class)->check($invoice->getSubmissions()[0]->id);
        }

        self::assertSame('unknown', $invoice->getMarking());
        self::assertSame(5, $invoice->getSubmissions()[0]->attempts);
        self::assertStringContainsString('Someone needs to look', (string) $invoice->getSubmissions()[0]->detail);
    }

    public function testADuplicateMessageDoesNothing(): void
    {
        $invoice = $this->receive('TEST-ACCEPT');
        $this->work();
        $this->service(InvoiceFiler::class)->file($invoice->getId());

        self::assertSame(['PUT'], $this->authority->calls);
    }

    public function testChecksSlowDown(): void
    {
        $invoice = $this->receive('TEST-SLOW');
        $this->authority->beforeAnswer = fn () => $this->clock->sleep(4); // Never answers in time.
        $this->work();
        $waits = [];
        for ($i = 0; $i < 4; ++$i) {
            $next = $invoice->getSubmissions()[0]->nextCheckAt;
            self::assertNotNull($next);
            $waits[] = $next->getTimestamp() - $this->clock->now()->getTimestamp();
            $this->clock->modify('@'.$next->getTimestamp());
            $this->service(DueChecks::class)();
            $this->work();
        }

        self::assertSame([10, 20, 40, 80], $waits);
    }

    public function testTheInvoiceAndItsMessageAreSavedTogether(): void
    {
        $this->em()->beginTransaction();
        $this->receive('TEST-ACCEPT');
        $this->em()->rollback();

        self::assertSame(0, $this->work(), 'No invoice was saved, so there must be no message about it.');
    }

    private function receive(string $customer): Invoice
    {
        return $this->service(InvoiceDesk::class)->receive(Samples::input(customer: $customer))->invoice;
    }

    private function runDueChecks(string $after): int
    {
        $this->clock->modify($after);
        $queued = $this->service(DueChecks::class)();
        $this->work();

        return $queued;
    }
}
