<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

/**
 * DIČ: the 10-digit tax identification number. Every Slovak taxable person
 * has one, VAT payer or not, and it is what Slovak Peppol routing uses.
 */
final class Dic
{
    /** ISO 6523 ICD of the Slovak DIČ: the only scheme Slovak e-invoices are routed by. */
    public const SCHEME = '0245';

    private function __construct() {}

    public static function normalize(string $value): ?string
    {
        $digits = \preg_replace('/\s+/', '', $value) ?? '';

        return \preg_match('/^\d{10}$/', $digits) === 1 ? $digits : null;
    }

    /** Format only: the DIČ of a natural person carries no public checksum. */
    public static function isValid(string $value): bool
    {
        return self::normalize($value) !== null;
    }
}
