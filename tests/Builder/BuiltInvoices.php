<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Builder;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Builder\InvoiceBuilder;
use Martive\EInvoice\Country\Sk\SlovakParty;
use Martive\EInvoice\Country\Sk\SlovakPayment;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Tests\Country\Be\BelgianInvoices;
use Martive\EInvoice\Tests\Country\Dk\DanishInvoices;

/**
 * Invoices made with the builder, one per situation the builder must get
 * right. Shared by the builder tests (which check the totals by hand) and the
 * schema test. Every company, number and account here is made up.
 */
final class BuiltInvoices
{
    private function __construct() {}

    /** @return array<string, Invoice> */
    public static function all(): array
    {
        return [
            'Slovak domestic invoice' => self::domestic(),
            'credit note' => self::creditNote(),
            'reverse charge' => self::reverseCharge(),
            'exempt' => self::exempt(),
            'zero rated' => self::zeroRated(),
            'three times 0.333' => self::threeThirds(),
            'many small lines' => self::manySmallLines(),
            'VAT per rate' => self::vatPerRate(),
            'price per base quantity' => self::perBaseQuantity(),
            'percentage allowances and a charge' => self::percentages(),
            'negative correction' => self::negativeCorrection(),
            'tax currency' => self::taxCurrency(),
            'document references and a line object' => self::references(),
            ...BelgianInvoices::all(),
            ...DanishInvoices::all(),
        ];
    }

    /** Seller, buyer, payment and the Peppol essentials, without lines. */
    public static function template(): InvoiceBuilder
    {
        return self::parties(InvoiceBuilder::invoice('FV-2026/000123', '2026-12-14'))
            ->dueDate('2026-12-28');
    }

    /** Two VAT rates, a document allowance and a prepayment. */
    public static function domestic(): Invoice
    {
        return self::template()
            ->note('Ďakujeme za objednávku.')
            ->line('Konzultačné služby', '12', 'HUR', '50.00', 'S', '23', description: 'Konzultácie za december')
            ->line('Odborná kniha', '9', 'C62', '20.00', 'S', '5')
            ->allowance('50.00', 'Vernostná zľava', 'S', '23', reasonCode: '95')
            ->prepaid('100.00')
            ->build();
    }

    public static function creditNote(): Invoice
    {
        return self::parties(InvoiceBuilder::creditNote('DB-2026/0007', '2026-12-14'))
            ->precedingInvoice('FV-2026/000123', '2026-12-01')
            ->note('Dobropis k faktúre FV-2026/000123.')
            ->dueDate('2026-12-28')
            ->line('Konzultačné služby', '1', 'HUR', '50.00', 'S', '23')
            ->build();
    }

    /** Domestic reverse charge (e.g. construction work between Slovak VAT payers). */
    public static function reverseCharge(): Invoice
    {
        return self::template()
            ->line('Stavebné práce', '1', 'C62', '1000.00', 'AE', '0')
            ->vatExemption('AE', 'VATEX-EU-AE', 'Prenesenie daňovej povinnosti')
            ->build();
    }

    public static function exempt(): Invoice
    {
        return self::template()
            ->line('Sprostredkovanie úveru', '2', 'C62', '75.00', 'E', '0')
            ->vatExemption('E', 'VATEX-EU-132', 'Oslobodené od dane')
            ->build();
    }

    public static function zeroRated(): Invoice
    {
        return self::template()
            ->line('Tovar s nulovou sadzbou', '3', 'C62', '12.50', 'Z', '0')
            ->build();
    }

    /** 3 x 0.333 = 0.999, rounded once to 1.00. */
    public static function threeThirds(): Invoice
    {
        return self::template()
            ->line('Skrutka', '3', 'C62', '0.333', 'S', '23')
            ->build();
    }

    /** Ten lines of 0.015: each rounds to 0.02 on its own, so the lines add up to 0.20, not 0.15. */
    public static function manySmallLines(): Invoice
    {
        $builder = self::template();
        for ($i = 1; $i <= 10; ++$i) {
            $builder = $builder->line('Podložka ' . $i, '1', 'C62', '0.015', 'S', '23');
        }

        return $builder->build();
    }

    /** Three lines of 0.10 at 5 %: VAT on the rate's total, 0.015 → 0.02, not 3 x 0.01 per line. */
    public static function vatPerRate(): Invoice
    {
        return self::template()
            ->line('Pohľadnica A', '1', 'C62', '0.10', 'S', '5')
            ->line('Pohľadnica B', '1', 'C62', '0.10', 'S', '5')
            ->line('Pohľadnica C', '1', 'C62', '0.10', 'S', '5')
            ->build();
    }

