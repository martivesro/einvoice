<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

/**
 * The modulo-97 check digits of Belgian numbers.
 *
 * - Enterprise and establishment unit numbers: the last two of the ten digits
 *   are 97 minus the first eight modulo 97.
 * - The structured communication: the last two of the twelve digits are the
 *   first ten modulo 97, or 97 when that is 0.
 *
 * @internal
 */
final class Mod97
{
    private function __construct() {}

    /** The two check digits of a ten-digit KBO/BCE number, from its first eight digits. */
    public static function kboCheck(string $eightDigits): string
    {
        return \sprintf('%02d', 97 - (int) $eightDigits % 97);
    }

    /** The two check digits of a structured communication, from its first ten digits. */
    public static function communicationCheck(string $tenDigits): string
    {
        $remainder = (int) $tenDigits % 97;

        return \sprintf('%02d', $remainder === 0 ? 97 : $remainder);
    }

    /** Spaces, dots, slashes and dashes removed; the separators people write these numbers with. */
    public static function compact(string $value): string
    {
        return \preg_replace('/[\s.\/-]+/u', '', $value) ?? '';
    }

    /** Keeps an unexpected, possibly long value out of an exception message. */
    public static function clip(string $value): string
    {
        if (\strlen($value) <= 64) {
            return $value;
        }

        return (\preg_match('/^.{0,64}/su', $value, $match) === 1 ? $match[0] : \substr($value, 0, 64)) . '…';
    }
}
