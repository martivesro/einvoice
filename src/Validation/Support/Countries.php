<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Martive\EInvoice\Model\Party;

/**
 * Where a party is, for rules that apply between parties of one country.
 *
 * Peppol decides a party's country from the prefix of its VAT identifier,
 * and only without one from its postal address. Rules that speak of the
 * postal address (such as SK-R-002) use postalCountry() instead.
 *
 * @internal
 */
final class Countries
{
    private function __construct() {}

    public static function of(Party $party): ?string
    {
        if ($party->vatId !== null && \preg_match('/^\s*([A-Za-z]{2})/', $party->vatId, $m) === 1) {
            return \strtoupper($m[1]);
        }

        return self::postalCountry($party);
    }

    public static function postalCountry(Party $party): ?string
    {
        $code = $party->address?->countryCode;

        return $code === null ? null : \strtoupper(\trim($code));
    }

    /** The VAT prefix as written, for BR-CO-09; null when the identifier has no two-letter prefix. */
    public static function vatPrefix(string $vatId): ?string
    {
        return \preg_match('/^([A-Za-z0-9]{2})/', \trim($vatId), $m) === 1 ? $m[1] : null;
    }
}
