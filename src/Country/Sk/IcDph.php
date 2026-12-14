<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

/** IČ DPH: the Slovak VAT identifier, "SK" followed by 10 digits. */
final class IcDph
{
    private function __construct() {}

    /** Upper-cased, without spaces; null when it is not SK + 10 digits. */
    public static function normalize(string $value): ?string
    {
        $compact = \strtoupper(\preg_replace('/\s+/', '', $value) ?? '');

        return \preg_match('/^SK\d{10}$/', $compact) === 1 ? $compact : null;
    }

    /** The format, and the number divisible by 11 as the EU VIES check requires. */
    public static function isValid(string $value): bool
    {
        $icDph = self::normalize($value);
        if ($icDph === null) {
            return false;
        }
        $number = \substr($icDph, 2);

        return $number[0] !== '0' && (int) $number % 11 === 0;
    }

    /** The DIČ inside an IČ DPH: the same ten digits. */
    public static function toDic(string $value): ?string
    {
        $icDph = self::normalize($value);

        return $icDph === null ? null : \substr($icDph, 2);
    }
}
