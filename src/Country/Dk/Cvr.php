<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

/**
 * CVR-nummer: the 8-digit number of a Danish business in the Central
 * Business Register (CVR), kept by the Danish Business Authority
 * (Erhvervsstyrelsen). It is the legal registration identifier (BT-30 /
 * BT-47) the Danish rules want in scheme 0184, and, with "DK" in front, the
 * Danish VAT number of most businesses.
 *
 * The eighth digit of the numbers issued so far is a modulus-11 check digit
 * (Danmarks Statistik's description of the register). Neither the Peppol
 * code list (scheme 0184: "[1-9][0-9]{7}") nor PEPPOL-COMMON-R042 checks it,
 * and we found no statement by the Danish Business Authority that numbers
 * issued in future will keep it. So isValid() checks the format only, and
 * hasModulus11CheckDigit() is a separate, optional plausibility check.
 */
final class Cvr
{
    /** ISO 6523 ICD of the CVR number ("DK:DIGST" in the Peppol code list). */
    public const SCHEME = '0184';

    private const WEIGHTS = [2, 7, 6, 5, 4, 3, 2, 1];

    private function __construct() {}

    /**
     * The eight digits: spaces, dashes and a leading "DK" (any case) are
     * removed. Null unless that leaves 8 digits that do not start with 0.
     */
    public static function normalize(string $value): ?string
    {
        $compact = \strtoupper(\preg_replace('/[\s-]+/', '', $value) ?? '');
        if (\str_starts_with($compact, 'DK')) {
            $compact = \substr($compact, 2);
        }

        return \preg_match('/^[1-9]\d{7}$/', $compact) === 1 ? $compact : null;
    }

    /** Eight digits that do not start with 0 (optionally after "DK"): the format of scheme 0184. */
    public static function isValid(string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /**
     * The format and the modulus-11 check (weights 2, 7, 6, 5, 4, 3, 2, 1; the
     * sum divisible by 11) that the numbers issued so far meet. A number that
     * fails it is most likely mistyped; see the class comment for why this is
     * not part of isValid().
     */
    public static function hasModulus11CheckDigit(string $value): bool
    {
        $cvr = self::normalize($value);

        return $cvr !== null && self::modulus11($cvr);
    }

    /** The Danish VAT number (BT-31 / BT-48) of a business whose VAT registration is its CVR number: "DK" + CVR. */
    public static function toVatNumber(string $value): ?string
    {
        $cvr = self::normalize($value);

        return $cvr === null ? null : 'DK' . $cvr;
    }

    private static function modulus11(string $digits): bool
    {
        $sum = 0;
        foreach (self::WEIGHTS as $i => $weight) {
            $sum += (int) $digits[$i] * $weight;
        }

        return $sum % 11 === 0;
    }
}
