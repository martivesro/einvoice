<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\VatSubtotal;

/**
 * Location hints for findings, so a person can find the offending part.
 *
 * @internal
 */
final class Locations
{
    private function __construct() {}

    /** @param int $index zero-based position, used when the line has no identifier */
    public static function line(InvoiceLine $line, int $index): string
    {
        return $line->id === null ? \sprintf('line #%d', $index + 1) : \sprintf('line %s', $line->id);
    }

    /** @param int $index zero-based position among the document's allowances and charges */
    public static function allowanceCharge(AllowanceCharge $allowanceCharge, int $index): string
    {
        return \sprintf('document %s #%d', $allowanceCharge->isCharge ? 'charge' : 'allowance', $index + 1);
    }

    public static function lineAllowanceCharge(string $line, AllowanceCharge $allowanceCharge, int $index): string
    {
        return \sprintf('%s, %s #%d', $line, $allowanceCharge->isCharge ? 'charge' : 'allowance', $index + 1);
    }

    public static function subtotal(VatSubtotal $subtotal): string
    {
        return \sprintf('VAT breakdown %s%s', $subtotal->category ?? '?', self::rate($subtotal->rate));
    }

    private static function rate(?BigDecimal $rate): string
    {
        return $rate === null ? '' : ' ' . Amounts::withoutTrailingZeros($rate) . '%';
    }
}
