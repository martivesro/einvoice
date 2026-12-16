<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

/**
 * P-nummer (produktionsenhedsnummer): the 10-digit number of a physical
 * place where a Danish business operates, registered in CVR.
 */
final class PNumber
{
    /** ISO 6523 ICD of the P number ("DK:P" in the Peppol code list), 10 digits. */
    public const SCHEME = '0096';

    private function __construct() {}

    /** Ten digits, spaces and dashes removed; null otherwise. */
    public static function normalize(string $value): ?string
    {
        $digits = \preg_replace('/[\s-]+/', '', $value) ?? '';

        return \preg_match('/^\d{10}$/', $digits) === 1 ? $digits : null;
    }

    /** Format only: no public check-digit algorithm is published for the P number. */
    public static function isValid(string $value): bool
    {
        return self::normalize($value) !== null;
    }
}
