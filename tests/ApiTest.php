<?php

declare(strict_types=1);

namespace App\Tests;

use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class ApiTest extends DatabaseTestCase
{
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['wrong'])]
    public function testNeedsTheToken(?string $token): void
    {
        self::assertSame(401, $this->api('GET', '/v1/invoices', token: $token)->getStatusCode());
        self::assertSame(401, $this->api('POST', '/v1/invoices', Samples::payload(), $token)->getStatusCode());
    }

    public function testStoresAndQueuesACorrectInvoice(): void
    {
        $response = $this->api('POST', '/v1/invoices', Samples::payload());
        $invoice = $this->json($response);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('ready', $invoice['status']);
        self::assertSame(['received', 'ready'], array_column($invoice['history'], 'to'));
        self::assertSame($invoice, $this->json($this->api('GET', (string) $response->headers->get('Location'))));
        self::assertSame(1, $this->work());
    }

    public function testTheSameRequestTwiceStoresOneInvoice(): void
    {
        $first = $this->json($this->api('POST', '/v1/invoices', Samples::payload()));
        $repeat = $this->api('POST', '/v1/invoices', Samples::payload());

        self::assertSame(200, $repeat->getStatusCode());
        self::assertSame($first['id'], $this->json($repeat)['id']);
        self::assertSame(1, $this->work());
    }

    public function testTheSameNumberWithDifferentContentIsRefused(): void
    {
        $first = $this->json($this->api('POST', '/v1/invoices', Samples::payload()));
        $other = $this->api('POST', '/v1/invoices', Samples::payload(['currency' => 'USD']));

        self::assertSame(409, $other->getStatusCode());
        self::assertSame($first['id'], $this->json($other)['existingId']);
    }

    public function testAnotherSupplierMayUseTheSameNumber(): void
    {
        $this->api('POST', '/v1/invoices', Samples::payload());
        $other = $this->api('POST', '/v1/invoices', Samples::payload(['supplier' => ['name' => 'Other', 'taxId' => 'SUPPLIER-2']]));

        self::assertSame(201, $other->getStatusCode());
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('badShapes')]
    public function testRefusesABadShapeWithoutStoringIt(array $changes, string $field): void
    {
        $response = $this->api('POST', '/v1/invoices', Samples::payload($changes));

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertContains($field, array_column($this->json($response)['violations'], 'propertyPath'));
        self::assertSame([], $this->json($this->api('GET', '/v1/invoices'))['data']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badShapes(): iterable
    {
        $line = ['description' => 'Work', 'quantity' => '2', 'unitPrice' => '50.00', 'taxRate' => '20'];
        yield 'money as a JSON number' => [['totals' => ['net' => 100.0, 'tax' => '20', 'gross' => '120']], 'totals.net'];
        yield 'impossible date' => [['issueDate' => '2027-02-30'], 'issueDate'];
        yield 'currency without cents' => [['currency' => 'JPY'], 'currency'];
        yield 'no lines' => [['lines' => []], 'lines'];
        yield 'nothing bought' => [['lines' => [['quantity' => '0'] + $line]], 'lines[0].quantity'];
        yield 'too precise' => [['lines' => [['unitPrice' => '1.999'] + $line]], 'lines[0].unitPrice'];
        yield 'negative price' => [['lines' => [['unitPrice' => '-1'] + $line]], 'lines[0].unitPrice'];
        yield 'tax above 100' => [['lines' => [['taxRate' => '100.01'] + $line]], 'lines[0].taxRate'];
        yield 'blank name' => [['customer' => ['name' => ' ', 'taxId' => 'CUST-1']], 'customer.name'];
    }

    public function testKeepsAnInvoiceWithProblemsSoItCanBeCorrected(): void
    {
        $wrong = Samples::payload(['totals' => ['net' => '100.00', 'tax' => '19.00', 'gross' => '119.00']]);
        $response = $this->api('POST', '/v1/invoices', $wrong);
        $invoice = $this->json($response);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('invalid', $invoice['status']);
        self::assertSame(['tax_total'], array_column($invoice['problems'], 'code'));
        self::assertSame(0, $this->work());

        $fixed = $this->json($this->api('PUT', '/v1/invoices/'.$invoice['id'], Samples::payload()));
        self::assertSame('ready', $fixed['status']);
        self::assertSame([], $fixed['problems']);
        self::assertCount(1, $fixed['lines']);
        self::assertSame(1, $this->work());
    }

    public function testAFiledInvoiceCannotBeChanged(): void
    {
        $invoice = $this->json($this->api('POST', '/v1/invoices', Samples::payload()));
        self::assertSame(409, $this->api('PUT', '/v1/invoices/'.$invoice['id'], Samples::payload(['currency' => 'USD']))->getStatusCode());
    }

    public function testACorrectionCannotChangeTheNumber(): void
    {
        $invoice = $this->json($this->api('POST', '/v1/invoices', Samples::payload(['totals' => ['net' => '1', 'tax' => '1', 'gross' => '2']])));
        self::assertSame(409, $this->api('PUT', '/v1/invoices/'.$invoice['id'], Samples::payload(['number' => 'INV-2']))->getStatusCode());
    }

    public function testListsNewestFirstInPages(): void
    {
        for ($i = 1; $i <= 51; ++$i) {
            $this->api('POST', '/v1/invoices', Samples::payload(['number' => 'INV-'.$i]));
        }
        $first = $this->json($this->api('GET', '/v1/invoices?status=ready'));
        $second = $this->json($this->api('GET', '/v1/invoices?before='.$first['nextBefore']));

        self::assertCount(50, $first['data']);
        self::assertSame('INV-51', $first['data'][0]['number']);
        self::assertSame(['INV-1'], array_column($second['data'], 'number'));
        self::assertNull($second['nextBefore']);
        self::assertSame([], $this->json($this->api('GET', '/v1/invoices?status=accepted'))['data']);
    }

    public function testGivesTheXml(): void
    {
        $invoice = $this->json($this->api('POST', '/v1/invoices', Samples::payload()));
        $response = $this->api('GET', '/v1/invoices/'.$invoice['id'].'/ubl');

        self::assertSame('application/xml', $response->headers->get('Content-Type'));
        self::assertStringContainsString('Supplier &amp; Sons', (string) $response->getContent());
    }
}
