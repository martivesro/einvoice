<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;

/**
 * A Slovak company as an invoice party, from the numbers it is known by.
 *
 * - DIČ → the electronic address (BT-34 / BT-49) "0245:<DIČ>", which Slovak
 *   Peppol routing uses;
 * - IČO → the legal registration identifier (BT-30 / BT-47) in scheme 0158;
 * - IČ DPH → the VAT identifier (BT-31 / BT-48), for VAT payers only.
 *
 * Numbers are normalised (spaces removed, IČO padded to eight digits, IČ DPH
 * upper-cased) when they have the right format, and kept as given otherwise:
 * nothing is rejected here, a wrong number is the validator's finding
 * (Extra\SanityRules checks the Slovak formats and checksums).
 */
final class SlovakParty
{
    private function __construct() {}

    /**
     * The seller (BG-4). A seller who is not a VAT payer has no IČ DPH; the
     * DIČ is then also given as the seller's tax registration (BT-32), so the
     * invoice still states the seller's tax status.
     */
    public static function seller(
        string $name,
        string $dic,
        ?string $ico = null,
        ?string $icDph = null,
        ?Address $address = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
        ?string $legalForm = null,
    ): Party {
        $party = self::party($name, $dic, $ico, $icDph, $address, $contact, $tradingName, $legalForm);

        return $party->vatId !== null ? $party : new Party(
            name: $party->name,
            tradingName: $party->tradingName,
            endpoint: $party->endpoint,
            legalId: $party->legalId,
            taxRegistrationId: $party->endpoint?->value,
            legalForm: $party->legalForm,
            address: $party->address,
            contact: $party->contact,
        );
    }

    /** The buyer (BG-7). */
    public static function buyer(
        string $name,
        string $dic,
        ?string $ico = null,
        ?string $icDph = null,
        ?Address $address = null,
        ?Contact $contact = null,
        ?string $tradingName = null,
    ): Party {
        return self::party($name, $dic, $ico, $icDph, $address, $contact, $tradingName, null);
    }

    private static function party(
        string $name,
        string $dic,
        ?string $ico,
        ?string $icDph,
        ?Address $address,
        ?Contact $contact,
        ?string $tradingName,
        ?string $legalForm,
    ): Party {
        return new Party(
            name: $name,
            tradingName: $tradingName,
            endpoint: new Identifier(Dic::normalize($dic) ?? \trim($dic), Dic::SCHEME),
            legalId: $ico === null ? null : new Identifier(Ico::normalize($ico) ?? \trim($ico), Ico::SCHEME),
            vatId: $icDph === null ? null : IcDph::normalize($icDph) ?? \trim($icDph),
            legalForm: $legalForm,
            address: $address,
            contact: $contact,
        );
    }
}
