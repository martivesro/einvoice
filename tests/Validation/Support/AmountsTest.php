<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Support;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Validation\Support\Amounts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AmountsTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function vat(): iterable
    {
        yield 'exact' => ['100.00', '23', '23.00'];
        yield 'half a cent rounds up' => ['0.50', '21', '0.11'];
        yield 'negative half a cent rounds towards positive infinity, as XPath round() does' => ['-0.50', '21', '-0.10'];
        yield 'fractional rate' => ['1000.00', '8.25', '82.50'];
    }

    #[DataProvider('vat')]
    public function testComputesVatRoundedToTwoDecimals(string $taxable, string $rate, string $expected): void
    {
        self::assertSame($expected, (string) Amounts::vat(BigDecimal::of($taxable), BigDecimal::of($rate)));
    }

    /** @return iterable<string, array{string, string, string, bool}> */
    public static function statedVat(): iterable
    {
        yield 'equal' => ['23.00', '100.00', '23', true];
        yield '0.99 above' => ['23.99', '100.00', '23', true];
        yield 'one unit above' => ['24.00', '100.00', '23', false];
        yield '0.99 below' => ['22.01', '100.00', '23', true];
        yield 'one unit below' => ['22.00', '100.00', '23', false];
        yield 'negative, compared without sign' => ['-23.00', '-100.00', '23', true];
        yield 'opposite sign is not checked by this rule' => ['-23.00', '100.00', '23', true];
        yield 'zero rate, nothing' => ['0.00', '100.00', '0', true];
        yield 'zero rate, 0.49' => ['0.49', '100.00', '0', true];
        yield 'zero rate, 0.50' => ['0.50', '100.00', '0', false];
        yield 'zero rate, -0.50 rounds to zero' => ['-0.50', '100.00', '0', true];
        yield 'rate 0.4 rounds to zero, so the VAT must too' => ['0.40', '100.00', '0.4', true];
        yield 'one cent within the strict one-unit bound' => ['23.99', '100.00', '23', true];
    }

    #[DataProvider('statedVat')]
    public function testAcceptsVatWithinTheTolerance(string $tax, string $taxable, string $rate, bool $accepted): void
    {
        self::assertSame($accepted, Amounts::vatMatches(BigDecimal::of($tax), BigDecimal::of($taxable), BigDecimal::of($rate)));
    }

    public function testRoundsHalfTowardsPositiveInfinity(): void
    {
        self::assertSame('0.01', (string) Amounts::round(BigDecimal::of('0.005')));
        self::assertSame('0.00', (string) Amounts::round(BigDecimal::of('-0.005')));
        self::assertSame('-1', (string) Amounts::roundToInteger(BigDecimal::of('-1.5')));
        self::assertSame('2', (string) Amounts::roundToInteger(BigDecimal::of('1.5')));
    }

    public function testStatesAmountsRoundedHalfAwayFromZero(): void
    {
        self::assertSame('-1.01', (string) Amounts::roundAmount(BigDecimal::of('-1.005')));
        self::assertSame('1.01', (string) Amounts::roundAmount(BigDecimal::of('1.005')));
        self::assertSame('-1.00', (string) Amounts::round(BigDecimal::of('-1.005')));
    }

    public function testSumsWithMissingAmountsAsZero(): void
    {
        self::assertSame('3.50', (string) Amounts::sum([BigDecimal::of('1.25'), null, BigDecimal::of('2.25')]));
        self::assertSame('0', (string) Amounts::sum([]));
        self::assertTrue(Amounts::same(BigDecimal::of('23'), BigDecimal::of('23.00')));
        self::assertFalse(Amounts::same(null, BigDecimal::of('23')));
    }

    public function testTakesAPercentageExactly(): void
    {
        self::assertSame('12.50000', (string) Amounts::percentage(BigDecimal::of('100.00'), BigDecimal::of('12.5')));
        self::assertSame('0.333000', (string) Amounts::percentage(BigDecimal::of('3.33'), BigDecimal::of('10.00')));
    }

    /** @return iterable<string, array{string, string, ?string, string}> */
    public static function linePrices(): iterable
    {
        yield 'no base quantity' => ['3', '0.333', null, '0.9990000000'];
        yield 'per ten units' => ['7', '12.99', '10', '9.0930000000'];
        yield 'per three units, rounded to ten decimals' => ['1', '1.00', '3', '0.3333333333'];
        yield 'negative quantity' => ['-3', '0.335', null, '-1.0050000000'];
        yield 'price per base quantity first, as Peppol orders it' => ['3', '1.00', '3', '0.9999999999'];
        yield 'base quantity zero counts as one' => ['2', '1.50', '0', '3.0000000000'];
    }

    #[DataProvider('linePrices')]
    public function testMultipliesQuantityAndPricePerBaseQuantity(string $quantity, string $price, ?string $base, string $expected): void
    {
        $actual = Amounts::linePrice(BigDecimal::of($quantity), BigDecimal::of($price), $base === null ? null : BigDecimal::of($base));

        self::assertSame($expected, (string) $actual);
    }

    /** @return iterable<string, array{string, string}> */
    public static function trailingZeros(): iterable
    {
        yield 'fraction with zeros' => ['23.50', '23.5'];
        yield 'whole number with decimals' => ['20.00', '20'];
        yield 'integer keeps its zeros' => ['100', '100'];
        yield 'zero' => ['0.000', '0'];
        yield 'negative' => ['-0.250', '-0.25'];
        yield 'nothing to strip' => ['8.25', '8.25'];
    }

    #[DataProvider('trailingZeros')]
    public function testPrintsWithoutTrailingZeros(string $number, string $expected): void
    {
        self::assertSame($expected, Amounts::withoutTrailingZeros(BigDecimal::of($number)));
    }
}
