<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

/**
 * Public check-digit algorithms of identifier schemes, each written from the
 * issuing authority's description of its number.
 *
 * Every method takes the identifier as written and checks the full format,
 * so callers need no separate regex.
 *
 * @internal
 */
final class Checksums
{
    private function __construct() {}

    /** GS1 GLN (13 digits): the GS1 modulo-10 check digit. */
    public static function gln(string $value): bool
    {
        if (\preg_match('/^\d{13}$/', $value) !== 1) {
            return false;
        }

        return self::gs1CheckDigit(\substr($value, 0, 12)) === (int) $value[12];
    }

    /** GS1 GTIN of 8, 12, 13 or 14 digits. */
    public static function gtin(string $value): bool
    {
        if (\preg_match('/^(\d{8}|\d{12,14})$/', $value) !== 1) {
            return false;
        }

        return self::gs1CheckDigit(\substr($value, 0, -1)) === (int) \substr($value, -1);
    }

    /** Norwegian organisation number (9 digits), modulo 11 with weights 3 2 7 6 5 4 3 2. */
    public static function norwegianOrganisationNumber(string $value): bool
    {
        if (\preg_match('/^\d{9}$/', $value) !== 1) {
            return false;
        }
        $sum = 0;
        foreach ([3, 2, 7, 6, 5, 4, 3, 2] as $i => $weight) {
            $sum += (int) $value[$i] * $weight;
        }
        $check = 11 - $sum % 11;

        return $check !== 10 && ($check === 11 ? 0 : $check) === (int) $value[8];
    }

    /** Belgian enterprise number (10 digits starting 0 or 1): the last two digits are 97 minus the first eight modulo 97. */
    public static function belgianEnterpriseNumber(string $value): bool
    {
        if (\preg_match('/^[01]\d{9}$/', $value) !== 1) {
            return false;
        }

        return 97 - (int) \substr($value, 0, 8) % 97 === (int) \substr($value, 8);
    }

    /** Swedish organisation number (10 digits): Luhn check digit. */
    public static function swedishOrganisationNumber(string $value): bool
    {
        return \preg_match('/^\d{10}$/', $value) === 1 && self::luhn($value);
    }

    /** Australian Business Number (11 digits): subtract 1 from the first digit, weighted sum divisible by 89. */
    public static function australianBusinessNumber(string $value): bool
    {
        if (\preg_match('/^\d{11}$/', $value) !== 1) {
            return false;
        }
        $sum = 0;
        foreach ([10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19] as $i => $weight) {
            $sum += ((int) $value[$i] - ($i === 0 ? 1 : 0)) * $weight;
        }

        return $sum % 89 === 0;
    }

    /** Luxembourg VAT number: "LU" and 8 digits, the first six modulo 89 giving the last two. */
    public static function luxembourgVatNumber(string $value): bool
    {
        if (\preg_match('/^LU(\d{6})(\d{2})$/', \strtoupper($value), $m) !== 1) {
            return false;
        }

        return (int) $m[1] % 89 === (int) $m[2];
    }

    /** IBAN: country, two check digits and up to 30 letters or digits, modulo 97 of the rearranged number equal to 1. */
    public static function iban(string $value): bool
    {
        $iban = \strtoupper(\preg_replace('/\s+/', '', $value) ?? '');
        if (\preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }
        $rearranged = \substr($iban, 4) . \substr($iban, 0, 4);
        $remainder = 0;
        foreach (\str_split($rearranged) as $char) {
            $digits = \ctype_digit($char) ? $char : (string) (\ord($char) - 55);
            foreach (\str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder === 1;
    }

    /** Whether the value has the shape of an IBAN, whatever its check digits. */
    public static function looksLikeIban(string $value): bool
    {
        return \preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', \strtoupper(\preg_replace('/\s+/', '', $value) ?? '')) === 1;
    }

    private static function gs1CheckDigit(string $digits): int
    {
        $sum = 0;
        $length = \strlen($digits);
        for ($i = 0; $i < $length; ++$i) {
            // Weights 3 and 1 alternate from the rightmost digit before the check digit.
            $sum += (int) $digits[$length - 1 - $i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $length = \strlen($digits);
        for ($i = 0; $i < $length; ++$i) {
            $digit = (int) $digits[$length - 1 - $i];
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }

        return $sum % 10 === 0;
    }
}
