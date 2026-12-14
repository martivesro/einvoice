<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Support;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;

/**
 * Where a party is, for rules that apply between parties of one country.
 *
 * Peppol decides it in two ways, and a rule names which:
 * - the supplier / customer country (SK-R-001, the Slovak exception of
 *   PEPPOL-EN16931-P0112): the first two characters of the party's VAT
 *   identifier; for the seller, else of the tax representative's VAT
 *   identifier; else the postal country;
 * - the postal country (PEPPOL-EN16931-R002 and the German exception of
 *   P0112, SK-R-002 to SK-R-007, BR-B-01): the country code of the postal
 *   address only.
 *
 * @internal
 */
final class Countries
{
    private function __construct() {}

    /** The seller's country as Peppol's supplier country: VAT prefix, tax representative VAT prefix, postal country. */
    public static function supplier(Invoice $invoice): ?string
    {
        return self::vatPrefixCountry($invoice->seller)
            ?? ($invoice->taxRepresentative === null ? null : self::vatPrefixCountry($invoice->taxRepresentative))
            ?? self::postalCountry($invoice->seller);
    }

    /** The buyer's country as Peppol's customer country: VAT prefix, else postal country. */
    public static function customer(Invoice $invoice): ?string
    {
        return self::vatPrefixCountry($invoice->buyer) ?? self::postalCountry($invoice->buyer);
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

    /**
     * The first two characters of the VAT identifier, upper case: whatever
     * they are, as Peppol takes them (a number such as "12" is no country,
     * and then matches none).
     */
    private static function vatPrefixCountry(Party $party): ?string
    {
        if ($party->vatId === null) {
            return null;
        }
        $first = \preg_match('/^.{0,2}/su', $party->vatId, $m) === 1 ? $m[0] : '';
        $prefix = \preg_replace('/\s+/u', '', $first) ?? '';

        return $prefix === '' ? null : \strtoupper($prefix);
    }
}
