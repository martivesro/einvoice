<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\AllowanceCharge;

/**
 * A Danish duty or other tax that is not VAT (afgift), charged on the
 * document or a line. EN 16931 has no term for it, so it is a charge with
 * reason code ZZZ, and DK-R-004 wants its reason to name the tax: the
 * 4-digit tax category, optionally followed by "#" and a description
 * ("0010#Elafgift"). The charge is part of the VAT base, so it has the VAT
 * category and rate of what it is charged on.
 */
final class NonVatTax
{
    /** UNTDID 7161 "mutually defined", the reason code DK-R-004 is about. */
    public const REASON_CODE = 'ZZZ';

    private function __construct() {}

    /**
     * @param string  $taxCategory the 4-digit tax category
     * @param ?string $description a text after the "#", e.g. the name of the tax
     *
     * @throws InvalidValueException the amount or rate is not a number
     */
    public static function charge(
        BigDecimal|string $amount,
        string $taxCategory,
        string $vatCategory,
        BigDecimal|string|null $vatRate,
        ?string $description = null,
    ): AllowanceCharge {
        return new AllowanceCharge(
            isCharge: true,
            amount: self::decimal($amount),
            reasonCode: self::REASON_CODE,
            reason: self::reason($taxCategory, $description),
            vatCategory: $vatCategory,
            vatRate: $vatRate === null ? null : self::decimal($vatRate),
        );
    }

    /** The reason text: "0010", or "0010#Elafgift" with a description. */
    public static function reason(string $taxCategory, ?string $description = null): string
    {
        $category = \trim($taxCategory);
        $description = $description === null ? '' : \trim($description);

        return $description === '' ? $category : $category . '#' . $description;
    }

    private static function decimal(BigDecimal|string $value): BigDecimal
    {
        try {
            return BigDecimal::of($value);
        } catch (MathException) {
            throw new InvalidValueException(\sprintf('"%s" is not a decimal number.', \is_string($value) && \strlen($value) > 64 ? \substr($value, 0, 64) . '…' : $value));
        }
    }
}
