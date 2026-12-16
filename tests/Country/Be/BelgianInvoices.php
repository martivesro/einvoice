<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Be\BelgianParty;
use Martive\EInvoice\Country\Be\BelgianPayment;
use Martive\EInvoice\Country\Be\StructuredCommunication;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;

/**
 * Belgian invoices made with the builder and the Belgian helpers. They are
 * part of Tests\Builder\BuiltInvoices, so the schema tests and the oracle's
 * "written" corpora check them like every other builder scenario. Every
 * company, number and account here is made up.
 */
final class BelgianInvoices
{
    public const SELLER = '0987.654.394';
    public const BUYER = '0111.111.124';

    private function __construct() {}

    /** @return array<string, Invoice> */
    public static function all(): array
    {
        return [
            'Belgian domestic invoice' => self::domestic(),
            'Belgian credit note' => self::creditNote(),
            'Belgian reverse charge' => self::reverseCharge(),
        ];
    }

    /** 21 % and 6 %, paid by SEPA credit transfer with a structured communication. */
    public static function domestic(): Invoice
    {
        return self::parties(InvoiceBuilder::invoice('F2026-000417', '2026-12-14'))
            ->dueDate('2027-01-13')
            ->note('Bedankt voor uw bestelling.')
            ->payment(BelgianPayment::bankTransfer('BE78 7350 0000 0186', StructuredCommunication::generate('2026000417'), code: '58'))
            ->line('Adviesdiensten', '10', 'HUR', '95.00', 'S', '21', description: 'Advies december')
            ->line('Vakboek', '4', 'C62', '25.00', 'S', '6')
            ->build();
    }

    public static function creditNote(): Invoice
    {
        return self::parties(InvoiceBuilder::creditNote('CN2026-000031', '2026-12-16'))
            ->precedingInvoice('F2026-000417', '2026-12-14')
            ->note('Creditnota bij factuur F2026-000417.')
            ->line('Adviesdiensten', '1', 'HUR', '95.00', 'S', '21')
            ->build();
    }

    /**
     * Work on a building for a VAT-registered contractor: the buyer owes the
     * VAT (category AE, VATEX-EU-AE), and the invoice says so in the words
     * Belgian VAT law asks for.
     */
    public static function reverseCharge(): Invoice
    {
        return self::parties(InvoiceBuilder::invoice('F2026-000418', '2026-12-15'))
            ->dueDate('2027-01-14')
            ->payment(BelgianPayment::bankTransfer('BE78735000000186', StructuredCommunication::generate('2026000418')))
            ->line('Renovatiewerken', '1', 'C62', '4800.00', 'AE', '0')
            ->vatExemption('AE', 'VATEX-EU-AE', 'Autoliquidation')
            ->build();
    }

    private static function parties(InvoiceBuilder $builder): InvoiceBuilder
    {
        return $builder
            ->peppolBilling()
            ->currency('EUR')
            ->seller(BelgianParty::seller(
                'Voorbeeldleverancier BV',
                self::SELLER,
                address: new Address(street: 'Voorbeeldstraat 1', city: 'Brussel', postalCode: '1000', countryCode: 'BE'),
            ))
            ->buyer(BelgianParty::buyer(
                'Exemple Client SRL',
                self::BUYER,
                address: new Address(street: "Rue de l'Exemple 20", city: 'Liège', postalCode: '4000', countryCode: 'BE'),
            ))
            ->buyerReference('BEST-2026-118');
    }
}
