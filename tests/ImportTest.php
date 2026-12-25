<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Invoice;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportTest extends DatabaseTestCase
{
    private const string HEADER = "number,issue_date,currency,supplier_name,supplier_tax_id,customer_name,customer_tax_id,net_total,tax_total,gross_total,description,quantity,unit_price,tax_rate,exemption_reason\n";
    private const string GOOD = "INV-1,2027-01-10,EUR,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,110.00,20.00,130.00,Work,2,50.00,20,\n"
        ."INV-1,2027-01-10,EUR,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,110.00,20.00,130.00,Book,1,10.00,0,Exempt book\n";

    public function testImportsAndCanBeRunAgain(): void
    {
        $tester = $this->import(self::HEADER.self::GOOD);
        $tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/queued for filing\s+1/', $tester->getDisplay());
        self::assertCount(2, $this->em()->getRepository(Invoice::class)->findAll()[0]->getLines());

        self::assertMatchesRegularExpression('/unchanged\s+1/', $this->import(self::HEADER.self::GOOD)->getDisplay());
        self::assertSame(1, $this->em()->getRepository(Invoice::class)->count());
    }

    public function testOneBadInvoiceDoesNotStopTheRest(): void
    {
        $tester = $this->import(self::HEADER
            ."INV-0,2027-01-10,EUR,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,1.999,0,1,Work,1,1,0,Exempt\n"
            ."too,short\n"
            .self::GOOD
            ."INV-2,2027-01-10,EUR,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,1,1,2,Work,1,1,20,\n");

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Row 2: totals.net:', $tester->getDisplay());
        self::assertStringContainsString('Row 3: This row has the wrong number of columns.', $tester->getDisplay());
        self::assertMatchesRegularExpression('/queued for filing\s+1/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/stored with problems\s+1/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/refused\s+2/', $tester->getDisplay());
    }

    public function testRowsOfOneInvoiceMustAgree(): void
    {
        $tester = $this->import(self::HEADER.str_replace('EUR,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,110.00,20.00,130.00,Book', 'USD,Supplier,SUPPLIER-1,Customer,TEST-ACCEPT,110.00,20.00,130.00,Book', self::GOOD));
        self::assertStringContainsString('different values for currency', $tester->getDisplay());
    }

    public function testExplainsMissingColumns(): void
    {
        $tester = $this->import("number,currency\nINV-1,EUR\n");
        self::assertSame(2, $tester->getStatusCode());
        self::assertStringContainsString('Missing columns: issue_date', $tester->getDisplay());
    }

    private function import(string $csv): CommandTester
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $csv);
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find('app:import-invoices'));
        $tester->execute(['file' => $path]);
        unlink($path);

        return $tester;
    }
}
