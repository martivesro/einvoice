<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Amount arithmetic shared by the calculation rules.
 *
 * EN 16931 rounds document amounts to two decimals. Two rounding policies:
 * - round(): when a rule compares, half towards positive infinity, as XPath
 *   round() does in the official rules: 2.345 becomes 2.35, -2.345 becomes -2.34;
 * - roundAmount(): when we state an amount (InvoiceBuilder), half away from
 *   zero, so a correction mirrors its original exactly: -2.345 becomes -2.35.
 * Either way a stated amount has two decimals, and the rules compare stated
 * amounts, so both pass them.
 *
 * brick/math renamed its rounding modes (HALF_UP became HalfUp in 0.14, the old
 * names went away in 0.15) and replaced stripTrailingZeros() with
 * strippedOfTrailingZeros(). This class is the only place that names a rounding
 * mode, and it uses neither stripping method, so the library runs on every
 * brick/math line it allows without deprecation notices.
 *
 * @internal
 */
final class Amounts
{
    /** @var array<string, RoundingMode> rounding modes by normalised name */
    private static array $modes = [];

    private function __construct() {}

    /** @param iterable<?BigDecimal> $amounts missing amounts count as zero */
    public static function sum(iterable $amounts): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($amounts as $amount) {
            if ($amount !== null) {
                $sum = $sum->plus($amount);
            }
        }

        return $sum;
    }

    public static function round(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(2, self::mode('halfceiling'));
    }

    /** An amount we state, to two decimals: half away from zero (commercial rounding). */
    public static function roundAmount(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(2, self::mode('halfup'));
    }

    /** XPath round() to a whole number: half towards positive infinity. */
    public static function roundToInteger(BigDecimal $amount): BigDecimal
    {
        return $amount->toScale(0, self::mode('halfceiling'));
    }

    public static function orZero(?BigDecimal $amount): BigDecimal
    {
        return $amount ?? BigDecimal::zero();
    }

    /** Numeric equality: 23 and 23.00 are the same rate. */
    public static function same(?BigDecimal $a, ?BigDecimal $b): bool
    {
        return $a !== null && $b !== null && $a->isEqualTo($b);
    }

    /** True when the two differ by no more than the tolerance. */
    public static function within(BigDecimal $a, BigDecimal $b, string $tolerance): bool
    {
        return $a->minus($b)->abs()->isLessThanOrEqualTo($tolerance);
    }

    /** A percentage of a base amount, exact: base x percent / 100. */
    public static function percentage(BigDecimal $base, BigDecimal $percent): BigDecimal
    {
        return $base->multipliedBy($percent)->dividedBy(100, $base->getScale() + $percent->getScale() + 2);
    }

    /**
     * Quantity x (price / base quantity): the price part of a line net amount,
     * before line allowances and charges, in the order Peppol computes it
     * (PEPPOL-EN16931-R120). The unit price per base quantity is kept to ten
     * decimals, rounded half up; the product is exact. A base quantity of zero
     * counts as one, as in Peppol.
     */
    public static function linePrice(BigDecimal $quantity, BigDecimal $price, ?BigDecimal $baseQuantity = null): BigDecimal
    {
        $base = $baseQuantity === null || $baseQuantity->isZero() ? BigDecimal::one() : $baseQuantity;

        return $quantity->multipliedBy($price->dividedBy($base, 10, self::mode('halfup')));
    }

    /** VAT on a taxable amount at a percentage rate, rounded to two decimals as XPath does. */
    public static function vat(BigDecimal $taxable, BigDecimal $rate): BigDecimal
    {
        return self::round(self::percentage($taxable, $rate));
    }

    /**
     * Whether a stated VAT amount is acceptable for its taxable amount and rate
     * (BR-CO-17 and the -09 rules of categories S, L and M).
     *
     * The rate is first rounded to a whole number, as the standard does: a rate
     * that rounds to 0 (below 0.5 %) accepts only a VAT amount that rounds to
     * 0. Otherwise the stated amount may differ from the rounded product of
     * the absolute taxable amount and the rate by less than one currency unit
     * (strictly), compared on absolute values, because VAT computed per line
     * and summed may legitimately drift from VAT computed on the total.
     */
    public static function vatMatches(BigDecimal $tax, BigDecimal $taxable, BigDecimal $rate): bool
    {
        if (self::roundToInteger($rate)->isZero()) {
            return self::roundToInteger($tax)->isZero();
        }

        return self::vatWithinOneUnit($tax, $taxable, $rate);
    }

    /** The S, L and M rule: |VAT| within one unit (strictly) of round(|taxable| x rate / 100). */
    public static function vatWithinOneUnit(BigDecimal $tax, BigDecimal $taxable, BigDecimal $rate): bool
    {
        $expected = self::vat($taxable->abs(), $rate);

        return $tax->abs()->minus($expected)->abs()->isLessThan(1);
    }

    /**
     * The number in plain notation without trailing fractional zeros: 23.50
     * gives "23.5", 20.00 gives "20". BigDecimal never prints an exponent.
     */
    public static function withoutTrailingZeros(BigDecimal $number): string
    {
        $string = (string) $number;

        return \str_contains($string, '.') ? \rtrim(\rtrim($string, '0'), '.') : $string;
    }

    /**
     * A rounding mode by its name in lower case without underscores, so that
     * HALF_UP (brick/math before 0.14) and HalfUp (0.14 on) are both found.
     */
    private static function mode(string $name): RoundingMode
    {
        if (!isset(self::$modes[$name])) {
            foreach (RoundingMode::cases() as $mode) {
                if (\strtolower(\str_replace('_', '', $mode->name)) === $name) {
                    self::$modes[$name] = $mode;
                }
            }
        }

        return self::$modes[$name] ?? throw new \LogicException(\sprintf('brick/math has no rounding mode "%s".', $name));
    }
}
