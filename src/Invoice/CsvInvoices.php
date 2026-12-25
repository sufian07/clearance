<?php

declare(strict_types=1);

namespace App\Invoice;

use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Reads one row per invoice line. Rows of the same invoice must follow each other,
 * so the file can be read as a stream and never has to fit in memory.
 */
final readonly class CsvInvoices
{
    private const array INVOICE = [
        'number', 'issue_date', 'currency', 'supplier_name', 'supplier_tax_id', 'customer_name',
        'customer_tax_id', 'net_total', 'tax_total', 'gross_total',
    ];
    private const array LINE = ['description', 'quantity', 'unit_price', 'tax_rate', 'exemption_reason'];

    public function __construct(private ValidatorInterface $validator)
    {
    }

    /**
     * Gives each invoice, or a message if it cannot be read, keyed by its first row.
     *
     * @return \Generator<int, InvoiceInput|string>
     */
    public function read(string $path): \Generator
    {
        $file = is_file($path) ? fopen($path, 'r') : false;
        if (false === $file) {
            throw new \InvalidArgumentException(\sprintf('Cannot read "%s".', $path));
        }

        try {
            $header = fgetcsv($file, escape: '');
            $header = \is_array($header) ? array_map(static fn (?string $h) => trim((string) $h, " \u{FEFF}"), $header) : [];
            $missing = array_diff([...self::INVOICE, ...self::LINE], $header);
            if ([] !== $missing) {
                throw new \InvalidArgumentException('Missing columns: '.implode(', ', $missing).'.');
            }

            $rows = [];
            $first = 2;
            for ($number = 2; false !== $cells = fgetcsv($file, escape: ''); ++$number) {
                if ([null] === $cells) {
                    continue; // A blank line.
                }
                if (\count($cells) !== \count($header)) {
                    if ([] !== $rows) {
                        yield $first => $this->build($rows);
                        $rows = [];
                    }
                    yield $number => 'This row has the wrong number of columns.';
                    continue;
                }
                $row = array_map(static fn (?string $cell) => trim((string) $cell), array_combine($header, $cells));
                if ([] !== $rows && !$this->sameInvoice($rows[0], $row)) {
                    yield $first => $this->build($rows);
                    $rows = [];
                }
                if ([] === $rows) {
                    $first = $number;
                }
                $rows[] = $row;
            }
            if ([] !== $rows) {
                yield $first => $this->build($rows);
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @param array<string, string> $a
     * @param array<string, string> $b
     */
    private function sameInvoice(array $a, array $b): bool
    {
        return $a['number'] === $b['number'] && $a['supplier_tax_id'] === $b['supplier_tax_id'];
    }

    /** @param non-empty-list<array<string, string>> $rows */
    private function build(array $rows): InvoiceInput|string
    {
        $head = $rows[0];
        foreach ($rows as $row) {
            foreach (self::INVOICE as $column) {
                if ($row[$column] !== $head[$column]) {
                    return \sprintf('Invoice %s has different values for %s.', $head['number'], $column);
                }
            }
        }

        $input = new InvoiceInput(
            $head['number'],
            $head['issue_date'],
            $head['currency'],
            new PartyInput($head['supplier_name'], $head['supplier_tax_id']),
            new PartyInput($head['customer_name'], $head['customer_tax_id']),
            array_map(static fn (array $row) => new LineInput(
                $row['description'],
                $row['quantity'],
                $row['unit_price'],
                $row['tax_rate'],
                '' === $row['exemption_reason'] ? null : $row['exemption_reason'],
            ), $rows),
            new TotalsInput($head['net_total'], $head['tax_total'], $head['gross_total']),
        );

        $messages = [];
        foreach ($this->validator->validate($input) as $violation) {
            $messages[] = $violation->getPropertyPath().': '.$violation->getMessage();
        }

        return [] === $messages ? $input : implode(' ', $messages);
    }
}
