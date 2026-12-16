<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Cii;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Reader\Cii\CiiNamespaces;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Tests\Writer\Samples;
use Martive\EInvoice\Writer\Cii\CiiGuideline;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\Query;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CiiWriterTest extends TestCase
{
    private const GUIDELINE = 'rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID';
    private const SETTLEMENT = 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';

    public function testWritesACrossIndustryInvoiceWithTheMandatoryContainers(): void
    {
        $xml = (new InvoiceWriter())->write(Samples::empty(), Format::Cii);

        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        [$q, $root] = self::load($xml);
        self::assertSame('CrossIndustryInvoice', $root->localName);
        self::assertSame(CiiNamespaces::RSM, $root->namespaceURI);
        foreach ([
            'rsm:ExchangedDocumentContext',
            'rsm:ExchangedDocument',
            'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement',
            'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery',
            self::SETTLEMENT,
        ] as $path) {
            self::assertNotNull($q->element($root, $path), $path);
        }
        self::assertSame(CiiGuideline::EN16931, $q->string($root, self::GUIDELINE));
    }

    /** @return iterable<string, array{?string, ?string, string}> */
    public static function guidelines(): iterable
    {
        yield 'none anywhere: EN 16931' => [null, null, CiiGuideline::EN16931];
        yield 'the invoice\'s own' => ['urn:cen.eu:en16931:2017#compliant#urn:example:cius', null, 'urn:cen.eu:en16931:2017#compliant#urn:example:cius'];
        yield 'the caller\'s, over the invoice\'s' => ['urn:cen.eu:en16931:2017#compliant#urn:example:cius', 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended', 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended'];
        yield 'a blank one is no statement' => ['urn:example:own', '  ', 'urn:example:own'];
    }

    #[DataProvider('guidelines')]
    public function testWritesTheGuidelineTheCallerStatesElseTheInvoicesOwnElseEn16931(?string $own, ?string $stated, string $expected): void
    {
        $invoice = Copy::with(Samples::empty(), ['customizationId' => $own]);
        $xml = (new InvoiceWriter(ciiGuidelineId: $stated))->write($invoice, Format::Cii);

        [$q, $root] = self::load($xml);
        self::assertSame($expected, $q->string($root, self::GUIDELINE));
        self::assertSame($expected, (new InvoiceReader())->read($xml)->invoice->customizationId);
    }

    public function testTheGuidelineOptionLeavesUblAlone(): void
    {
        $invoice = ValidInvoices::domestic();
        $xml = (new InvoiceWriter(ciiGuidelineId: CiiGuideline::EN16931))->write($invoice);

        self::assertSame($invoice->customizationId, (new InvoiceReader())->read($xml)->invoice->customizationId);
    }

    public function testWritesACreditNoteByItsTypeCode(): void
    {
        $creditNote = Samples::everyTerm(creditNote: true);
        $read = (new InvoiceReader())->read((new InvoiceWriter())->write($creditNote, Format::Cii));

        self::assertSame(Format::Cii, $read->format);
        self::assertTrue($read->invoice->isCreditNote);
        self::assertSame('381', $read->invoice->typeCode);
    }

    /** @return iterable<string, array{string, string}> */
    public static function vatDateCodes(): iterable
    {
        yield 'invoice date' => ['3', '5'];
        yield 'delivery date' => ['35', '29'];
        yield 'payment date' => ['432', '72'];
        yield 'an unknown code is kept' => ['999', '999'];
    }

    #[DataProvider('vatDateCodes')]
    public function testWritesTheVatPointDateCodeInUntdid2475OnceOnTheFirstVatRow(string $model, string $cii): void
    {
        $invoice = Copy::with(ValidInvoices::inCategory('S'), ['period' => new Period(descriptionCode: $model)]);
        self::assertGreaterThan(0, \count($invoice->vatBreakdown));
        $xml = (new InvoiceWriter())->write($invoice, Format::Cii);

        [$q, $root] = self::load($xml);
        self::assertSame([$cii], $q->strings($root, self::SETTLEMENT . '/ram:ApplicableTradeTax/ram:DueDateTypeCode'));
        self::assertSame($cii, $q->string($root, self::SETTLEMENT . '/ram:ApplicableTradeTax[1]/ram:DueDateTypeCode'));
        self::assertSame($model, (new InvoiceReader())->read($xml)->invoice->period?->descriptionCode);
    }

    public function testWritesTheVatPointDateOnceAsAnUdtDateString(): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), ['taxPointDate' => ValidInvoices::date('2026-11-30')]);
        [$q, $root] = self::load((new InvoiceWriter())->write($invoice, Format::Cii));

        self::assertSame(['20261130'], $q->strings($root, self::SETTLEMENT . '/ram:ApplicableTradeTax/ram:TaxPointDate/udt:DateString[@format="102"]'));
    }

    public function testWritesTheCreditorIdentifierOfTheSellerAsCreditorReferenceId(): void
    {
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, ['seller' => Copy::with($base->seller, ['identifiers' => [new Identifier('SK00ZZZ000000001', 'SEPA'), new Identifier('12345679')]])]);
        [$q, $root] = self::load((new InvoiceWriter())->write($invoice, Format::Cii));

        self::assertSame('SK00ZZZ000000001', $q->string($root, self::SETTLEMENT . '/ram:CreditorReferenceID'));
        self::assertSame(['12345679'], $q->strings($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:ID'));
        self::assertSame([], $q->strings($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:GlobalID'));
    }

    public function testTakesTheCreditorIdentifierFromThePayeeWhenThereIsOne(): void
    {
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, [
            'seller' => Copy::with($base->seller, ['identifiers' => [new Identifier('SELLER-SEPA', 'SEPA')]]),
            'payee' => new Party(tradingName: 'Faktoring a.s.', identifiers: [new Identifier('PAYEE-SEPA', 'SEPA')]),
        ]);
        [$q, $root] = self::load((new InvoiceWriter())->write($invoice, Format::Cii));

        self::assertSame('PAYEE-SEPA', $q->string($root, self::SETTLEMENT . '/ram:CreditorReferenceID'));
        self::assertSame('SELLER-SEPA', $q->string($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:GlobalID[@schemeID="SEPA"]'));
        self::assertSame('Faktoring a.s.', $q->string($root, self::SETTLEMENT . '/ram:PayeeTradeParty/ram:Name'));
    }

    public function testTakesTheCreditorIdentifierFromTheSellerWhenThePayeeHasNone(): void
    {
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, [
            'seller' => Copy::with($base->seller, ['identifiers' => [new Identifier('SELLER-SEPA', 'SEPA')]]),
            'payee' => new Party(tradingName: 'Faktoring a.s.', identifiers: [new Identifier('74')]),
        ]);
        [$q, $root] = self::load((new InvoiceWriter())->write($invoice, Format::Cii));

        self::assertSame('SELLER-SEPA', $q->string($root, self::SETTLEMENT . '/ram:CreditorReferenceID'));
        self::assertSame([], $q->strings($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SellerTradeParty/ram:GlobalID'));
        self::assertSame(['74'], $q->strings($root, self::SETTLEMENT . '/ram:PayeeTradeParty/ram:ID'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function accounts(): iterable
    {
        yield 'IBAN' => ['SK3112000000198742637541', 'ram:IBANID'];
        yield 'IBAN written with spaces' => ['SK31 1200 0000 1987 4263 7541', 'ram:IBANID'];
        yield 'another account number' => ['2000145399/8360', 'ram:ProprietaryID'];
    }

    #[DataProvider('accounts')]
    public function testWritesAnIbanAsIbanidAndAnyOtherAccountAsProprietaryId(string $account, string $element): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), ['paymentMeans' => [new PaymentMeans(code: '30', account: new BankAccount($account))]]);
        $xml = (new InvoiceWriter())->write($invoice, Format::Cii);

        [$q, $root] = self::load($xml);
        self::assertSame($account, $q->string($root, self::SETTLEMENT . '/ram:SpecifiedTradeSettlementPaymentMeans/ram:PayeePartyCreditorFinancialAccount/' . $element));
        self::assertSame($account, (new InvoiceReader())->read($xml)->invoice->firstBankAccount()?->id);
    }

    public function testGivesOnlyTheVatTotalsACurrency(): void
    {
        [$q, $root] = self::load((new InvoiceWriter())->write(Samples::everyTerm(creditNote: false), Format::Cii));

        $withCurrency = [];
        foreach ($q->elements($root, '//*[@currencyID]') as $element) {
            $withCurrency[] = $element->localName . ' ' . $element->getAttribute('currencyID');
        }
        self::assertSame(['TaxTotalAmount EUR', 'TaxTotalAmount CZK'], $withCurrency);
    }

    public function testWritesTheProjectReferenceWithTheNameTheSchemaRequires(): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), ['projectReference' => 'PRJ-9']);
        [$q, $root] = self::load((new InvoiceWriter())->write($invoice, Format::Cii));

        $project = 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement/ram:SpecifiedProcuringProject';
        self::assertSame('PRJ-9', $q->string($root, $project . '/ram:ID'));
        self::assertSame('Project reference', $q->string($root, $project . '/ram:Name'));
    }

    public function testIndentsTheOutputWhenAsked(): void
    {
        $compact = (new InvoiceWriter())->write(ValidInvoices::domestic(), Format::Cii);
        $pretty = (new InvoiceWriter(prettyPrint: true))->write(ValidInvoices::domestic(), Format::Cii);

        self::assertStringNotContainsString("\n  <", $compact);
        self::assertStringContainsString("\n  <", $pretty);
    }

    /** @return iterable<string, array{Invoice, string}> */
    public static function unwritable(): iterable
    {
        $base = ValidInvoices::domestic();
        $means = $base->paymentMeans[0];

        yield 'a credit note with an invoice type code' => [Copy::with($base, ['isCreditNote' => true]), 'credit note type code'];
        yield 'a credit note without a type code' => [Copy::with($base, ['isCreditNote' => true, 'typeCode' => null]), 'missing'];
        yield 'an invoice with a credit note type code' => [Copy::with($base, ['typeCode' => '381']), 'would make it a credit note'];
        yield 'two preceding invoices' => [Copy::with($base, ['precedingInvoices' => [new DocumentReference('A-1'), new DocumentReference('A-2')]]), 'preceding invoices'];
        yield 'two remittance informations' => [
            Copy::with($base, ['paymentMeans' => [$means, Copy::with($means, ['remittance' => 'OTHER'])]]),
            'remittance information (BT-83)',
        ];
        yield 'two mandates' => [
            Copy::with($base, ['paymentMeans' => [new PaymentMeans('59', mandateId: 'M-1'), new PaymentMeans('59', mandateId: 'M-2')]]),
            'mandate references (BT-89)',
        ];
        yield 'two due dates on payment means' => [
            Copy::with($base, ['dueDate' => null, 'paymentMeans' => [
                Copy::with($means, ['dueDate' => ValidInvoices::date('2026-12-28')]),
                Copy::with($means, ['dueDate' => ValidInvoices::date('2026-12-29')]),
            ]]),
            'due dates (BT-9)',
        ];
        yield 'a due date on the document and another on a payment means' => [
            Copy::with($base, ['paymentMeans' => [Copy::with($means, ['dueDate' => ValidInvoices::date('2027-01-31')])]]),
            'one per document',
        ];
        yield 'a payee with a registered name' => [Copy::with($base, ['payee' => new Party(name: 'Faktoring a.s.')]), 'payee (BG-10)'];
        yield 'a tax representative with a registered name' => [
            Copy::with($base, ['taxRepresentative' => new Party(name: 'Zástupca s.r.o.', tradingName: 'Zástupca')]),
            'tax representative (BG-11)',
        ];
        yield 'two extra address lines' => [
            Copy::with($base, ['buyer' => Copy::with($base->buyer, ['address' => new Address(street: 'Dlhá 20', countryCode: 'SK', lines: ['A', 'B'])])]),
            'one (LineThree, BT-162)',
        ];
        yield 'a document reference of another type' => [Copy::with($base, ['attachments' => [new Attachment(id: 'X-1', typeCode: '50')]]), 'type code "50"'];
        yield 'a supporting document with a scheme' => [Copy::with($base, ['attachments' => [new Attachment(id: 'X-1', idScheme: 'ABT')]]), 'BT-18-1'];
        yield 'a price discount with a reason' => [
            Copy::with($base, ['lines' => [Copy::with($base->lines[0], ['priceAllowanceCharge' => new AllowanceCharge(false, ValidInvoices::d('1.00'), ValidInvoices::d('10.00'), reason: 'Akcia')])]]),
            'gross price (BT-148)',
        ];
        yield 'BT-111 without a VAT accounting currency' => [
            Copy::with($base, ['totals' => Copy::with($base->totals, ['taxAmountInTaxCurrency' => ValidInvoices::d('1.00')])]),
            'BT-111',
        ];
        yield 'BT-111 in the invoice currency' => [
            Copy::with($base, ['taxCurrency' => 'EUR', 'totals' => Copy::with($base->totals, ['taxAmountInTaxCurrency' => ValidInvoices::d('1.00')])]),
            'other than the invoice currency',
        ];
        yield 'a VAT point date without a VAT breakdown' => [Copy::with($base, ['taxPointDate' => ValidInvoices::date('2026-11-30'), 'vatBreakdown' => []]), 'BG-23'];
        yield 'a VAT point date code on a line' => [
            Copy::with($base, ['lines' => [Copy::with($base->lines[0], ['period' => new Period(descriptionCode: '3')])]]),
            'on a line',
        ];
        yield 'a note subject code without its note' => [Copy::with($base, ['noteSubjectCodes' => [3 => 'AAI']]), 'note 3'];
        yield 'a control character' => [Copy::with($base, ['buyerReference' => "OBJ\x0777"]), 'ram:BuyerReference'];
    }

    #[DataProvider('unwritable')]
    public function testRefusesWhatCiiCannotCarryInsteadOfDroppingIt(Invoice $invoice, string $message): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage($message);

        (new InvoiceWriter())->write($invoice, Format::Cii);
    }

    public function testStillRefusesToWriteIsdoc(): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage('isdoc');

        (new InvoiceWriter())->write(Samples::empty(), Format::Isdoc);
    }

    /** @return array{Query, \DOMElement} */
    private static function load(string $xml): array
    {
        $document = SafeXml::load($xml);
        $root = $document->documentElement;
        self::assertNotNull($root);

        return [new Query($document, ['rsm' => CiiNamespaces::RSM, 'ram' => CiiNamespaces::RAM, 'udt' => CiiNamespaces::UDT]), $root];
    }
}
