<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Invoice\Decimal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DecimalTest extends TestCase
{
    #[TestWith(['19.99', 2, 1999])]
    #[TestWith(['0.29', 2, 29])] // (int) (0.29 * 100) is 28 with floats.
    #[TestWith(['5', 2, 500])]
    #[TestWith(['5.1', 2, 510])]
    #[TestWith(['2.5', 3, 2500])]
    public function testParsesTextWithoutFloats(string $text, int $places, int $expected): void
    {
        self::assertSame($expected, Decimal::parse($text, $places));
    }

    #[TestWith(['1.999'])]
    #[TestWith(['-1'])]
    #[TestWith(['1e3'])]
    #[TestWith([''])]
    #[TestWith(["1\n"])]
    public function testRefusesAnythingElse(string $text): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Decimal::parse($text, 2);
    }

    #[TestWith([5, '0.05'])]
    #[TestWith([12000, '120.00'])]
    #[TestWith([-5, '-0.05'])]
    public function testFormats(int $cents, string $expected): void
    {
        self::assertSame($expected, Decimal::format($cents, 2));
    }

    #[TestWith([4, 0])]
    #[TestWith([5, 1])]
    #[TestWith([14, 1])]
    #[TestWith([15, 2])]
    public function testRoundsHalfUp(int $amount, int $expected): void
    {
        self::assertSame($expected, Decimal::divide($amount, 10));
    }
}
