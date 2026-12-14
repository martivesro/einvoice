<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;

/**
 * Invented invoices that break no rule, as the starting point of every
 * negative test: each test changes one term and expects one rule to fire.
 *
 * Every company, number and account here is made up.
 */
final class ValidInvoices
{
    public const TODAY = '2026-12-14';

    private function __construct() {}

    /**
     * A domestic Slovak Peppol invoice in category S that exercises most of the
     * model: two lines (one with a price discount and a line allowance), a
     * document allowance and charge, an invoicing period, a delivery, a
     * prepayment and a payment by credit transfer.
     */
    public static function domestic(): Invoice
    {
        return new Invoice(
            seller: self::seller(),
            buyer: self::buyer(),
            totals: new Totals(
                lineNetAmount: self::d('295.00'),
                allowances: self::d('15.00'),
                charges: self::d('10.00'),
                taxExclusive: self::d('290.00'),
                taxAmount: self::d('66.70'),
                taxInclusive: self::d('356.70'),
                prepaid: self::d('6.70'),
                rounding: self::d('0.00'),
                payable: self::d('350.00'),
            ),
            number: 'FV-2026/000777',
            issueDate: self::date(self::TODAY),
            typeCode: '380',
            currency: 'EUR',
            dueDate: self::date('2026-12-28'),
            buyerReference: 'OBJ-77',
            orderReference: 'PO-2026-0042',
            customizationId: 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0',
            profileId: 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0',
            notes: ['Ďakujeme za objednávku.'],
            delivery: new Delivery(
                date: self::date('2026-11-30'),
                address: new Address(street: 'Skladová 3', city: 'Žilina', postalCode: '010 01', countryCode: 'SK'),
            ),
            period: new Period(self::date('2026-11-01'), self::date('2026-11-30')),
            paymentMeans: [new PaymentMeans(
                code: '30',
                remittance: '2026000777',
                account: new BankAccount('SK3112000000198742637541', 'Vzorový dodávateľ s.r.o.'),
            )],
            paymentTerms: 'Splatnosť 14 dní.',
            allowancesCharges: [
                new AllowanceCharge(false, self::d('15.00'), null, null, '95', 'Discount', 'S', self::d('23')),
                new AllowanceCharge(true, self::d('10.00'), null, null, 'FC', 'Freight', 'S', self::d('23')),
            ],
            vatBreakdown: [new VatSubtotal('S', self::d('23'), self::d('290.00'), self::d('66.70'))],
            lines: [
                new InvoiceLine(
                    id: '1',
                    quantity: self::d('2'),
                    unitCode: 'HUR',
                    netAmount: self::d('200.00'),
                    itemName: 'Konzultačné služby',
                    unitPrice: self::d('100.00'),
                    period: new Period(self::date('2026-11-01'), self::date('2026-11-15')),
                    vatCategory: 'S',
                    vatRate: self::d('23'),
                    classifications: [new Identifier('86101710', 'STI')],
                ),
                new InvoiceLine(
                    id: '2',
                    quantity: self::d('10'),
                    unitCode: 'C62',
                    netAmount: self::d('95.00'),
                    itemName: 'Odborná kniha',
                    standardItemId: new Identifier('4006381333931', '0160'),
                    vatCategory: 'S',
                    vatRate: self::d('23'),
                    unitPrice: self::d('10.00'),
                    priceBaseQuantity: self::d('1'),
                    allowancesCharges: [new AllowanceCharge(false, self::d('5.00'), self::d('100.00'), self::d('5'), '95', 'Discount')],
                    priceAllowanceCharge: new AllowanceCharge(false, self::d('2.00'), self::d('12.00')),
                    priceBaseQuantityUnitCode: 'C62',
                    originCountry: 'SK',
                    attributes: [new ItemAttribute('Väzba', 'tvrdá')],
                ),
            ],
            attachments: [new Attachment(id: 'FV-2026-000777.pdf', filename: 'FV-2026-000777.pdf', mimeCode: 'application/pdf', base64: 'JVBERi0=')],
        );
    }

