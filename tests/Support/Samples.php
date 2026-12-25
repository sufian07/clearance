<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Invoice;
use App\Invoice\InvoiceInput;
use App\Invoice\LineInput;
use App\Invoice\PartyInput;
use App\Invoice\TotalsInput;

final class Samples
{
    /**
     * A correct invoice: 2 x 50.00 at 20%.
     *
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function payload(array $changes = []): array
    {
        return array_replace([
            'number' => 'INV-1',
            'issueDate' => '2027-01-10',
            'currency' => 'EUR',
            'supplier' => ['name' => 'Supplier & Sons', 'taxId' => 'SUPPLIER-1'],
            'customer' => ['name' => 'Customer', 'taxId' => 'TEST-ACCEPT'],
            'lines' => [['description' => 'Work', 'quantity' => '2', 'unitPrice' => '50.00', 'taxRate' => '20']],
            'totals' => ['net' => '100.00', 'tax' => '20.00', 'gross' => '120.00'],
        ], $changes);
    }

    /** @param list<LineInput>|null $lines */
    public static function input(
        string $number = 'INV-1',
        string $customer = 'TEST-ACCEPT',
        ?array $lines = null,
        string $net = '100.00',
        string $tax = '20.00',
        string $gross = '120.00',
        string $date = '2027-01-10',
    ): InvoiceInput {
        return new InvoiceInput(
            $number,
            $date,
            'EUR',
            new PartyInput('Supplier & Sons', 'SUPPLIER-1'),
            new PartyInput('Customer', $customer),
            $lines ?? [new LineInput('Work', '2', '50.00', '20')],
            new TotalsInput($net, $tax, $gross),
        );
    }

    public static function invoice(InvoiceInput $input): Invoice
    {
        return new Invoice($input, new \DateTimeImmutable('2027-01-10 12:00:00'));
    }
}
