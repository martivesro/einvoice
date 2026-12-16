<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\De\GermanParty;
use Martive\EInvoice\Country\De\XRechnung;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;

/**
 * XRechnung invoices made with the builder and the German party helpers,
 * one per situation the German rules care about. The oracle writes them as
 * UBL and CII and checks them with the KoSIT XRechnung Schematron. Every
 * company, number and account here is made up.
 */
final class XRechnungInvoices
{
    /** A Leitweg-ID of the federal level ("99") with valid check digits; it belongs to no authority. */
    public const LEITWEG_ID = '991-99999-78';

    private function __construct() {}

    /** @return array<string, Invoice> */
    public static function all(): array
    {
        return [
            'XRechnung to a public buyer' => self::publicBuyer(),
            'XRechnung credit note' => self::creditNote(),
            'XRechnung with Skonto' => self::skonto(),
            'XRechnung SEPA direct debit' => self::directDebit(),
            'XRechnung reverse charge to an EU buyer' => self::reverseCharge(),
            'XRechnung seller with a Steuernummer only' => self::taxNumberOnly(),
            'XRechnung corrected invoice' => self::corrected(),
            'XRechnung CVD' => self::cleanVehicles(),
        ];
    }

    public static function seller(): Party
    {
        return GermanParty::seller(
            name: 'Beispiel Lieferant GmbH',
            address: new Address('Musterstraße 12', city: 'Musterstadt', postalCode: '12345', countryCode: 'DE'),
            contact: new Contact('Erika Beispiel', '+49 30 1234567', 'erika@beispiel-lieferant.example'),
            vatId: 'DE 987 654 328',
            legalForm: 'HRB 99999, Amtsgericht Musterstadt',
        );
    }

    public static function publicBuyerParty(): Party
    {
        return GermanParty::publicBuyer(
            'Beispielbehörde des Bundes',
            self::LEITWEG_ID,
            new Address('Amtsplatz 1', city: 'Beispielstadt', postalCode: '54321', countryCode: 'DE'),
        );
    }

    /** Seller, public buyer, XRechnung 3.0, the Leitweg-ID as buyer reference and a SEPA credit transfer, without lines. */
    public static function template(string $number = 'RE-2026-00042'): InvoiceBuilder
    {
        return InvoiceBuilder::invoice($number, '2026-12-14')
            ->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
            ->currency('EUR')
            ->seller(self::seller())
            ->buyer(self::publicBuyerParty())
            ->buyerReference(self::LEITWEG_ID)
            ->dueDate('2027-01-13')
            ->delivery('2026-12-10')
            ->creditTransfer('DE02 1203 0000 0000 2020 51', $number, 'Beispiel Lieferant GmbH', code: '58');
    }

    /** Two VAT rates (19 % and 7 %) and a payment term. */
    public static function publicBuyer(): Invoice
    {
        return self::template()
            ->paymentTerms('Zahlbar innerhalb von 30 Tagen ohne Abzug.')
            ->line('Beratung', '12', 'HUR', '80.00', 'S', '19', description: 'Beratungsleistungen im November 2026')
            ->line('Fachbuch Vergaberecht', '7', 'C62', '39.20', 'S', '7')
            ->build();
    }

    public static function creditNote(): Invoice
    {
        return InvoiceBuilder::creditNote('GS-2026-0007', '2026-12-14')
            ->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
            ->currency('EUR')
            ->seller(self::seller())
            ->buyer(self::publicBuyerParty())
            ->buyerReference(self::LEITWEG_ID)
            ->precedingInvoice('RE-2026-00042', '2026-12-14')
            ->delivery('2026-12-10')
            ->creditTransfer('DE02120300000000202051', 'GS-2026-0007', code: '58')
            ->line('Beratung', '2', 'HUR', '80.00', 'S', '19')
            ->build();
    }

    /** Two Skonto lines in the payment terms, in the form BR-DE-18 wants, each ended by a line break. */
    public static function skonto(): Invoice
    {
        return self::template('RE-2026-00043')
            ->paymentTerms("#SKONTO#TAGE=7#PROZENT=3.00#\n#SKONTO#TAGE=14#PROZENT=2.00#BASISBETRAG=500.00#\n")
            ->line('Druckerpapier', '100', 'XPK', '5.00', 'S', '19')
            ->line('Toner', '2', 'C62', '60.00', 'S', '19')
            ->build();
    }

