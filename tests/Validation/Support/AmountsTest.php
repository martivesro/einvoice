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
        yield 'negative half a cent rounds away from zero' => ['-0.50', '21', '-0.11'];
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
    }

    #[DataProvider('statedVat')]
    public function testAcceptsVatWithinTheTolerance(string $tax, string $taxable, string $rate, bool $accepted): void
    {
        self::assertSame($accepted, Amounts::vatMatches(BigDecimal::of($tax), BigDecimal::of($taxable), BigDecimal::of($rate)));
    }

    public function testSumsWithMissingAmountsAsZero(): void
    {
        self::assertSame('3.50', (string) Amounts::sum([BigDecimal::of('1.25'), null, BigDecimal::of('2.25')]));
        self::assertSame('0', (string) Amounts::sum([]));
        self::assertTrue(Amounts::same(BigDecimal::of('23'), BigDecimal::of('23.00')));
        self::assertFalse(Amounts::same(null, BigDecimal::of('23')));
    }
}