    /**
     * A one-line invoice of 100.00 in the given VAT category, with the
     * parties, rate and exemption reason that category needs.
     */
    public static function inCategory(string $category): Invoice
    {
        [$rate, $tax, $reason] = match ($category) {
            'S' => ['23', '23.00', null],
            'Z' => ['0', '0.00', null],
            'E' => ['0', '0.00', 'VATEX-EU-132'],
            'AE' => ['0', '0.00', 'VATEX-EU-AE'],
            'K' => ['0', '0.00', 'VATEX-EU-IC'],
            'G' => ['0', '0.00', 'VATEX-EU-G'],
            'O' => [null, '0.00', 'VATEX-EU-O'],
            'L', 'M' => ['7', '7.00', null],
            'B' => ['22', '22.00', null],
            default => throw new \LogicException('No sample for category ' . $category),
        };
        $base = self::domestic();
        $rateValue = $rate === null ? null : self::d($rate);
        $line = Copy::with($base->lines[0], [
            'vatCategory' => $category,
            'vatRate' => $rateValue,
            'netAmount' => self::d('100.00'),
            'quantity' => self::d('1'),
        ]);
        $total = self::d('100.00')->plus(self::d($tax));
        $changes = [
            'lines' => [$line],
            'allowancesCharges' => [],
            'vatBreakdown' => [new VatSubtotal($category, $rateValue, self::d('100.00'), self::d($tax), $reason)],
            'totals' => new Totals(
                lineNetAmount: self::d('100.00'),
                taxExclusive: self::d('100.00'),
                taxAmount: self::d($tax),
                taxInclusive: $total,
                payable: $total,
            ),
        ];
        if ($category === 'O') {
            $changes['seller'] = Copy::with($base->seller, ['vatId' => null]);
            $changes['buyer'] = Copy::with($base->buyer, ['vatId' => null]);
        }
        if ($category === 'B') {
            $changes['seller'] = self::italian($base->seller, 'IT01234567897');
            $changes['buyer'] = self::italian($base->buyer, 'IT07643520567');
            // BR-B-01: every country in a split-payment invoice is Italy, the delivery address included.
            if ($base->delivery !== null) {
                $changes['delivery'] = Copy::with($base->delivery, [
                    'address' => new Address(street: 'Via Milano 2', city: 'Roma', postalCode: '00100', countryCode: 'IT'),
                ]);
            }
        }

        return Copy::with($base, $changes);
    }

    /** @return iterable<string, array{string}> every category with a valid sample */
    public static function categories(): iterable
    {
        foreach (['S', 'Z', 'E', 'AE', 'K', 'G', 'O', 'L', 'M', 'B'] as $category) {
            yield 'category ' . $category => [$category];
        }
    }

    public static function d(string $value): BigDecimal
    {
        return BigDecimal::of($value);
    }

    public static function date(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value . ' 00:00:00', new \DateTimeZone('UTC'));
    }

    private static function seller(): Party
    {
        return new Party(
            name: 'Vzorový dodávateľ s.r.o.',
            endpoint: new Identifier('2021234567', '0245'),
            legalId: new Identifier('12345679', '0158'),
            vatId: 'SK2021234567',
            address: new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
        );
    }

    private static function buyer(): Party
    {
        return new Party(
            name: 'Vzorový odberateľ a.s.',
            endpoint: new Identifier('2029876541', '0245'),
            legalId: new Identifier('36000124', '0158'),
            vatId: 'SK2029876541',
            address: new Address(street: 'Dlhá 20', city: 'Košice', postalCode: '040 01', countryCode: 'SK'),
        );
    }

    private static function italian(Party $party, string $vatId): Party
    {
        return Copy::with($party, [
            'vatId' => $vatId,
            'endpoint' => new Identifier(\substr($vatId, 2), '0211'),
            'legalId' => null,
            'address' => new Address(street: 'Via Roma 1', city: 'Roma', postalCode: '00100', countryCode: 'IT'),
        ]);
    }
}
