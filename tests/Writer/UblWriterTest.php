<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Ubl\UblNamespaces;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UblWriterTest extends TestCase
{
    /** @return iterable<string, array{Format}> */
    public static function formatsThatCanOnlyBeRead(): iterable
    {
        yield 'ISDOC' => [Format::Isdoc];
    }

    #[DataProvider('formatsThatCanOnlyBeRead')]
    public function testRefusesToWriteAFormatItCanOnlyRead(Format $format): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage($format->value);

        (new InvoiceWriter())->write(Samples::empty(), $format);
    }

    public function testWritesTheTopLevelElementsOfAnInvoiceInSchemaOrder(): void
    {
        self::assertSame([
            'cbc:CustomizationID',
            'cbc:ProfileID',
            'cbc:ID',
            'cbc:IssueDate',
            'cbc:DueDate',
            'cbc:InvoiceTypeCode',
            'cbc:Note',
            'cbc:TaxPointDate',
            'cbc:DocumentCurrencyCode',
            'cbc:TaxCurrencyCode',
            'cbc:AccountingCost',
            'cbc:BuyerReference',
            'cac:InvoicePeriod',
            'cac:OrderReference',
            'cac:BillingReference',
            'cac:DespatchDocumentReference',
            'cac:ReceiptDocumentReference',
            'cac:OriginatorDocumentReference',
            'cac:ContractDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:ProjectReference',
            'cac:AccountingSupplierParty',
            'cac:AccountingCustomerParty',
            'cac:PayeeParty',
            'cac:TaxRepresentativeParty',
            'cac:Delivery',
            'cac:PaymentMeans',
            'cac:PaymentMeans',
            'cac:PaymentMeans',
            'cac:PaymentTerms',
            'cac:AllowanceCharge',
            'cac:AllowanceCharge',
            'cac:TaxTotal',
            'cac:TaxTotal',
            'cac:LegalMonetaryTotal',
            'cac:InvoiceLine',
            'cac:InvoiceLine',
        ], self::childNames(self::root(Samples::everyTerm(creditNote: false))));
    }

    /**
     * A CreditNote puts the tax point date before its type code, has no due
     * date of its own and no ProjectReference: Peppol carries the project
     * reference as a document reference with type code 50. The tender or lot
     * reference comes after the document references, not before the contract.
     */
    public function testWritesTheTopLevelElementsOfACreditNoteInSchemaOrder(): void
    {
        $root = self::root(Samples::everyTerm(creditNote: true));

        self::assertSame('CreditNote', $root->localName);
        self::assertSame(UblNamespaces::CREDIT_NOTE, $root->namespaceURI);
        self::assertSame([
            'cbc:CustomizationID',
            'cbc:ProfileID',
            'cbc:ID',
            'cbc:IssueDate',
            'cbc:TaxPointDate',
            'cbc:CreditNoteTypeCode',
            'cbc:Note',
            'cbc:DocumentCurrencyCode',
            'cbc:TaxCurrencyCode',
            'cbc:AccountingCost',
            'cbc:BuyerReference',
            'cac:InvoicePeriod',
            'cac:OrderReference',
            'cac:BillingReference',
            'cac:DespatchDocumentReference',
            'cac:ReceiptDocumentReference',
            'cac:ContractDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:AdditionalDocumentReference',
            'cac:OriginatorDocumentReference',
            'cac:AccountingSupplierParty',
            'cac:AccountingCustomerParty',
            'cac:PayeeParty',
            'cac:TaxRepresentativeParty',
            'cac:Delivery',
            'cac:PaymentMeans',
            'cac:PaymentMeans',
            'cac:PaymentMeans',
            'cac:PaymentTerms',
            'cac:AllowanceCharge',
            'cac:AllowanceCharge',
            'cac:TaxTotal',
            'cac:TaxTotal',
            'cac:LegalMonetaryTotal',
            'cac:CreditNoteLine',
            'cac:CreditNoteLine',
        ], self::childNames($root));
        self::assertSame(['PRJ-9', '50'], self::childTexts(self::first($root, 'cac:AdditionalDocumentReference')));
        self::assertSame(['2026-12-28'], self::texts($root, 'cac:PaymentMeans/cbc:PaymentDueDate'));
        self::assertSame(['2', '10'], self::texts($root, 'cac:CreditNoteLine/cbc:CreditedQuantity'));
    }

    public function testWritesTheElementsOfALineAndItsItemInSchemaOrder(): void
    {
        $root = self::root(ValidInvoices::domestic());
        $lines = self::all($root, 'cac:InvoiceLine');

        self::assertSame(
            ['cbc:ID', 'cbc:InvoicedQuantity', 'cbc:LineExtensionAmount', 'cac:InvoicePeriod', 'cac:Item', 'cac:Price'],
            self::childNames($lines[0]),
        );
        self::assertSame(
            ['cbc:ID', 'cbc:InvoicedQuantity', 'cbc:LineExtensionAmount', 'cac:AllowanceCharge', 'cac:Item', 'cac:Price'],
            self::childNames($lines[1]),
        );
        self::assertSame(
            ['cbc:Name', 'cac:StandardItemIdentification', 'cac:OriginCountry', 'cac:ClassifiedTaxCategory', 'cac:AdditionalItemProperty'],
            self::childNames(self::first($lines[1], 'cac:Item')),
        );
        self::assertSame(['cbc:PriceAmount', 'cbc:BaseQuantity', 'cac:AllowanceCharge'], self::childNames(self::first($lines[1], 'cac:Price')));
        self::assertSame(
            ['cbc:ChargeIndicator', 'cbc:AllowanceChargeReasonCode', 'cbc:AllowanceChargeReason', 'cbc:MultiplierFactorNumeric', 'cbc:Amount', 'cbc:BaseAmount'],
            self::childNames(self::first($lines[1], 'cac:AllowanceCharge')),
        );
    }

    public function testWritesThePartyElementsInSchemaOrderWithTheirTaxSchemes(): void
    {
        $seller = self::first(self::root(Samples::everyTerm(creditNote: false)), 'cac:AccountingSupplierParty/cac:Party');

        self::assertSame([
            'cbc:EndpointID',
            'cac:PartyIdentification',
            'cac:PartyName',
            'cac:PostalAddress',
            'cac:PartyTaxScheme',
            'cac:PartyLegalEntity',
            'cac:Contact',
        ], self::childNames($seller));
        self::assertSame(
            ['cbc:StreetName', 'cbc:AdditionalStreetName', 'cbc:CityName', 'cbc:PostalZone', 'cbc:CountrySubentity', 'cac:AddressLine', 'cac:Country'],
            self::childNames(self::first($seller, 'cac:PostalAddress')),
        );
        self::assertSame(['VAT'], self::texts($seller, 'cac:PartyTaxScheme/cac:TaxScheme/cbc:ID'));
        self::assertSame('0245', self::first($seller, 'cbc:EndpointID')->getAttribute('schemeID'));
    }

    public function testPutsTheCurrencyOnEveryAmountAndTheUnitOnEveryQuantity(): void
    {
        $root = self::root(Samples::everyTerm(creditNote: false));
        $xpath = self::xpath($root);

        $amounts = $xpath->query('//cbc:*[contains(local-name(), "Amount")]');
        self::assertNotFalse($amounts);
        self::assertGreaterThan(20, $amounts->length);
        foreach ($amounts as $amount) {
            self::assertInstanceOf(\DOMElement::class, $amount);
            self::assertNotSame('', $amount->getAttribute('currencyID'), $amount->nodeName . ' has a currency');
        }
        self::assertSame(['CZK'], self::attributeValues($root, 'cac:TaxTotal[2]/cbc:TaxAmount', 'currencyID'));
        self::assertSame(['EUR'], self::attributeValues($root, 'cac:TaxTotal[1]/cbc:TaxAmount', 'currencyID'));
        self::assertSame(['HUR', 'C62'], self::attributeValues($root, 'cac:InvoiceLine/cbc:InvoicedQuantity', 'unitCode'));
    }

    public function testEmbedsAttachmentsAsBase64WithTheirMimeCodeAndFilename(): void
    {
        $binary = self::first(self::root(ValidInvoices::domestic()), 'cac:AdditionalDocumentReference/cac:Attachment/cbc:EmbeddedDocumentBinaryObject');

        self::assertSame('JVBERi0=', $binary->textContent);
        self::assertSame('application/pdf', $binary->getAttribute('mimeCode'));
        self::assertSame('FV-2026-000777.pdf', $binary->getAttribute('filename'));
    }

    /** @return iterable<string, array{Invoice}> */
    public static function models(): iterable
    {
        yield 'invoice with every term' => [Samples::everyTerm(creditNote: false)];
        yield 'credit note with every term' => [Samples::everyTerm(creditNote: true)];
        yield 'domestic sample' => [ValidInvoices::domestic()];
        yield 'category O sample' => [ValidInvoices::inCategory('O')];
        yield 'empty invoice' => [Samples::empty()];
        yield 'empty credit note' => [Samples::empty(creditNote: true)];
        // Attributes without their value: an ISDOC supplement known only by name, a unit without a quantity,
        // a payment means name without its code. The official rules found the empty elements this once wrote.
        $base = ValidInvoices::domestic();
        yield 'attributes without their values' => [Copy::with($base, [
            'attachments' => [new Attachment(id: 'FV-2026-000123.pdf', filename: 'FV-2026-000123.pdf', mimeCode: 'application/pdf')],
            'lines' => [Copy::with($base->lines[0], ['quantity' => null])],
            'paymentMeans' => [new PaymentMeans(description: 'Bank transfer')],
        ])];
        yield 'blank strings' => [Copy::with(ValidInvoices::domestic(), ['notes' => ['', '   '], 'accountingCost' => ' ', 'seller' => new Party(name: '', tradingName: "\n")])];
    }

    /** Peppol forbids empty elements (PEPPOL-EN16931-R008); a missing term leaves no trace. */
    #[DataProvider('models')]
    public function testNeverWritesAnEmptyElement(Invoice $invoice): void
    {
        foreach ([false, true] as $prettyPrint) {
            $root = self::root($invoice, $prettyPrint);
            $empty = self::xpath($root)->query('//*[not(*) and normalize-space() = ""]');

            self::assertNotFalse($empty);
            $names = [];
            foreach ($empty as $node) {
                $names[] = $node->nodeName;
            }
            self::assertSame($root->hasChildNodes() ? [] : [$root->nodeName], $names);
        }
    }

    #[DataProvider('models')]
    public function testUsesTheDocumentNamespaceAsDefaultAndDeclaresCacAndCbcOnceOnTheRoot(Invoice $invoice): void
    {
        $xml = (new InvoiceWriter())->write($invoice);
        $root = SafeXml::load($xml)->documentElement;
        self::assertNotNull($root);

        self::assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>' . "\n<" . $root->localName . ' xmlns="', $xml);
        self::assertSame(3, \substr_count($xml, 'xmlns'));
        self::assertSame(UblNamespaces::CAC, $root->lookupNamespaceURI('cac'));
        self::assertSame(UblNamespaces::CBC, $root->lookupNamespaceURI('cbc'));
        foreach (self::all($root, '//*') as $element) {
            $expected = match ($element->prefix) {
                'cac' => UblNamespaces::CAC,
                'cbc' => UblNamespaces::CBC,
                default => $invoice->isCreditNote ? UblNamespaces::CREDIT_NOTE : UblNamespaces::INVOICE,
            };
            self::assertSame($expected, $element->namespaceURI, $element->nodeName);
        }
    }

    public function testEscapesMarkupAndKeepsNonAsciiTextAsUtf8(): void
    {
        $name = 'Ação & Söhne <GmbH> "Ďakujeme" \'single\' ]]> €';
        $invoice = Copy::with(ValidInvoices::domestic(), [
            'seller' => Copy::with(ValidInvoices::domestic()->seller, ['name' => $name]),
            'notes' => ["Riadok 1\nRiadok 2 & <b>tučné</b>"],
        ]);

        $xml = (new InvoiceWriter())->write($invoice);
        $again = (new InvoiceReader())->read($xml)->invoice;

        self::assertStringContainsString('Ação &amp; Söhne &lt;GmbH&gt; "Ďakujeme" \'single\' ]]&gt; €', $xml);
        self::assertStringNotContainsString('<GmbH>', $xml);
        self::assertSame($name, $again->seller->name);
        self::assertSame(["Riadok 1\nRiadok 2 & <b>tučné</b>"], $again->notes);
    }

    public function testEscapesQuotesAndAmpersandsInAttributes(): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), [
            'paymentMeans' => [Copy::with(ValidInvoices::domestic()->paymentMeans[0], ['description' => 'Prevod "SEPA" & <iné>'])],
        ]);

        $xml = (new InvoiceWriter())->write($invoice);

        self::assertStringContainsString('name="Prevod &quot;SEPA&quot; &amp; &lt;iné&gt;"', $xml);
        self::assertSame('Prevod "SEPA" & <iné>', (new InvoiceReader())->read($xml)->invoice->paymentMeans[0]->description);
    }

    /** @return iterable<string, array{string}> */
    public static function textXmlCannotCarry(): iterable
    {
        yield 'a control character' => ["Faktúra\x01"];
        yield 'invalid UTF-8' => ["Fakt\xC3\x28ra"];
        yield 'a lone surrogate encoded in UTF-8' => ["\xED\xA0\x80"];
        yield 'a non-character' => ["\xEF\xBF\xBE"];
    }

    #[DataProvider('textXmlCannotCarry')]
    public function testRefusesTextXmlCannotCarryInsteadOfWritingABrokenDocument(string $text): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage('cbc:Note');

        (new InvoiceWriter())->write(Copy::with(ValidInvoices::domestic(), ['notes' => [$text]]));
    }

    public function testRefusesADocumentLevelDueDateOnACreditNoteRatherThanDroppingIt(): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage('BT-9');

        (new InvoiceWriter())->write(Copy::with(ValidInvoices::domestic(), ['isCreditNote' => true]));
    }

    public function testRefusesAVatTotalInAccountingCurrencyWithoutThatCurrency(): void
    {
        $invoice = ValidInvoices::domestic();
        $invoice = Copy::with($invoice, ['totals' => Copy::with($invoice->totals, ['taxAmountInTaxCurrency' => BigDecimal::of('1667.50')])]);

        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage('BT-111');

        (new InvoiceWriter())->write($invoice);
    }

    public function testWritesTheSumOfTheBreakdownWhenTheVatTotalIsMissing(): void
    {
        // CII may leave BT-110 out; UBL needs cbc:TaxAmount in the TaxTotal, and BR-CO-14 defines its value.
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, ['totals' => Copy::with($base->totals, ['taxAmount' => null])]);
        $root = self::root($invoice);

        self::assertSame(['66.70'], self::texts($root, 'cac:TaxTotal/cbc:TaxAmount'));
    }

    /** @return iterable<string, array{string, ?string, string}> gross price, net price, the discount written */
    public static function grossPricesWithoutADiscount(): iterable
    {
        yield 'gross equals net' => ['10.00', '10.00', '0.00'];
        yield 'gross above net' => ['12.50', '10.00', '2.50'];
        yield 'scales differ' => ['12.5', '10.0000', '2.5000'];
    }

    /**
     * CII and the model may give a gross price (BT-148) without a price
     * discount (BT-147); UBL requires cbc:Amount with cbc:BaseAmount, and
     * EN 16931 defines net = gross - discount (PEPPOL-EN16931-R046).
     */
    #[DataProvider('grossPricesWithoutADiscount')]
    public function testWritesTheDerivedDiscountForAGrossPriceWithoutOne(string $gross, string $net, string $discount): void
    {
        $invoice = self::withPrice(BigDecimal::of($net), new AllowanceCharge(isCharge: false, baseAmount: BigDecimal::of($gross)));
        $root = self::root($invoice);

        self::assertSame([$discount], self::texts($root, 'cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount'));
        self::assertSame([$gross], self::texts($root, 'cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount'));
        $read = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice))->invoice->lines[0]->priceAllowanceCharge;
        self::assertNotNull($read);
        self::assertSame($discount, (string) $read->amount);
        self::assertSame([], \array_filter(
            \iterator_to_array(Validator::default()->validate((new InvoiceReader())->read((new InvoiceWriter())->write($invoice))->invoice)),
            static fn(Finding $f): bool => $f->ruleId === 'PEPPOL-EN16931-R046',
        ));
    }

    public function testRefusesAGrossPriceBelowTheNetPriceWithoutADiscount(): void
    {
        $invoice = self::withPrice(BigDecimal::of('10.00'), new AllowanceCharge(isCharge: false, baseAmount: BigDecimal::of('9.00')));

        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage('BT-148');

        (new InvoiceWriter())->write($invoice);
    }

    public function testWritesAGivenDiscountAsItIsAndAGrossPriceWithoutANetPriceAsItIs(): void
    {
        $given = self::root(self::withPrice(BigDecimal::of('10.00'), new AllowanceCharge(isCharge: false, amount: BigDecimal::of('1.00'), baseAmount: BigDecimal::of('12.00'))));
        // Inconsistent, so PEPPOL-EN16931-R046 reports it; the writer does not correct it.
        self::assertSame(['1.00'], self::texts($given, 'cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount'));

        // Incomplete (BR-26): nothing to derive from, written as it is.
        $incomplete = self::root(self::withPrice(null, new AllowanceCharge(isCharge: false, baseAmount: BigDecimal::of('12.00'))));
        self::assertSame([], self::texts($incomplete, 'cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:Amount'));
        self::assertSame(['12.00'], self::texts($incomplete, 'cac:InvoiceLine/cac:Price/cac:AllowanceCharge/cbc:BaseAmount'));
    }

    /**
     * An incomplete model is written as it is, like any missing term: no
     * line or payment means code is invented, and the validator reports
     * what is missing (BR-16, BR-49).
     */
    public function testWritesAnInvoiceWithoutLinesOrPaymentMeansCodeAsItIs(): void
    {
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, ['lines' => [], 'paymentMeans' => [new PaymentMeans(account: new BankAccount('SK3112000000198742637541'))]]);
        $root = self::root($invoice);

        self::assertSame([], self::texts($root, 'cac:InvoiceLine/cbc:ID'));
        self::assertSame([], self::texts($root, 'cac:PaymentMeans/cbc:PaymentMeansCode'));
        self::assertSame(['SK3112000000198742637541'], self::texts($root, 'cac:PaymentMeans/cac:PayeeFinancialAccount/cbc:ID'));
        $rules = \array_map(static fn(Finding $f): string => $f->ruleId, \iterator_to_array(Validator::en16931()->validate($invoice), false));
        self::assertContains('BR-16', $rules);
        self::assertContains('BR-49', $rules);
    }

    private static function withPrice(?BigDecimal $net, AllowanceCharge $price): Invoice
    {
        $base = ValidInvoices::domestic();

        return Copy::with($base, ['lines' => [Copy::with($base->lines[0], ['unitPrice' => $net, 'priceAllowanceCharge' => $price])]]);
    }

    public function testWritesAPayeeNameAsThePartyName(): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), ['payee' => new Party(tradingName: 'Faktoring a.s.')]);
        $root = self::root($invoice);

        self::assertSame(['Faktoring a.s.'], self::texts($root, 'cac:PayeeParty/cac:PartyName/cbc:Name'));
    }

    public function testWritesAmountsAndQuantitiesExactlyAsHeld(): void
    {
        $base = ValidInvoices::domestic();
        $invoice = Copy::with($base, [
            'lines' => [Copy::with($base->lines[0], ['quantity' => BigDecimal::of('0.3330'), 'unitPrice' => BigDecimal::of('100.123456'), 'netAmount' => BigDecimal::of('-33.340')])],
            'totals' => new Totals(payable: BigDecimal::of('100'), prepaid: BigDecimal::of('0.10')),
        ]);
        $root = self::root($invoice);

        self::assertSame(['0.3330'], self::texts($root, 'cac:InvoiceLine/cbc:InvoicedQuantity'));
        self::assertSame(['100.123456'], self::texts($root, 'cac:InvoiceLine/cac:Price/cbc:PriceAmount'));
        self::assertSame(['-33.340'], self::texts($root, 'cac:InvoiceLine/cbc:LineExtensionAmount'));
        self::assertSame(['0.10'], self::texts($root, 'cac:LegalMonetaryTotal/cbc:PrepaidAmount'));
        self::assertSame(['100'], self::texts($root, 'cac:LegalMonetaryTotal/cbc:PayableAmount'));
    }

    public function testWritesTheCalendarDayOfADateWithoutATimezone(): void
    {
        $lateEvening = new \DateTimeImmutable('2026-12-14 23:30:00', new \DateTimeZone('Europe/Bratislava'));

        $root = self::root(Copy::with(ValidInvoices::domestic(), ['issueDate' => $lateEvening]));

        self::assertSame(['2026-12-14'], self::texts($root, 'cbc:IssueDate'));
    }

    public function testWritesNaAsThePurchaseOrderWhenOnlyASalesOrderIsReferenced(): void
    {
        $root = self::root(Copy::with(ValidInvoices::domestic(), ['orderReference' => null, 'salesOrderReference' => 'SO-1']));

        self::assertSame(['NA', 'SO-1'], self::childTexts(self::first($root, 'cac:OrderReference')));
    }

    /** @return iterable<string, array{PaymentMeans, list<string>}> */
    public static function cards(): iterable
    {
        yield 'card without network, as read from CII' => [new PaymentMeans('48', cardNumber: '1234', cardHolderName: 'J. Vzorová'), ['1234', 'NA', 'J. Vzorová']];
        yield 'holder name only' => [new PaymentMeans('48', cardHolderName: 'J. Vzorová'), ['NA', 'J. Vzorová']];
        yield 'card with network' => [new PaymentMeans('48', cardNumber: '1234', cardNetworkId: 'VISA'), ['1234', 'VISA']];
        yield 'no card' => [new PaymentMeans('30'), []];
    }

    /** @param list<string> $expected */
    #[DataProvider('cards')]
    public function testWritesNaAsTheCardNetworkUblRequiresWhenTheModelHasNone(PaymentMeans $means, array $expected): void
    {
        $root = self::root(Copy::with(ValidInvoices::domestic(), ['paymentMeans' => [$means]]));

        $cards = self::all($root, 'cac:PaymentMeans/cac:CardAccount');
        self::assertSame($expected, $cards === [] ? [] : self::childTexts($cards[0]));
    }

    public function testWritesTheLineObjectIdentifierAsADocumentReferenceWithTypeCode130(): void
    {
        $root = self::root(Samples::everyTerm(creditNote: false));
        $lines = self::all($root, 'cac:InvoiceLine');

        self::assertSame(
            ['cbc:ID', 'cbc:InvoicedQuantity', 'cbc:LineExtensionAmount', 'cac:InvoicePeriod', 'cac:DocumentReference', 'cac:Item', 'cac:Price'],
            self::childNames($lines[0]),
        );
        self::assertSame(['SKZZZ000000000000123', '130'], self::childTexts(self::first($lines[0], 'cac:DocumentReference')));
        self::assertSame('AWV', self::first($lines[0], 'cac:DocumentReference/cbc:ID')->getAttribute('schemeID'));
        self::assertSame([], self::all($lines[1], 'cac:DocumentReference'));
    }

    public function testWritesTheVersionOfAnItemClassificationList(): void
    {
        $codes = self::all(self::root(Samples::everyTerm(creditNote: false)), 'cac:InvoiceLine[2]/cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode');

        self::assertSame(['HS', 'TST'], \array_map(static fn(\DOMElement $e): string => $e->getAttribute('listID'), $codes));
        self::assertSame([false, true], \array_map(static fn(\DOMElement $e): bool => $e->hasAttribute('listVersionID'), $codes));
        self::assertSame('19.0501', $codes[1]->getAttribute('listVersionID'));
    }

    public function testWritesTheNoteSubjectCodeInFrontOfTheNoteText(): void
    {
        $invoice = Copy::with(ValidInvoices::domestic(), ['notes' => ['Prvá.', 'Druhá.'], 'noteSubjectCodes' => [1 => 'AAI']]);

        self::assertSame(['Prvá.', '#AAI#Druhá.'], self::texts(self::root($invoice), 'cbc:Note'));
    }

    /** @return iterable<string, array{array<int, string>, string}> */
    public static function unwritableNoteSubjectCodes(): iterable
    {
        yield 'a code for a note that does not exist' => [[1 => 'AAI'], 'note 1, which does not exist'];
        yield 'a code that is not three capital letters' => [[0 => 'aai'], '"aai" cannot be written'];
        yield 'a code that would change the text' => [[0 => 'A#B'], '"A#B" cannot be written'];
    }

    /** @param array<int, string> $codes */
    #[DataProvider('unwritableNoteSubjectCodes')]
    public function testRefusesANoteSubjectCodeTheNoteTextCannotCarry(array $codes, string $message): void
    {
        $this->expectException(UnwritableInvoiceException::class);
        $this->expectExceptionMessage($message);

        (new InvoiceWriter())->write(Copy::with(ValidInvoices::domestic(), ['notes' => ['Text.'], 'noteSubjectCodes' => $codes]));
    }

    public function testWritesACreditNoteProjectReferenceThatReadsBackAsTheProjectReference(): void
    {
        $note = Samples::everyTerm(creditNote: true);

        $again = (new InvoiceReader())->read((new InvoiceWriter())->write($note))->invoice;

        self::assertSame('PRJ-9', $again->projectReference);
        self::assertSame([], ModelDiff::between($note->attachments, $again->attachments), 'The project reference is not read as an attachment.');
    }

    public function testChoosesTheSyntaxFromTheModelUnlessToldOtherwise(): void
    {
        $note = Samples::everyTerm(creditNote: true);

        self::assertSame('CreditNote', self::root($note)->localName);
        self::assertSame('Invoice', self::root(ValidInvoices::domestic())->localName);
        $asInvoice = SafeXml::load((new InvoiceWriter())->write(Copy::with($note, ['projectReference' => null]), Format::UblInvoice))->documentElement;
        self::assertSame('Invoice', $asInvoice?->localName);
    }

    public function testIndentsOnlyWhenAskedTo(): void
    {
        $invoice = ValidInvoices::domestic();

        $compact = (new InvoiceWriter())->write($invoice);
        $pretty = (new InvoiceWriter(prettyPrint: true))->write($invoice);

        self::assertSame(1, \substr_count(\trim($compact), "\n"), 'Only after the XML declaration.');
        self::assertStringContainsString("\n  <cbc:CustomizationID>", $pretty);
        self::assertSame(XmlLeaves::of($compact), XmlLeaves::of($pretty));
    }

    public function testWritesNoIdentifierTheModelDoesNotHold(): void
    {
        $root = self::root(Copy::with(ValidInvoices::domestic(), ['customizationId' => null, 'profileId' => null]));

        self::assertSame('cbc:ID', self::childNames($root)[0], 'No CustomizationID or ProfileID is invented.');
    }

    private static function root(Invoice $invoice, bool $prettyPrint = false): \DOMElement
    {
        $root = SafeXml::load((new InvoiceWriter($prettyPrint))->write($invoice))->documentElement;
        self::assertNotNull($root);

        return $root;
    }

    private static function xpath(\DOMElement $context): \DOMXPath
    {
        self::assertNotNull($context->ownerDocument);
        $xpath = new \DOMXPath($context->ownerDocument);
        $xpath->registerNamespace('cac', UblNamespaces::CAC);
        $xpath->registerNamespace('cbc', UblNamespaces::CBC);

        return $xpath;
    }

    /** @return list<\DOMElement> */
    private static function all(\DOMElement $context, string $path): array
    {
        $elements = [];
        $nodes = self::xpath($context)->query($path, $context);
        self::assertNotFalse($nodes, $path);
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    private static function first(\DOMElement $context, string $path): \DOMElement
    {
        $element = self::all($context, $path)[0] ?? null;
        self::assertNotNull($element, $path);

        return $element;
    }

    /** @return list<string> */
    private static function texts(\DOMElement $context, string $path): array
    {
        return \array_map(static fn(\DOMElement $e): string => $e->textContent, self::all($context, $path));
    }

    /** @return list<string> */
    private static function attributeValues(\DOMElement $context, string $path, string $attribute): array
    {
        return \array_map(static fn(\DOMElement $e): string => $e->getAttribute($attribute), self::all($context, $path));
    }

    /** @return list<string> */
    private static function childNames(\DOMElement $element): array
    {
        return \array_map(static fn(\DOMElement $e): string => $e->nodeName, self::children($element));
    }

    /** @return list<string> */
    private static function childTexts(\DOMElement $element): array
    {
        return \array_map(static fn(\DOMElement $e): string => $e->textContent, self::children($element));
    }

    /** @return list<\DOMElement> */
    private static function children(\DOMElement $element): array
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children[] = $child;
            }
        }

        return $children;
    }
}
