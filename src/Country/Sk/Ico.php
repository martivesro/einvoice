<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

/** IČO: the 8-digit registration number of a Slovak (or Czech) organisation. */
final class Ico
{
    /** ISO 6523 ICD of the Slovak IČO in Peppol identifiers. */
    public const SCHEME = '0158';

    private function __construct() {}

    /** Digits only, left-padded to 8: older numbers are sometimes written without leading zeros. */
    public static function normalize(string $value): ?string
    {
        $digits = \preg_replace('/\s+/', '', $value) ?? '';
        if (\preg_match('/^\d{6,8}$/', $digits) !== 1) {
            return null;
        }

        return \str_pad($digits, 8, '0', \STR_PAD_LEFT);
    }

    /** Eight digits with a valid modulo-11 check digit. */
    public static function isValid(string $value): bool
    {
        $ico = self::normalize($value);
        if ($ico === null) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 7; ++$i) {
            $sum += (int) $ico[$i] * (8 - $i);
        }

        return (11 - $sum % 11) % 10 === (int) $ico[7];
    }
}
