<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Invoice\InvoiceInput;
use App\Invoice\InvoiceRules;
use App\Invoice\LineInput;
use App\Invoice\TaxCalculator;
use App\Tests\Support\Samples;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class InvoiceRulesTest extends TestCase
{
    public function testAcceptsACorrectInvoice(): void
    {
        self::assertSame([], $this->codes(Samples::input()));
    }

    /** @param list<string> $expected */
    #[DataProvider('mistakes')]
    public function testFindsMistakes(InvoiceInput $input, array $expected): void
    {
        self::assertSame($expected, $this->codes($input));
    }

    /** @return iterable<string, array{InvoiceInput, list<string>}> */
    public static function mistakes(): iterable
    {
        yield 'net total' => [Samples::input(net: '100.01', gross: '120.01'), ['net_total']];
        yield 'tax total' => [Samples::input(tax: '19.99', gross: '119.99'), ['tax_total']];
        yield 'gross total' => [Samples::input(gross: '120.01'), ['gross_total']];
        yield 'tomorrow everywhere' => [Samples::input(date: '2027-01-12'), ['future_date']];
        yield 'same party' => [Samples::input(customer: 'SUPPLIER-1'), ['same_party']];
        yield 'no exemption reason' => [
            Samples::input(lines: [new LineInput('Book', '1', '100', '0', ' ')], tax: '0', gross: '100'),
            ['exemption_reason'],
        ];
        yield 'reason on a taxed line' => [
            Samples::input(lines: [new LineInput('Work', '2', '50', '20', 'Exempt')]),
            ['unexpected_exemption'],
        ];
        yield 'nothing to pay' => [
            Samples::input(lines: [new LineInput('Gift', '1', '0', '20')], net: '0', tax: '0', gross: '0'),
            ['nothing_to_pay'],
        ];
        yield 'every problem at once' => [Samples::input(net: '1', tax: '2', gross: '4'), ['net_total', 'tax_total', 'gross_total']];
    }

    /** At 12:00 UTC on the 10th it is already the 11th in Kiribati. */
    public function testAllowsTodayInEveryTimeZone(): void
    {
        self::assertSame([], $this->codes(Samples::input(date: '2027-01-11')));
    }

    public function testRoundsTaxPerRateAndNotPerLine(): void
    {
        $line = new LineInput('Sweet', '1', '0.33', '20');
        self::assertSame([], $this->codes(Samples::input(lines: [$line, $line, $line], net: '0.99', tax: '0.20', gross: '1.19')));
    }

    public function testKeepsRatesApart(): void
    {
        $invoice = Samples::invoice(Samples::input(lines: [
            new LineInput('A', '1', '10', '20'),
            new LineInput('B', '1', '10', '5.5'),
            new LineInput('C', '1', '10', '20'),
        ]));
        $groups = TaxCalculator::groups($invoice);

        self::assertCount(2, $groups);
        self::assertSame([2000, 400], [$groups[0]->netCents, $groups[0]->taxCents]);
        self::assertSame([1000, 55], [$groups[1]->netCents, $groups[1]->taxCents]);
    }

    public function testTheLargestInvoiceDoesNotOverflow(): void
    {
        $line = new LineInput('Everything', '99999.999', '9999999.99', '100');
        $invoice = Samples::invoice(Samples::input(lines: array_fill(0, 100, $line)));
        $group = TaxCalculator::groups($invoice)[0];

        self::assertSame(100 * 99_999_998_900_000, $group->netCents);
        self::assertSame($group->netCents, $group->taxCents);
    }

    /** @return list<string> */
    private function codes(InvoiceInput $input): array
    {
        $rules = new InvoiceRules(new MockClock('2027-01-10 12:00:00'));

        return array_column($rules->problems(Samples::invoice($input)), 'code');
    }
}
