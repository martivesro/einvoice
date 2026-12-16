<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Dk;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Dk\DanishParty;
use Martive\EInvoice\Country\Dk\DanishPayment;
use Martive\EInvoice\Country\Dk\NonVatTax;
use Martive\EInvoice\Country\Dk\ParticipantId;
use Martive\EInvoice\Country\Dk\PaymentSlip;
use Martive\EInvoice\Country\Dk\Unspsc;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Tests\Validation\Copy;

/**
 * Danish invoices made with the builder and the Denmark helpers, for the
 * rule tests and the oracle's written corpus (through BuiltInvoices). Every
 * company, number and account here is made up; the CVR numbers, GLN and
 * payment identifications have valid check digits.
 */
final class DanishInvoices
{
    /** Eksempel Leverandør ApS, CVR 12345674. */
    public const SELLER_CVR = '12345674';

    /** Eksempel Kunde A/S, CVR 87654311. */
    public const BUYER_CVR = '87654311';

    /** A made-up GLN (EAN location number) of a public buyer's receiving unit. */
    public const PUBLIC_BUYER_GLN = '5790000000005';

    private function __construct() {}

    /** @return array<string, Invoice> */
    public static function all(): array
    {
        return [
            'Danish invoice with an FI card' => self::domestic(),
            'Danish credit note' => self::creditNote(),
            'Danish invoice to a public buyer' => self::publicBuyer(),
            'Danish invoice with a giro card' => self::giro(),
            'Danish invoice paid by direct debit' => self::directDebit(),
        ];
    }

    /**
     * Two lines at 25 %, one classified in UNSPSC, a duty (non-VAT tax) as a
     * charge, paid with an FI card (kortart 71).
     */
    public static function domestic(): Invoice
    {
        return self::template(InvoiceBuilder::invoice('2026-1042', '2026-12-14'))
            ->dueDate('2026-12-28')
            ->note('Tak for ordren.')
            ->addLine(new InvoiceLine(
                quantity: BigDecimal::of('2'),
                unitCode: 'C62',
                itemName: 'Bærbar computer',
                sellerItemId: 'PC-14',
                vatCategory: 'S',
                vatRate: BigDecimal::of('25'),
                unitPrice: BigDecimal::of('6400.00'),
                classifications: [Unspsc::classification('43211503')],
            ))
            ->line('Installation', '3', 'HUR', '650.00', 'S', '25')
            ->allowanceCharge(NonVatTax::charge('120.00', '0010', 'S', '25', 'Miljøafgift'))
            ->payment(self::fik()->paymentMeans())
            ->build();
    }

    /** A credit note for one hour of installation, refunded to a Danish bank account. */
    public static function creditNote(): Invoice
    {
        return self::template(InvoiceBuilder::creditNote('KN-2026-0007', '2026-12-14'))
            ->precedingInvoice('2026-1042', '2026-12-14')
            ->note('Kreditnota til faktura 2026-1042.')
            ->line('Installation', '1', 'HUR', '650.00', 'S', '25')
            ->payment(DanishPayment::bankTransfer('1234', '0001234567'))
            ->build();
    }

    /** A public authority addressed by the GLN of its receiving unit, paid by bank transfer (code 42). */
    public static function publicBuyer(): Invoice
    {
        return self::template(InvoiceBuilder::invoice('2026-1043', '2026-12-14'))
            ->buyer(DanishParty::buyer(
                'Eksempel Kommune',
                cvr: '11223346',
                address: new Address(street: 'Rådhuspladsen 1', city: 'Eksempelby', postalCode: '9999', countryCode: 'DK'),
                endpoint: ParticipantId::fromGln(self::PUBLIC_BUYER_GLN),
            ))
            ->buyerReference('EAN ' . self::PUBLIC_BUYER_GLN)
            ->orderReference('IND-2026-55')
            ->dueDate('2027-01-13')
            ->line('Rådgivning', '10', 'HUR', '900.00', 'S', '25')
            ->payment(DanishPayment::bankTransfer('1234', '0001234567', paymentId: '2026-1043'))
            ->build();
    }

    /** A giro card (kortart 04). */
    public static function giro(): Invoice
    {
        $giro = PaymentSlip::of('04', '1234567', PaymentSlip::withCheckDigit('123456789012345')) ?? throw new \LogicException();

        return self::template(InvoiceBuilder::invoice('2026-1044', '2026-12-14'))
            ->dueDate('2026-12-28')
            ->line('Abonnement, december', '1', 'MON', '199.00', 'S', '25')
            ->payment($giro->paymentMeans())
            ->build();
    }

    /**
     * A direct debit through Betalingsservice. A document may have several
     * payment means only with the same code (UBL-SR-47), so the giro card is
     * not offered beside it.
     */
    public static function directDebit(): Invoice
    {
        return self::template(InvoiceBuilder::invoice('2026-1045', '2026-12-14'))
            ->dueDate('2027-01-01')
            ->line('Abonnement, januar', '1', 'MON', '199.00', 'S', '25')
            ->payment(DanishPayment::directDebit('BS-000123', '1234 0001234567'))
            ->build();
    }

    /** The same invoice to a buyer in Sweden: only DK-R-002, -014 and -016 still apply. */
    public static function toSweden(Invoice $invoice): Invoice
    {
        return Copy::with($invoice, ['buyer' => new Party(
            name: 'Exempel Kund AB',
            endpoint: $invoice->buyer->endpoint,
            vatId: 'SE556000000101',
            address: new Address(street: 'Storgatan 1', city: 'Malmö', postalCode: '211 22', countryCode: 'SE'),
        )]);
    }

    public static function fik(): PaymentSlip
    {
        return PaymentSlip::of('71', '87654321', PaymentSlip::withCheckDigit('00000000020261')) ?? throw new \LogicException();
    }

    private static function template(InvoiceBuilder $builder): InvoiceBuilder
    {
        return $builder
            ->peppolBilling()
            ->currency('DKK')
            ->seller(DanishParty::seller(
                'Eksempel Leverandør ApS',
                cvr: self::SELLER_CVR,
                vatNumber: 'DK' . self::SELLER_CVR,
                address: new Address(street: 'Prøvevej 1', city: 'Aarhus C', postalCode: '8000', countryCode: 'DK'),
            ))
            ->buyer(DanishParty::buyer(
                'Eksempel Kunde A/S',
                cvr: self::BUYER_CVR,
                vatNumber: 'DK' . self::BUYER_CVR,
                address: new Address(street: 'Testgade 20', city: 'København Ø', postalCode: '2100', countryCode: 'DK'),
            ))
            ->buyerReference('INDKØB-17');
    }
}
