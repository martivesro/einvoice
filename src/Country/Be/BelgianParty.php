<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;

/**
 * A Belgian company as an invoice party, from its enterprise number.
 *
 * - the electronic address (BT-34 / BT-49): "0208:<enterprise number>", the
 *   Peppol identifier Belgian companies are reached under;
 * - the legal registration identifier (BT-30 / BT-47): the enterprise number
 *   in scheme 0208;
 * - the VAT identifier (BT-31 / BT-48): "BE" and the enterprise number, for a
 *   company registered for VAT (the default).
 *
 * The number is read in any form EnterpriseNumber::parse() accepts
 * ("0123.456.749", "BE0123456749", …) and written as ten digits. A number
 * that cannot be read is kept as given, without spaces and dots: nothing is
 * rejected here, a wrong number is the validator's finding
 * (PEPPOL-COMMON-R043, -R062).
 */
final class BelgianParty
{
    private function __construct() {}

    /** The seller (BG-4). */
    public static function seller(
        string $name,
        EnterpriseNumber|string $enterpriseNumber,
        bool $vatRegistered = true,
        ?Address $address = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
        ?string $legalForm = null,
    ): Party {
        return self::party($name, $enterpriseNumber, $vatRegistered, $address, $contact, $tradingName, $legalForm);
    }

    /** The buyer (BG-7). */
    public static function buyer(
        string $name,
        EnterpriseNumber|string $enterpriseNumber,
        bool $vatRegistered = true,
        ?Address $address = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
    ): Party {
        return self::party($name, $enterpriseNumber, $vatRegistered, $address, $contact, $tradingName, null);
    }

    private static function party(
        string $name,
        EnterpriseNumber|string $enterpriseNumber,
        bool $vatRegistered,
        ?Address $address,
        ?Contact $contact,
        ?string $tradingName,
        ?string $legalForm,
    ): Party {
        $digits = $enterpriseNumber instanceof EnterpriseNumber
            ? $enterpriseNumber->digits
            : (EnterpriseNumber::parse($enterpriseNumber)->digits ?? Mod97::compact($enterpriseNumber));

        return new Party(
            name: $name,
            tradingName: $tradingName,
            endpoint: new Identifier($digits, EnterpriseNumber::SCHEME),
            legalId: new Identifier($digits, EnterpriseNumber::SCHEME),
            vatId: $vatRegistered ? 'BE' . $digits : null,
            legalForm: $legalForm,
            address: $address,
            contact: $contact,
        );
    }
}
