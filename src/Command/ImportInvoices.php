<?php

declare(strict_types=1);

namespace App\Command;

use App\Invoice\CsvInvoices;
use App\Invoice\DuplicateInvoice;
use App\Invoice\InvoiceDesk;
use App\Invoice\InvoiceStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Safe to run twice: invoices already imported are counted as unchanged. */
#[AsCommand('app:import-invoices', 'Imports invoices from a CSV file with one row per invoice line')]
final readonly class ImportInvoices
{
    public function __construct(
        private CsvInvoices $csv,
        private InvoiceDesk $desk,
        private EntityManagerInterface $em,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Path to the CSV file')] string $file): int
    {
        $counts = ['queued for filing' => 0, 'stored with problems' => 0, 'unchanged' => 0, 'refused' => 0];

        try {
            foreach ($this->csv->read($file) as $row => $result) {
                if (\is_string($result)) {
                    ++$counts['refused'];
                    $io->writeln(\sprintf('<error>Row %d: %s</error>', $row, $result));
                    continue;
                }
                try {
                    $receipt = $this->desk->receive($result);
                    ++$counts[match (true) {
                        !$receipt->created => 'unchanged',
                        InvoiceStatus::Invalid === $receipt->invoice->getStatus() => 'stored with problems',
                        default => 'queued for filing',
                    }];
                } catch (DuplicateInvoice $e) {
                    ++$counts['refused'];
                    $io->writeln(\sprintf('<error>Row %d: %s</error>', $row, $e->getMessage()));
                }
                $this->em->clear(); // Keeps memory flat however long the file is.
            }
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        $io->table(['Result', 'Invoices'], array_map(null, array_keys($counts), array_values($counts)));

        return $counts['refused'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