    /** SEPA direct debit (59): mandate, debited account and the seller's creditor identifier (BT-90). */
    public static function directDebit(): Invoice
    {
        $seller = self::seller();

        return InvoiceBuilder::invoice('RE-2026-00044', '2026-12-14')
            ->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
            ->currency('EUR')
            ->seller(new Party(
                name: $seller->name,
                endpoint: $seller->endpoint,
                identifiers: [new Identifier('DE98ZZZ09999999999', 'SEPA')],
                vatId: $seller->vatId,
                legalForm: $seller->legalForm,
                address: $seller->address,
                contact: $seller->contact,
            ))
            ->buyer(GermanParty::buyer(
                'Beispiel Kunde AG',
                new Address('Kundenweg 5', city: 'Kundenstadt', postalCode: '65432', countryCode: 'DE'),
                vatId: 'DE112233446',
            ))
            ->buyerReference('KD-4711')
            ->delivery('2026-12-10')
            ->payment(new PaymentMeans(code: '59', remittance: 'RE-2026-00044', mandateId: 'MANDAT-2026-001', debitedAccountId: 'DE02100100100006820101'))
            ->line('Wartungsvertrag Dezember', '1', 'MON', '250.00', 'S', '19')
            ->build();
    }

    /** Reverse charge (AE) to a business buyer in Austria. */
    public static function reverseCharge(): Invoice
    {
        return InvoiceBuilder::invoice('RE-2026-00045', '2026-12-14')
            ->specification(XRechnung::CIUS_3_0, XRechnung::DEFAULT_PROCESS)
            ->currency('EUR')
            ->seller(self::seller())
            ->buyer(new Party(
                name: 'Beispiel Bau GmbH',
                endpoint: new Identifier('rechnung@beispiel-bau.example', 'EM'),
                vatId: 'ATU12345675',
                address: new Address('Baugasse 3', city: 'Wien', postalCode: '1010', countryCode: 'AT'),
            ))
            ->buyerReference('PO-AT-2026-17')
            ->delivery('2026-12-10')
            ->creditTransfer('DE02120300000000202051', 'RE-2026-00045', code: '58')
            ->line('Montageleistung', '16', 'HUR', '65.00', 'AE', '0')
            ->vatExemption('AE', 'VATEX-EU-AE', 'Steuerschuldnerschaft des Leistungsempfängers')
            ->build();
    }

    /** A small business without a VAT identifier states its Steuernummer (BT-32). */
    public static function taxNumberOnly(): Invoice
    {
        return self::template('RE-2026-00046')
            ->seller(GermanParty::seller(
                name: 'Beispiel Handwerk e.K.',
                address: new Address('Werkstattweg 2', city: 'Musterdorf', postalCode: '23456', countryCode: 'DE'),
                contact: new Contact('Max Beispiel', '+49 40 7654321', 'max@beispiel-handwerk.example'),
                taxNumber: '21/815/08150',
                legalId: new Identifier('HRA 4711'),
            ))
            ->line('Reparatur', '3', 'HUR', '55.00', 'S', '19')
            ->build();
    }

    public static function corrected(): Invoice
    {
        return self::template('RE-2026-00047')
            ->typeCode('384')
            ->precedingInvoice('RE-2026-00042', '2026-12-14')
            ->line('Korrektur Stundensatz', '-12', 'HUR', '5.00', 'S', '19')
            ->build();
    }

    /** XRechnung CVD: a clean light commercial vehicle (N1) reported under the Clean Vehicles Directive. */
    public static function cleanVehicles(): Invoice
    {
        return self::template('RE-2026-00048')
            ->specification(XRechnung::CVD_3_0, XRechnung::DEFAULT_PROCESS)
            ->contractReference('RV-2026-0815')
            ->tenderOrLotReference('VG-2026-112/LOS-1')
            ->addLine(new InvoiceLine(
                quantity: BigDecimal::of('1'),
                unitCode: 'C62',
                itemName: 'Elektro-Transporter',
                vatCategory: 'S',
                vatRate: BigDecimal::of('19'),
                unitPrice: BigDecimal::of('42000.00'),
                classifications: [new Identifier('N1', 'CVD')],
                attributes: [new ItemAttribute('cva', 'zero-emission')],
            ))
            ->build();
    }
}
