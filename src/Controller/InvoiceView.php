<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Invoice;
use App\Entity\InvoiceLine;
use App\Entity\StatusChange;
use App\Entity\Submission;
use App\Invoice\Decimal;

/** The invoice as the API shows it. Written by hand, so a new column never leaks out. */
final class InvoiceView
{
    /** @return array<string, mixed> */
    public static function summary(Invoice $invoice): array
    {
        return [
            'id' => $invoice->getId()->toRfc4122(),
            'number' => $invoice->getNumber(),
            'status' => $invoice->getMarking(),
            'supplier' => ['name' => $invoice->getSupplierName(), 'taxId' => $invoice->getSupplierTaxId()],
            'customer' => ['name' => $invoice->getCustomerName(), 'taxId' => $invoice->getCustomerTaxId()],
            'issueDate' => $invoice->getIssueDate()->format('Y-m-d'),
            'currency' => $invoice->getCurrency(),
            'totals' => [
                'net' => Decimal::format($invoice->getNetCents(), 2),
                'tax' => Decimal::format($invoice->getTaxCents(), 2),
                'gross' => Decimal::format($invoice->getGrossCents(), 2),
            ],
            'createdAt' => $invoice->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    public static function full(Invoice $invoice): array
    {
        return self::summary($invoice) + [
            'problems' => $invoice->getProblems(),
            'lines' => array_map(static fn (InvoiceLine $line) => [
                'description' => $line->description,
                'quantity' => Decimal::format($line->quantityThousandths, 3),
                'unitPrice' => Decimal::format($line->unitPriceCents, 2),
                'taxRate' => Decimal::format($line->taxRateBasisPoints, 2),
                'exemptionReason' => $line->exemptionReason,
                'net' => Decimal::format($line->netCents(), 2),
            ], $invoice->getLines()),
            'submissions' => array_map(static fn (Submission $s) => [
                'id' => $s->id->toRfc4122(),
                'attempts' => $s->attempts,
                'outcome' => $s->outcome,
                'reference' => $s->reference,
                'detail' => $s->detail,
                'nextCheckAt' => $s->nextCheckAt?->format(\DATE_ATOM),
            ], $invoice->getSubmissions()),
            'history' => array_map(static fn (StatusChange $change) => [
                'from' => $change->fromStatus,
                'to' => $change->toStatus,
                'reason' => $change->reason,
                'at' => $change->at->format(\DATE_ATOM),
            ], $invoice->getHistory()),
        ];
    }
}
