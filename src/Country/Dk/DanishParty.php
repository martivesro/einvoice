<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;

/**
 * A Danish business or public authority as an invoice party, in the shape
 * the Danish Peppol rules want:
 *
 * - CVR number → the legal registration identifier (BT-30 / BT-47) in scheme
 *   0184 (DK-R-002, DK-R-014, DK-R-017), as 8 digits;
 * - VAT number (BT-31 / BT-48), "DK" + 8 digits: for most businesses "DK" +
 *   the CVR number, for a part registered on its own "DK" + its SE number.
 *   Give it only for a party registered for VAT;
 * - electronic address (BT-34 / BT-49): the participant given, else the CVR
 *   number in scheme 0184 (8 digits, as the Peppol code list writes it).
 *   A public authority is usually reached at the GLN (EAN location number)
 *   of its receiving unit: pass ParticipantId::fromGln() as the endpoint.
 *
 * Numbers are normalised (spaces removed, "DK" taken off the CVR number,
 * upper case) when they have the right format, and kept as given otherwise:
 * nothing is rejected here, a wrong number is the validator's finding.
 */
final class DanishParty
{
    private function __construct() {}

    /** The seller (BG-4). */
    public static function seller(
        string $name,
        string $cvr,
        ?string $vatNumber = null,
        ?Address $address = null,
        ?ParticipantId $endpoint = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
        ?string $legalForm = null,
    ): Party {
        return self::party($name, $cvr, $vatNumber, $address, $endpoint, $contact, $tradingName, $legalForm);
    }

    /**
     * The buyer (BG-7). The CVR number is optional for a buyer; without one
     * and without an endpoint, the buyer has no electronic address, which
     * Peppol requires (PEPPOL-EN16931-R010).
     */
    public static function buyer(
        string $name,
        ?string $cvr = null,
        ?string $vatNumber = null,
        ?Address $address = null,
        ?ParticipantId $endpoint = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
    ): Party {
        return self::party($name, $cvr, $vatNumber, $address, $endpoint, $contact, $tradingName, null);
    }

    private static function party(
        string $name,
        ?string $cvr,
        ?string $vatNumber,
        ?Address $address,
        ?ParticipantId $endpoint,
        ?Contact $contact,
        ?string $tradingName,
        ?string $legalForm,
    ): Party {
        $cvrValue = $cvr === null ? null : Cvr::normalize($cvr) ?? \trim($cvr);
        $endpointId = $endpoint?->toIdentifier() ?? ($cvrValue === null ? null : new Identifier($cvrValue, Cvr::SCHEME));

        return new Party(
            name: $name,
            tradingName: $tradingName,
            endpoint: $endpointId,
            legalId: $cvrValue === null ? null : new Identifier($cvrValue, Cvr::SCHEME),
            vatId: $vatNumber === null ? null : self::vatNumber($vatNumber),
            legalForm: $legalForm,
            address: $address,
            contact: $contact,
        );
    }

    /** "DK" + 8 digits, spaces removed and upper case; kept as given when it is not that. */
    private static function vatNumber(string $value): string
    {
        $compact = \strtoupper(\preg_replace('/[\s-]+/', '', $value) ?? '');

        return \preg_match('/^DK\d{8}$/', $compact) === 1 ? $compact : \trim($value);
    }
}
