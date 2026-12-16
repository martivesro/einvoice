<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\ValidInvoices;

/**
 * Invented documents for the writer tests. Every company, number and account
 * here is made up.
 */
final class Samples
{
    private function __construct() {}

    /**
     * The validator's domestic sample with every document level term the
     * model has filled in, so that every top-level element is written.
     */
    public static function everyTerm(bool $creditNote): Invoice
    {
        $base = ValidInvoices::domestic();
        $means = $base->paymentMeans[0];

        return Copy::with($base, [
            'isCreditNote' => $creditNote,
            'typeCode' => $creditNote ? '381' : '380',
            'taxCurrency' => 'CZK',
            'dueDate' => $creditNote ? null : $base->dueDate,
            'taxPointDate' => ValidInvoices::date('2026-11-30'),
            'accountingCost' => '4217:2323',
            'salesOrderReference' => 'SO-778',
            'contractReference' => 'ZML-2026-01',
            'projectReference' => 'PRJ-9',
            'precedingInvoices' => [new DocumentReference('FV-2026/000700', ValidInvoices::date('2026-11-02'))],
            'attachments' => [
                ...$base->attachments,
                new Attachment(id: 'DR-35141', idScheme: 'ABT', typeCode: '130'),
                new Attachment(id: 'Timesheet', description: 'Výkaz práce', externalUri: 'https://example.com/timesheet'),
            ],
            'seller' => Copy::with($base->seller, [
                'tradingName' => 'Vzorový dodávateľ',
                'identifiers' => [new Identifier('SK-SEPA-1', 'SEPA')],
                'legalForm' => 'Okresný súd Bratislava I, oddiel Sro, vložka 1/B',
                'contact' => new Contact('Fakturácia', '+421900000000', 'fakturacia@dodavatel.example'),
                'address' => new Address(
                    street: 'Hlavná 1',
                    additionalStreet: 'Budova B',
                    city: 'Bratislava',
                    postalCode: '811 01',
                    subdivision: 'Bratislavský kraj',
                    countryCode: 'SK',
                    lines: ['3. poschodie'],
                ),
            ]),
            'payee' => new Party(tradingName: 'Faktoring a.s.', identifiers: [new Identifier('36000001', '0158')], legalId: new Identifier('36000001', '0158')),
            'taxRepresentative' => new Party(
                tradingName: 'Zástupca s.r.o.',
                vatId: 'SK2120000006',
                address: new Address(street: 'Krátka 2', city: 'Trnava', postalCode: '917 01', countryCode: 'SK'),
            ),
            'delivery' => new Delivery(
                date: ValidInvoices::date('2026-11-30'),
                locationId: new Identifier('8588000000005', '0088'),
                address: new Address(street: 'Skladová 3', city: 'Žilina', postalCode: '010 01', countryCode: 'SK'),
                partyName: 'Sklad Žilina',
            ),
            'paymentMeans' => [
                Copy::with($means, ['description' => 'Credit transfer', 'dueDate' => $creditNote ? $base->dueDate : null, 'account' => new BankAccount('SK3112000000198742637541', 'Vzorový dodávateľ s.r.o.', 'TATRSKBX')]),
                new PaymentMeans(code: '48', cardNumber: '1234', cardNetworkId: 'VISA', cardHolderName: 'J. Vzorová'),
                new PaymentMeans(code: '59', mandateId: 'MANDATE-1', debitedAccountId: 'SK0000000000000000000001'),
            ],
            'totals' => Copy::with($base->totals, ['taxAmountInTaxCurrency' => ValidInvoices::d('1667.50')]),
            'noteSubjectCodes' => [0 => 'AAI'],
            'receivingAdviceReference' => 'PR-2026-0044',
            'despatchAdviceReference' => 'DL-2026-0310',
            'tenderOrLotReference' => 'VO-2026-15/LOT-2',
            'lines' => [
                Copy::with($base->lines[0], ['objectId' => 'SKZZZ000000000000123', 'objectIdScheme' => 'AWV']),
                Copy::with($base->lines[1], ['classifications' => [new Identifier('49019900', 'HS'), new Identifier('55101500', 'TST', '19.0501')]]),
                ...\array_slice($base->lines, 2),
            ],
        ]);
    }

    /** Nothing but the empty groups every reader returns for an empty document. */
    public static function empty(bool $creditNote = false): Invoice
    {
        return new Invoice(new Party(), new Party(), new Totals(), isCreditNote: $creditNote);
    }
}
