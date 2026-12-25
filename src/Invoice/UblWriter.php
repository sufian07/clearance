<?php

declare(strict_types=1);

namespace App\Invoice;

use App\Entity\Invoice;

/**
 * Writes the invoice as UBL 2.1 XML, covering only the fields this project uses.
 * This is not a complete EN 16931 or Peppol document and must not be used as one.
 */
final class UblWriter
{
    private const string ROOT = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    private const string CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const string CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';

    public function write(Invoice $invoice): string
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->createElementNS(self::ROOT, 'Invoice');
        $doc->appendChild($root);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', self::CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', self::CBC);

        $this->text($root, 'ID', $invoice->getNumber());
        $this->text($root, 'IssueDate', $invoice->getIssueDate()->format('Y-m-d'));
        $this->text($root, 'InvoiceTypeCode', '380');
        $this->text($root, 'DocumentCurrencyCode', $invoice->getCurrency());
        $this->party($root, 'AccountingSupplierParty', $invoice->getSupplierName(), $invoice->getSupplierTaxId());
        $this->party($root, 'AccountingCustomerParty', $invoice->getCustomerName(), $invoice->getCustomerTaxId());

        $taxTotal = $this->group($root, 'TaxTotal');
        $this->amount($taxTotal, 'TaxAmount', $invoice->getTaxCents(), $invoice);
        foreach (TaxCalculator::groups($invoice) as $group) {
            $subtotal = $this->group($taxTotal, 'TaxSubtotal');
            $this->amount($subtotal, 'TaxableAmount', $group->netCents, $invoice);
            $this->amount($subtotal, 'TaxAmount', $group->taxCents, $invoice);
            $this->taxCategory($subtotal, 'TaxCategory', $group->rateBasisPoints, $group->exemptionReason);
        }

        $totals = $this->group($root, 'LegalMonetaryTotal');
        $this->amount($totals, 'LineExtensionAmount', $invoice->getNetCents(), $invoice);
        $this->amount($totals, 'TaxExclusiveAmount', $invoice->getNetCents(), $invoice);
        $this->amount($totals, 'TaxInclusiveAmount', $invoice->getGrossCents(), $invoice);
        $this->amount($totals, 'PayableAmount', $invoice->getGrossCents(), $invoice);

        foreach ($invoice->getLines() as $line) {
            $element = $this->group($root, 'InvoiceLine');
            $this->text($element, 'ID', (string) $line->position);
            $this->text($element, 'InvoicedQuantity', Decimal::format($line->quantityThousandths, 3))->setAttribute('unitCode', 'C62');
            $this->amount($element, 'LineExtensionAmount', $line->netCents(), $invoice);
            $item = $this->group($element, 'Item');
            $this->text($item, 'Name', $line->description);
            $this->taxCategory($item, 'ClassifiedTaxCategory', $line->taxRateBasisPoints, null);
            $this->amount($this->group($element, 'Price'), 'PriceAmount', $line->unitPriceCents, $invoice);
        }

        return (string) $doc->saveXML();
    }

    private function party(\DOMElement $root, string $role, string $name, string $taxId): void
    {
        $party = $this->group($this->group($root, $role), 'Party');
        $this->text($this->group($party, 'PartyName'), 'Name', $name);
        $scheme = $this->group($party, 'PartyTaxScheme');
        $this->text($scheme, 'CompanyID', $taxId);
        $this->text($this->group($scheme, 'TaxScheme'), 'ID', 'VAT');
    }

    private function taxCategory(\DOMElement $parent, string $name, int $rate, ?string $reason): void
    {
        $category = $this->group($parent, $name);
        $this->text($category, 'ID', 0 === $rate ? 'E' : 'S');
        $this->text($category, 'Percent', Decimal::format($rate, 2));
        if (null !== $reason) {
            $this->text($category, 'TaxExemptionReason', $reason);
        }
        $this->text($this->group($category, 'TaxScheme'), 'ID', 'VAT');
    }

    private function amount(\DOMElement $parent, string $name, int $cents, Invoice $invoice): void
    {
        $this->text($parent, $name, Decimal::format($cents, 2))->setAttribute('currencyID', $invoice->getCurrency());
    }

    private function group(\DOMElement $parent, string $name): \DOMElement
    {
        return $this->append($parent, self::CAC, 'cac:'.$name);
    }

    private function text(\DOMElement $parent, string $name, string $value): \DOMElement
    {
        $element = $this->append($parent, self::CBC, 'cbc:'.$name);
        // A text node escapes the value. Control characters are not allowed in XML at all.
        $element->append((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value));

        return $element;
    }

    private function append(\DOMElement $parent, string $namespace, string $name): \DOMElement
    {
        \assert(null !== $parent->ownerDocument);
        $element = $parent->ownerDocument->createElementNS($namespace, $name);
        \assert($element instanceof \DOMElement);
        $parent->appendChild($element);

        return $element;
    }
}
