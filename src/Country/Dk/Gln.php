<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Validation\Support\Checksums;

/**
 * GLN (Global Location Number), in Denmark called EAN location number
 * (EAN-lokationsnummer): 13 digits with a GS1 check digit. Danish public
 * authorities are addressed by one for each receiving unit.
 */
final class Gln
{
    /** ISO 6523 ICD of the GLN. */
    public const SCHEME = '0088';

    private function __construct() {}

    /** Thirteen digits, spaces and dashes removed; null otherwise. The check digit is not checked here. */
    public static function normalize(string $value): ?string
    {
        $digits = \preg_replace('/[\s-]+/', '', $value) ?? '';

        return \preg_match('/^\d{13}$/', $digits) === 1 ? $digits : null;
    }

    /** Thirteen digits and a valid GS1 check digit, as PEPPOL-COMMON-R040 checks. */
    public static function isValid(string $value): bool
    {
        $gln = self::normalize($value);

        return $gln !== null && Checksums::gln($gln);
    }
}
