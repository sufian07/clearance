<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;
use Psr\Clock\ClockInterface;

/** Checks what an invoice means. An invoice with problems is kept, so it can be corrected. */
final readonly class InvoiceRules
{
    public function __construct(private ClockInterface $clock)
    {
    }

    /** @return list<array{code: string, message: string}> */
    public function problems(Invoice $invoice): array
    {
        $groups = TaxCalculator::groups($invoice);
        $net = array_sum(array_map(static fn (TaxGroup $g) => $g->netCents, $groups));
        $tax = array_sum(array_map(static fn (TaxGroup $g) => $g->taxCents, $groups));
        $problems = [];
        $add = static function (string $code, string $message) use (&$problems): void {
            $problems[] = ['code' => $code, 'message' => $message];
        };

        if ($invoice->getNetCents() !== $net) {
            $add('net_total', \sprintf('The lines add up to %s, but the net total is %s.', Decimal::format($net, 2), Decimal::format($invoice->getNetCents(), 2)));
        }
        if ($invoice->getTaxCents() !== $tax) {
            $add('tax_total', \sprintf('The tax on the lines is %s, but the tax total is %s.', Decimal::format($tax, 2), Decimal::format($invoice->getTaxCents(), 2)));
        }
        if ($invoice->getGrossCents() !== $invoice->getNetCents() + $invoice->getTaxCents()) {
            $add('gross_total', 'The gross total is not the net total plus the tax total.');
        }
        if (0 === $invoice->getGrossCents()) {
            $add('nothing_to_pay', 'The gross total is zero.');
        }
        // Compared as dates in UTC+14, where a new day starts first, so an invoice
        // dated "today" is never refused because of the time zone it came from.
        $latest = $this->clock->now()->setTimezone(new \DateTimeZone('+14:00'))->format('Y-m-d');
        if ($invoice->getIssueDate()->format('Y-m-d') > $latest) {
            $add('future_date', 'The issue date is in the future.');
        }
        if ($invoice->getSupplierTaxId() === $invoice->getCustomerTaxId()) {
            $add('same_party', 'The supplier and the customer have the same tax ID.');
        }
        foreach ($invoice->getLines() as $line) {
            if (0 === $line->taxRateBasisPoints && null === $line->exemptionReason) {
                $add('exemption_reason', \sprintf('Line %d has no tax, so it needs an exemption reason.', $line->position));
            }
            if (0 !== $line->taxRateBasisPoints && null !== $line->exemptionReason) {
                $add('unexpected_exemption', \sprintf('Line %d is taxed, so it cannot have an exemption reason.', $line->position));
            }
        }

        return $problems;
    }
}
