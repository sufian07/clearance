<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Invoice\LineInput;
use App\Invoice\UblWriter;
use App\Tests\Support\Samples;
use PHPUnit\Framework\TestCase;

final class UblWriterTest extends TestCase
{
    public function testWritesTheInvoice(): void
    {
        $invoice = Samples::invoice(Samples::input(lines: [new LineInput("Tea & <biscuits>\x07", '1.5', '10', '20')]));
        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML(new UblWriter()->write($invoice)));
        $xpath = new \DOMXPath($doc);

        self::assertSame('Invoice', $doc->documentElement?->localName);
        self::assertSame('INV-1', $xpath->evaluate('string(/*/cbc:ID)'));
        self::assertSame('Supplier & Sons', $xpath->evaluate('string(//cac:AccountingSupplierParty//cbc:Name)'));
        self::assertSame('120.00', $xpath->evaluate('string(//cbc:PayableAmount)'));
        self::assertSame('EUR', $xpath->evaluate('string(//cbc:PayableAmount/@currencyID)'));
        self::assertSame('1.500', $xpath->evaluate('string(//cbc:InvoicedQuantity)'));
        self::assertSame('Tea & <biscuits>', $xpath->evaluate('string(//cac:Item/cbc:Name)'));
    }
}
