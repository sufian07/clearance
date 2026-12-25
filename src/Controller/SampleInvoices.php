<?php

declare(strict_types=1);

namespace App\Controller;

use App\FakeAuthority\Scenario;
use App\Invoice\InvoiceInput;
use App\Invoice\LineInput;
use App\Invoice\PartyInput;
use App\Invoice\TotalsInput;
use Psr\Clock\ClockInterface;

/** Made-up invoices for the demo buttons. */
final readonly class SampleInvoices
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function make(Scenario $scenario): InvoiceInput
    {
        return new InvoiceInput(
            number: 'DEMO-'.strtoupper(bin2hex(random_bytes(4))),
            issueDate: $this->clock->now()->format('Y-m-d'),
            currency: 'EUR',
            supplier: new PartyInput('Example Supplies', 'EXAMPLE-SUPPLIER'),
            customer: new PartyInput('Example Customer', $scenario->value),
            lines: [
                new LineInput('Site visit, hours', '2.5', '80.00', '20'),
                new LineInput('Replacement parts', '3', '19.99', '20'),
                new LineInput('Training booklet', '1', '12.00', '0', 'Exempt educational material'),
            ],
            totals: new TotalsInput('271.97', '51.99', '323.96'),
        );
    }
}
