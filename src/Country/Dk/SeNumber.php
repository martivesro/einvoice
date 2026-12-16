<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

/**
 * SE-nummer: the 8-digit number a Danish business can have for a part of it
 * that is registered for VAT or payroll tax on its own. "DK" + SE number is
 * then that part's VAT number.
 */
final class SeNumber
{
    /** ISO 6523 ICD of the SE number ("DK:ERST" in the Peppol code list), written "DK" + 8 digits. */
    public const SCHEME = '0198';

    private function __construct() {}

    /** The eight digits: spaces, dashes and a leading "DK" removed; null unless that leaves 8 digits not starting with 0. */
    public static function normalize(string $value): ?string
    {
        return Cvr::normalize($value);
    }

    /** Eight digits that do not start with 0 (optionally after "DK"). */
    public static function isValid(string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /** The format and the modulus-11 check the Peppol code list gives for scheme 0198 (weights 2, 7, 6, 5, 4, 3, 2, 1). */
    public static function hasModulus11CheckDigit(string $value): bool
    {
        return Cvr::hasModulus11CheckDigit($value);
    }

    /** The value in scheme 0198, as PEPPOL-COMMON-R053 wants it: "DK" + 8 digits. */
    public static function toSchemeValue(string $value): ?string
    {
        $se = self::normalize($value);

        return $se === null ? null : 'DK' . $se;
    }
}
