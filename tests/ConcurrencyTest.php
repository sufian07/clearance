<?php

declare(strict_types=1);

namespace App\Tests;

use App\Invoice\InvoiceDesk;
use App\Tests\Support\Samples;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\After;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

/** Real processes with their own connections, because one process cannot race itself. */
#[SkipDatabaseRollback]
final class ConcurrencyTest extends KernelTestCase
{
    private const int WORKERS = 6;

    #[After]
    public function clean(): void
    {
        $db = self::getContainer()->get(Connection::class);
        $db->executeStatement('TRUNCATE invoice, invoice_line, submission, status_change, messenger_messages');
    }

    public function testOnlyOneWorkerClaimsAnInvoice(): void
    {
        $invoice = self::getContainer()->get(InvoiceDesk::class)->receive(Samples::input())->invoice;

        self::assertSame(['claimed' => 1, 'skipped' => self::WORKERS - 1], $this->race('claim', $invoice->getId()->toRfc4122()));
    }

    public function testTheSameInvoiceArrivingManyTimesAtOnceIsStoredOnce(): void
    {
        self::assertSame(['created' => 1, 'repeat' => self::WORKERS - 1], $this->race('receive', 'INV-RACE'));
    }

    /** @return array<string, int> */
    private function race(string $action, string $argument): array
    {
        $start = (string) (microtime(true) + 2);
        $processes = [];
        for ($i = 0; $i < self::WORKERS; ++$i) {
            $process = new Process([\PHP_BINARY, __DIR__.'/Support/racer.php', $action, $argument, $start]);
            $process->start();
            $processes[] = $process;
        }
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            self::assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
            $results[] = trim($process->getOutput());
        }
        $counts = array_count_values($results);
        ksort($counts);

        return $counts;
    }
}