    /** 7 units at 12.99 per 10 units: 9.093 → 9.09. */
    public static function perBaseQuantity(): Invoice
    {
        return self::template()
            ->line('Kábel', '7', 'MTR', '12.99', 'S', '23', baseQuantity: '10')
            ->build();
    }

    /**
     * A line allowance of 12.5 % on 100.00, a gross price with a price discount,
     * a document allowance of 2 % on 50.00 and a freight charge.
     */
    public static function percentages(): Invoice
    {
        return self::template()
            ->line('Monitor', '4', 'C62', '25.00', 'S', '23', allowancesCharges: [
                new AllowanceCharge(false, percentage: BigDecimal::of('12.5'), reasonCode: '95', reason: 'Množstevná zľava'),
            ])
            ->addLine(new InvoiceLine(
                quantity: BigDecimal::of('2'),
                unitCode: 'C62',
                itemName: 'Kábel HDMI',
                vatCategory: 'S',
                vatRate: BigDecimal::of('23'),
                priceAllowanceCharge: new AllowanceCharge(false, BigDecimal::of('1.50'), BigDecimal::of('10.00')),
            ))
            ->allowanceCharge(new AllowanceCharge(
                false,
                baseAmount: BigDecimal::of('50.00'),
                percentage: BigDecimal::of('2'),
                reason: 'Zľava za včasnú platbu',
                vatCategory: 'S',
                vatRate: BigDecimal::of('23'),
            ))
            ->charge('4.99', 'Doprava', 'S', '23', reasonCode: 'FC')
            ->build();
    }

    /** A corrected invoice that takes back -3 x 0.335 = -1.005 → -1.01 (half away from zero). */
    public static function negativeCorrection(): Invoice
    {
        return self::template()
            ->typeCode('384')
            ->precedingInvoice('FV-2026/000100', '2026-12-01')
            ->line('Oprava ceny', '-3', 'C62', '0.335', 'S', '23')
            ->build();
    }

    /** The VAT total in CZK as well, at a rate the seller applied (not converted here). */
    public static function taxCurrency(): Invoice
    {
        return self::template()
            ->taxCurrency('CZK', '628.51')
            ->line('Konzultačné služby', '2', 'HUR', '50.00', 'S', '23')
            ->build();
    }

    /**
     * The references EN 16931 has beside the order and contract (BT-15 to
     * BT-17), a note with its subject code (BT-21), and a line billed for an
     * object (BT-128) whose item is classified in a versioned list (BT-158-2).
     */
    public static function references(): Invoice
    {
        return self::template()
            ->note('Fakturujeme podľa zmluvy o dodávke.', subjectCode: 'AAI')
            ->receivingAdviceReference('PR-2026-0044')
            ->despatchAdviceReference('DL-2026-0310')
            ->tenderOrLotReference('VO-2026-15/LOT-2')
            ->addLine(new InvoiceLine(
                quantity: BigDecimal::of('1250'),
                unitCode: 'KWH',
                itemName: 'Elektrická energia',
                vatCategory: 'S',
                vatRate: BigDecimal::of('23'),
                unitPrice: BigDecimal::of('0.1840'),
                classifications: [new Identifier('86111', 'STI', '2.1')],
                objectId: 'SKZZZ000000000000123',
                objectIdScheme: 'AWV',
            ))
            ->build();
    }

    private static function parties(InvoiceBuilder $builder): InvoiceBuilder
    {
        return $builder
            ->peppolBilling()
            ->currency('EUR')
            ->seller(SlovakParty::seller(
                'Vzorový dodávateľ s.r.o.',
                dic: '2021234567',
                ico: '12345679',
                icDph: 'SK2021234567',
                address: new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
            ))
            ->buyer(SlovakParty::buyer(
                'Vzorový odberateľ a.s.',
                dic: '2029876541',
                ico: '36000124',
                icDph: 'SK2029876541',
                address: new Address(street: 'Dlhá 20', city: 'Košice', postalCode: '040 01', countryCode: 'SK'),
            ))
            ->buyerReference('OBJ-77')
            ->payment(SlovakPayment::bankTransfer('SK31 1200 0000 1987 4263 7541', variableSymbol: '2026000123'));
    }
}
