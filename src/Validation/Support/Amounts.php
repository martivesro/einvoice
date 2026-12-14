<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Amount arithmetic shared by the calculation rules.
 *
 * EN 16931 rounds document amounts to two decimals; a rounding step rounds
 * half away from zero, which on the absolute values the rules compare is the
 * same as XPath round().
 *
 * @internal
 */
final class Amounts
{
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
        return $amount->toScale(2, RoundingMode::HALF_UP);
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
     * Quantity x price / base quantity: the price part of a line net amount,
     * before line allowances and charges. Exact when the base quantity divides
     * cleanly, else rounded half up to ten decimals, as Peppol compares it.
     */
    public static function linePrice(BigDecimal $quantity, BigDecimal $price, ?BigDecimal $baseQuantity = null): BigDecimal
    {
        return $quantity->multipliedBy($price)->dividedBy($baseQuantity ?? BigDecimal::one(), 10, RoundingMode::HALF_UP);
    }

    /** VAT on a taxable amount at a percentage rate, rounded to two decimals. */
    public static function vat(BigDecimal $taxable, BigDecimal $rate): BigDecimal
    {
        return self::round($taxable->multipliedBy($rate)->dividedBy(100, $taxable->getScale() + $rate->getScale() + 2));
    }

    /**
     * Whether a stated VAT amount is acceptable for its taxable amount and rate.
     *
     * The standard rounds the product to two decimals but accepts a stated
     * amount that differs from it by less than one unit of the currency, because
     * VAT computed per line and summed may legitimately drift from VAT computed
     * on the total. A zero rate tolerates only an amount that rounds to zero.
     */
    public static function vatMatches(BigDecimal $tax, BigDecimal $taxable, BigDecimal $rate): bool
    {
        if ($rate->isZero()) {
            return $tax->abs()->isLessThan('0.5');
        }
        $expected = self::vat($taxable->abs(), $rate->abs());

        return $tax->abs()->minus($expected)->abs()->isLessThan(1);
    }
}
