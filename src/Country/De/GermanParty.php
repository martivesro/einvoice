<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;

/**
 * German invoice parties as XRechnung wants them.
 *
 * - seller(): the electronic address (BT-34) is the one given, else the
 *   USt-IdNr. in scheme 9930, else the contact email in scheme EM; the
 *   USt-IdNr. is the VAT identifier (BT-31), a Steuernummer the tax
 *   registration identifier (BT-32). XRechnung requires the contact
 *   (BG-6 with name, telephone and email), the city and the post code.
 * - publicBuyer(): a public buyer is addressed by its Leitweg-ID, as the
 *   electronic address (BT-49) in scheme 0204; the same ID goes into the
 *   buyer reference (BT-10), see InvoiceBuilder::buyerReference().
 * - buyer(): any other buyer.
 *
 * Numbers are normalised when they have the right format and kept as given
 * otherwise: nothing is rejected here, a wrong number is the validator's
 * finding (or use UstIdNr / LeitwegId ::fromString() to fail early).
 */
final class GermanParty
{
    private function __construct() {}

    public static function seller(
        string $name,
        Address $address,
        Contact $contact,
        ?string $vatId = null,
        ?string $taxNumber = null,
        ?Identifier $endpoint = null,
        ?string $tradingName = null,
        ?string $legalForm = null,
        ?Identifier $legalId = null,
    ): Party {
        $vatId = $vatId === null ? null : (UstIdNr::parse($vatId)->value ?? \trim($vatId));
        $endpoint ??= match (true) {
            $vatId !== null => new Identifier($vatId, UstIdNr::SCHEME),
            $contact->email !== null => new Identifier($contact->email, 'EM'),
            default => null,
        };

        return new Party(
            name: $name,
            tradingName: $tradingName,
            endpoint: $endpoint,
            legalId: $legalId,
            vatId: $vatId,
            taxRegistrationId: $taxNumber === null ? null : \trim($taxNumber),
            legalForm: $legalForm,
            address: $address,
            contact: $contact,
        );
    }

    /** A public buyer, addressed by its Leitweg-ID (scheme 0204). */
    public static function publicBuyer(string $name, string $leitwegId, Address $address, ?Contact $contact = null): Party
    {
        $id = LeitwegId::parse($leitwegId)->value ?? \trim($leitwegId);

        return new Party(
            name: $name,
            endpoint: new Identifier($id, LeitwegId::SCHEME),
            address: $address,
            contact: $contact,
        );
    }

    /** A business buyer; its electronic address is the one given, else its USt-IdNr. in scheme 9930. */
    public static function buyer(
        string $name,
        Address $address,
        ?string $vatId = null,
        ?Identifier $endpoint = null,
        ?Contact $contact = null,
        ?Identifier $legalId = null,
    ): Party {
        $vatId = $vatId === null ? null : (UstIdNr::parse($vatId)->value ?? \trim($vatId));

        return new Party(
            name: $name,
            endpoint: $endpoint ?? ($vatId === null ? null : new Identifier($vatId, UstIdNr::SCHEME)),
            legalId: $legalId,
            vatId: $vatId,
            address: $address,
            contact: $contact,
        );
    }
}
