<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Cii;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CiiReaderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';
    private const NAMESPACES = 'xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
        . ' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
        . ' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100"'
        . ' xmlns:qdt="urn:un:unece:uncefact:data:standard:QualifiedDataType:100"';

    public function testReadsEveryHeaderTerm(): void
    {
        $result = (new InvoiceReader())->read(self::fixture('sk-invoice-cii.xml'));
        $invoice = $result->invoice;

        self::assertSame(Format::Cii, $result->format);
        self::assertNull($result->envelope);
        self::assertNull($result->container);
        self::assertFalse($invoice->isCreditNote);
        self::assertSame('FV-2026/000123', $invoice->number);
        self::assertSame('380', $invoice->typeCode);
        self::assertSame('EUR', $invoice->currency);
        self::assertNull($invoice->taxCurrency);
        self::assertSame('2027-01-15', $invoice->issueDate?->format('Y-m-d'));
        self::assertSame('2027-01-29', $invoice->dueDate?->format('Y-m-d'));
        self::assertSame('2027-01-14', $invoice->taxPointDate?->format('Y-m-d'));
        self::assertSame('2027-01-14', $invoice->delivery?->date?->format('Y-m-d'));
        self::assertSame('OBJ-77', $invoice->buyerReference);
        self::assertSame('PO-2027-0042', $invoice->orderReference);
        self::assertSame(['Ďakujeme za objednávku.'], $invoice->notes);
        self::assertSame('Splatnosť 14 dní.', $invoice->paymentTerms);
        self::assertSame('urn:fdc:peppol.eu:2017:poacc:billing:01:1.0', $invoice->profileId);
        self::assertStringEndsWith('billing:3.0', (string) $invoice->customizationId);
        self::assertNull($invoice->period);
        self::assertNull($invoice->payee);
        self::assertSame([], $invoice->precedingInvoices);
    }

    public function testReadsBothParties(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice-cii.xml'))->invoice;
        $seller = $invoice->seller;

        self::assertSame('Vzorový dodávateľ s.r.o.', $seller->name);
        self::assertSame('Vzorový dodávateľ', $seller->tradingName);
        self::assertEquals(new Identifier('2021234567', '0245'), $seller->endpoint);
        self::assertEquals(new Identifier('12345679', '0158'), $seller->legalId);
        self::assertSame('SK2021234567', $seller->vatId);
        self::assertNull($seller->taxRegistrationId);
        self::assertSame('Okresný súd Bratislava I, oddiel Sro, vložka 1/B', $seller->legalForm);
        self::assertEquals(
            new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
            $seller->address,
        );
        self::assertEquals(
            new Contact('Jana Vzorová', '+421900000000', 'fakturacia@dodavatel.example'),
            $seller->contact,
        );

        self::assertSame('Vzorový odberateľ a.s.', $invoice->buyer->name);
        self::assertEquals(new Identifier('36000124', '0158'), $invoice->buyer->legalId);
        self::assertSame('SK2029876541', $invoice->buyer->vatId);
        self::assertSame('Košice', $invoice->buyer->address?->city);
    }

    public function testReadsAmountsExactly(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice-cii.xml'))->invoice;
        $totals = $invoice->totals;

        self::assertDecimal('780.00', $totals->lineNetAmount);
        self::assertDecimal('50.00', $totals->allowances);
        self::assertNull($totals->charges);
        self::assertDecimal('730.00', $totals->taxExclusive);
        self::assertDecimal('135.50', $totals->taxAmount);
        self::assertNull($totals->taxAmountInTaxCurrency);
        self::assertDecimal('865.50', $totals->taxInclusive);
        self::assertDecimal('100.00', $totals->prepaid);
        self::assertNull($totals->rounding);
        self::assertDecimal('765.50', $totals->payable);

        self::assertCount(2, $invoice->vatBreakdown);
        self::assertSame('S', $invoice->vatBreakdown[0]->category);
        self::assertDecimal('23', $invoice->vatBreakdown[0]->rate);
        self::assertDecimal('550.00', $invoice->vatBreakdown[0]->taxableAmount);
        self::assertDecimal('126.50', $invoice->vatBreakdown[0]->taxAmount);
        self::assertDecimal('5', $invoice->vatBreakdown[1]->rate);
        self::assertDecimal('9.00', $invoice->vatBreakdown[1]->taxAmount);

        self::assertCount(1, $invoice->allowancesCharges);
        $allowance = $invoice->allowancesCharges[0];
        self::assertFalse($allowance->isCharge);
        self::assertDecimal('50.00', $allowance->amount);
        self::assertSame('Vernostná zľava', $allowance->reason);
        self::assertSame('S', $allowance->vatCategory);
        self::assertDecimal('23', $allowance->vatRate);
    }

    public function testReadsLinesPaymentAndAttachment(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice-cii.xml'))->invoice;

        self::assertCount(2, $invoice->lines);
        $line = $invoice->lines[0];
        self::assertSame('1', $line->id);
        self::assertDecimal('12', $line->quantity);
        self::assertSame('HUR', $line->unitCode);
        self::assertDecimal('600.00', $line->netAmount);
        self::assertSame('Konzultačné služby', $line->itemName);
        self::assertSame('Konzultácie za január', $line->itemDescription);
        self::assertSame('KONZ-01', $line->sellerItemId);
        self::assertSame('S', $line->vatCategory);
        self::assertDecimal('23', $line->vatRate);
        self::assertDecimal('50.00', $line->unitPrice);
        self::assertEquals(new Identifier('9780000000002', '0160'), $invoice->lines[1]->standardItemId);

        self::assertCount(1, $invoice->paymentMeans);
        $means = $invoice->paymentMeans[0];
        self::assertSame('30', $means->code);
        self::assertSame('Credit transfer', $means->description);
        self::assertSame('2026000123', $means->remittance);
        self::assertEquals(
            new BankAccount('SK0000000000000000000000', 'Vzorový dodávateľ s.r.o.', 'XXXXSKBX'),
            $means->account,
        );

        self::assertCount(1, $invoice->attachments);
        $attachment = $invoice->attachments[0];
        self::assertSame('FV-2026-000123.pdf', $attachment->id);
        self::assertSame('Vizuálna kópia faktúry', $attachment->description);
        self::assertSame('FV-2026-000123.pdf', $attachment->filename);
        self::assertSame('application/pdf', $attachment->mimeCode);
        self::assertSame('%PDF-1.4 visual copy', $attachment->content());
    }

    /**
     * The UBL fixture and its CII twin carry the same invoice. Compared as a
     * projection of public values, with attachments by decoded content: the
     * base64 line breaks differ between the two files on purpose, and
     * whitespace inside base64 carries no meaning.
     *
     * Not covered because the fixture avoids them, and they differ by design:
     * CII has one remittance text and one mandate per document, copied to
     * every payment means; UBL has them per means. A UBL credit note is a
     * CreditNote root, a CII one only a type code.
     */
    public function testTheUblFixtureAndItsCiiTwinReadTheSame(): void
    {
        $reader = new InvoiceReader();
        $ubl = $reader->read(self::fixture('sk-invoice.xml'))->invoice;
        $cii = $reader->read(self::fixture('sk-invoice-cii.xml'))->invoice;

        self::assertSame(self::project($ubl), self::project($cii));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function typeCodes(): iterable
    {
        yield 'commercial invoice' => ['380', false];
        yield 'credit note' => ['381', true];
        yield 'factored credit note' => ['396', true];
        yield 'self-billed credit note' => ['261', true];
        yield 'corrected invoice' => ['384', false];
        yield 'self-billed invoice' => ['389', false];
    }

    #[DataProvider('typeCodes')]
    public function testTellsACreditNoteByItsTypeCode(string $typeCode, bool $isCreditNote): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            "<rsm:ExchangedDocument><ram:ID>DB-1</ram:ID><ram:TypeCode>{$typeCode}</ram:TypeCode></rsm:ExchangedDocument>",
        ))->invoice;

        self::assertSame($typeCode, $invoice->typeCode);
        self::assertSame($isCreditNote, $invoice->isCreditNote);
    }

    public function testReadsTheReferencedInvoiceOfACreditNote(): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            '<rsm:ExchangedDocument><ram:TypeCode>381</ram:TypeCode></rsm:ExchangedDocument>'
            . '<rsm:SupplyChainTradeTransaction><ram:ApplicableHeaderTradeSettlement><ram:InvoiceReferencedDocument>'
            . '<ram:IssuerAssignedID>FV-2026/000123</ram:IssuerAssignedID>'
            . '<ram:FormattedIssueDateTime><qdt:DateTimeString format="102">20270115</qdt:DateTimeString></ram:FormattedIssueDateTime>'
            . '</ram:InvoiceReferencedDocument></ram:ApplicableHeaderTradeSettlement></rsm:SupplyChainTradeTransaction>',
        ))->invoice;

        self::assertTrue($invoice->isCreditNote);
        self::assertCount(1, $invoice->precedingInvoices);
        self::assertSame('FV-2026/000123', $invoice->precedingInvoices[0]->number);
        self::assertSame('2027-01-15', $invoice->precedingInvoices[0]->issueDate?->format('Y-m-d'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableDates(): iterable
    {
        yield 'format 610 (year and month)' => ['<udt:DateTimeString format="610">202701</udt:DateTimeString>', '202701'];
        yield 'ISO notation under format 102' => ['<udt:DateTimeString format="102">2027-01-15</udt:DateTimeString>', '2027-01-15'];
        yield 'a day that does not exist' => ['<udt:DateTimeString format="102">20270230</udt:DateTimeString>', '20270230'];
        yield 'no qualifier and not CCYYMMDD' => ['<udt:DateTimeString>15.01.2027</udt:DateTimeString>', '15.01.2027'];
    }

    #[DataProvider('unreadableDates')]
    public function testRefusesADateItCannotRead(string $dateString, string $value): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($value);

        (new InvoiceReader())->read(self::document(
            "<rsm:ExchangedDocument><ram:IssueDateTime>{$dateString}</ram:IssueDateTime></rsm:ExchangedDocument>",
        ));
    }

    public function testReadsADateWithoutFormatQualifierWhenItFitsFormat102(): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            '<rsm:ExchangedDocument><ram:IssueDateTime><udt:DateTimeString>20270115</udt:DateTimeString></ram:IssueDateTime></rsm:ExchangedDocument>',
        ))->invoice;

        self::assertSame('2027-01-15', $invoice->issueDate?->format('Y-m-d'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function taxTotalOrders(): iterable
    {
        yield 'document currency first' => ['EUR">23.00', 'CZK">575.00'];
        yield 'tax currency first' => ['CZK">575.00', 'EUR">23.00'];
    }

    /** BT-110 and BT-111 share an element name; only the currencyID tells them apart. */
    #[DataProvider('taxTotalOrders')]
    public function testTellsTheVatTotalInTheTaxCurrencyByItsCurrency(string $first, string $second): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            '<rsm:SupplyChainTradeTransaction><ram:ApplicableHeaderTradeSettlement>'
            . '<ram:TaxCurrencyCode>CZK</ram:TaxCurrencyCode><ram:InvoiceCurrencyCode>EUR</ram:InvoiceCurrencyCode>'
            . '<ram:SpecifiedTradeSettlementHeaderMonetarySummation>'
            . "<ram:TaxTotalAmount currencyID=\"{$first}</ram:TaxTotalAmount>"
            . "<ram:TaxTotalAmount currencyID=\"{$second}</ram:TaxTotalAmount>"
            . '</ram:SpecifiedTradeSettlementHeaderMonetarySummation>'
            . '</ram:ApplicableHeaderTradeSettlement></rsm:SupplyChainTradeTransaction>',
        ))->invoice;

        self::assertSame('EUR', $invoice->currency);
        self::assertSame('CZK', $invoice->taxCurrency);
        self::assertDecimal('23.00', $invoice->totals->taxAmount);
        self::assertDecimal('575.00', $invoice->totals->taxAmountInTaxCurrency);
    }

    public function testGivesEveryPaymentMeansTheDocumentsRemittanceAndMandate(): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            '<rsm:SupplyChainTradeTransaction><ram:ApplicableHeaderTradeSettlement>'
            . '<ram:PaymentReference>2026000123</ram:PaymentReference>'
            . '<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>58</ram:TypeCode>'
            . '<ram:PayeePartyCreditorFinancialAccount><ram:IBANID>SK0000000000000000000000</ram:IBANID></ram:PayeePartyCreditorFinancialAccount>'
            . '</ram:SpecifiedTradeSettlementPaymentMeans>'
            . '<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>59</ram:TypeCode>'
            . '<ram:PayerPartyDebtorFinancialAccount><ram:IBANID>SK1111111111111111111111</ram:IBANID></ram:PayerPartyDebtorFinancialAccount>'
            . '</ram:SpecifiedTradeSettlementPaymentMeans>'
            . '<ram:SpecifiedTradePaymentTerms><ram:DirectDebitMandateID>MANDATE-1</ram:DirectDebitMandateID></ram:SpecifiedTradePaymentTerms>'
            . '</ram:ApplicableHeaderTradeSettlement></rsm:SupplyChainTradeTransaction>',
        ))->invoice;

        self::assertCount(2, $invoice->paymentMeans);
        self::assertSame('58', $invoice->paymentMeans[0]->code);
        self::assertSame('SK0000000000000000000000', $invoice->paymentMeans[0]->account?->id);
        self::assertSame('59', $invoice->paymentMeans[1]->code);
        self::assertSame('SK1111111111111111111111', $invoice->paymentMeans[1]->debitedAccountId);
        foreach ($invoice->paymentMeans as $means) {
            self::assertSame('2026000123', $means->remittance);
            self::assertSame('MANDATE-1', $means->mandateId);
        }
    }

    public function testReadsTaxNumberPayeeTaxRepresentativeShipToAndPeriods(): void
    {
        $invoice = (new InvoiceReader())->read(self::document(
            '<rsm:SupplyChainTradeTransaction>'
            . '<ram:IncludedSupplyChainTradeLineItem>'
            . '<ram:AssociatedDocumentLineDocument><ram:LineID>1</ram:LineID><ram:IncludedNote><ram:Content>Pozn.</ram:Content></ram:IncludedNote></ram:AssociatedDocumentLineDocument>'
            . '<ram:SpecifiedLineTradeAgreement><ram:BuyerOrderReferencedDocument><ram:LineID>7</ram:LineID></ram:BuyerOrderReferencedDocument>'
            . '<ram:NetPriceProductTradePrice><ram:ChargeAmount>10</ram:ChargeAmount><ram:BasisQuantity unitCode="C62">2</ram:BasisQuantity></ram:NetPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>'
            . '<ram:SpecifiedLineTradeSettlement>'
            . '<ram:BillingSpecifiedPeriod><ram:StartDateTime><udt:DateTimeString format="102">20270101</udt:DateTimeString></ram:StartDateTime></ram:BillingSpecifiedPeriod>'
            . '<ram:SpecifiedTradeAllowanceCharge><ram:ChargeIndicator><udt:Indicator>true</udt:Indicator></ram:ChargeIndicator>'
            . '<ram:CalculationPercent>10</ram:CalculationPercent><ram:BasisAmount>20</ram:BasisAmount><ram:ActualAmount>2</ram:ActualAmount><ram:ReasonCode>FC</ram:ReasonCode></ram:SpecifiedTradeAllowanceCharge>'
            . '<ram:ReceivableSpecifiedTradeAccountingAccount><ram:ID>604</ram:ID></ram:ReceivableSpecifiedTradeAccountingAccount>'
            . '</ram:SpecifiedLineTradeSettlement>'
            . '</ram:IncludedSupplyChainTradeLineItem>'
            . '<ram:ApplicableHeaderTradeAgreement>'
            . '<ram:SellerTradeParty><ram:ID>S-1</ram:ID><ram:GlobalID schemeID="0088">5790000435968</ram:GlobalID>'
            . '<ram:SpecifiedTaxRegistration><ram:ID schemeID="FC">2021234567</ram:ID></ram:SpecifiedTaxRegistration></ram:SellerTradeParty>'
            . '<ram:SellerTaxRepresentativeTradeParty><ram:Name>Zástupca s.r.o.</ram:Name>'
            . '<ram:SpecifiedTaxRegistration><ram:ID schemeID="VA">SK2120000006</ram:ID></ram:SpecifiedTaxRegistration></ram:SellerTaxRepresentativeTradeParty>'
            . '<ram:SellerOrderReferencedDocument><ram:IssuerAssignedID>SO-9</ram:IssuerAssignedID></ram:SellerOrderReferencedDocument>'
            . '<ram:ContractReferencedDocument><ram:IssuerAssignedID>ZML-1</ram:IssuerAssignedID></ram:ContractReferencedDocument>'
            . '<ram:AdditionalReferencedDocument><ram:IssuerAssignedID>OBJ-1</ram:IssuerAssignedID><ram:TypeCode>130</ram:TypeCode></ram:AdditionalReferencedDocument>'
            . '<ram:SpecifiedProcuringProject><ram:ID>PRJ-1</ram:ID><ram:Name>Projekt</ram:Name></ram:SpecifiedProcuringProject>'
            . '</ram:ApplicableHeaderTradeAgreement>'
            . '<ram:ApplicableHeaderTradeDelivery><ram:ShipToTradeParty><ram:GlobalID schemeID="0088">5790000435975</ram:GlobalID><ram:Name>Sklad</ram:Name>'
            . '<ram:PostalTradeAddress><ram:LineOne>Skladová 3</ram:LineOne><ram:LineThree>Hala B</ram:LineThree><ram:CountryID>SK</ram:CountryID></ram:PostalTradeAddress>'
            . '</ram:ShipToTradeParty></ram:ApplicableHeaderTradeDelivery>'
            . '<ram:ApplicableHeaderTradeSettlement>'
            . '<ram:PayeeTradeParty><ram:Name>Faktoring a.s.</ram:Name></ram:PayeeTradeParty>'
            . '<ram:BillingSpecifiedPeriod><ram:StartDateTime><udt:DateTimeString format="102">20270101</udt:DateTimeString></ram:StartDateTime>'
            . '<ram:EndDateTime><udt:DateTimeString format="102">20270131</udt:DateTimeString></ram:EndDateTime></ram:BillingSpecifiedPeriod>'
            . '<ram:ReceivableSpecifiedTradeAccountingAccount><ram:ID>311</ram:ID></ram:ReceivableSpecifiedTradeAccountingAccount>'
            . '</ram:ApplicableHeaderTradeSettlement>'
            . '</rsm:SupplyChainTradeTransaction>',
        ))->invoice;

        self::assertSame('2021234567', $invoice->seller->taxRegistrationId);
        self::assertNull($invoice->seller->vatId);
        self::assertEquals([new Identifier('S-1'), new Identifier('5790000435968', '0088')], $invoice->seller->identifiers);
        self::assertSame('SO-9', $invoice->salesOrderReference);
        self::assertSame('ZML-1', $invoice->contractReference);
        self::assertSame('PRJ-1', $invoice->projectReference);
        self::assertSame('311', $invoice->accountingCost);
        // Type code 130 is the invoiced object identifier (BT-18), kept as UBL keeps it.
        self::assertEquals([new Attachment(id: 'OBJ-1', typeCode: '130')], $invoice->attachments);
        // BT-59 is the payee's only name; it lives where the UBL reader puts it.
        self::assertSame('Faktoring a.s.', $invoice->payee?->tradingName);
        self::assertNull($invoice->payee->name);
        self::assertSame('Zástupca s.r.o.', $invoice->taxRepresentative?->tradingName);
        self::assertSame('SK2120000006', $invoice->taxRepresentative->vatId);
        self::assertSame('2027-01-01', $invoice->period?->start?->format('Y-m-d'));
        self::assertSame('2027-01-31', $invoice->period->end?->format('Y-m-d'));
        self::assertSame('Sklad', $invoice->delivery?->partyName);
        self::assertEquals(new Identifier('5790000435975', '0088'), $invoice->delivery->locationId);
        self::assertEquals(new Address(street: 'Skladová 3', countryCode: 'SK', lines: ['Hala B']), $invoice->delivery->address);
        self::assertNull($invoice->delivery->date);

        $line = $invoice->lines[0];
        self::assertSame('Pozn.', $line->note);
        self::assertSame('7', $line->orderLineReference);
        self::assertDecimal('2', $line->priceBaseQuantity);
        self::assertSame('604', $line->accountingCost);
        self::assertSame('2027-01-01', $line->period?->start?->format('Y-m-d'));
        self::assertNull($line->period->end);
        self::assertCount(1, $line->allowancesCharges);
        self::assertTrue($line->allowancesCharges[0]->isCharge);
        self::assertDecimal('10', $line->allowancesCharges[0]->percentage);
        self::assertDecimal('20', $line->allowancesCharges[0]->baseAmount);
        self::assertSame('FC', $line->allowancesCharges[0]->reasonCode);
    }

    public function testADocumentWithNothingInItStillReadsAsAnEmptyInvoice(): void
    {
        $invoice = (new InvoiceReader())->read(self::document(''))->invoice;

        self::assertNull($invoice->number);
        self::assertFalse($invoice->isCreditNote);
        self::assertNull($invoice->seller->displayName());
        self::assertNull($invoice->totals->payable);
        self::assertNull($invoice->delivery);
        self::assertSame([], $invoice->lines);
        self::assertSame([], $invoice->paymentMeans);
    }

    /** @return iterable<string, array{string}> */
    public static function officialExamples(): iterable
    {
        $files = \glob(self::FIXTURES . '/official/cii/*.xml');
        if ($files === false || $files === []) {
            yield 'not fetched' => [''];
        }
        foreach ($files === false ? [] : $files as $file) {
            yield \basename($file) => [$file];
        }
    }

    /**
     * The CEN EN 16931 CII examples (bin/fetch-format-fixtures). They are
     * valid documents, so their own totals must agree with what was read.
     */
    #[DataProvider('officialExamples')]
    public function testReadsTheOfficialCenExamplesConsistently(string $file): void
    {
        if ($file === '') {
            self::markTestSkipped('The CEN CII examples are not downloaded; run bin/fetch-format-fixtures.');
        }
        $result = (new InvoiceReader())->read((string) \file_get_contents($file));
        $invoice = $result->invoice;

        self::assertSame(Format::Cii, $result->format);
        self::assertNotNull($invoice->number);
        self::assertNotNull($invoice->issueDate);
        self::assertNotNull($invoice->currency);
        self::assertNotNull($invoice->seller->displayName());
        self::assertNotNull($invoice->buyer->displayName());
        self::assertNotSame([], $invoice->lines);

        $totals = $invoice->totals;
        self::assertNotNull($totals->lineNetAmount);
        self::assertNotNull($totals->taxExclusive);
        self::assertNotNull($totals->taxInclusive);
        $lineSum = BigDecimal::zero();
        foreach ($invoice->lines as $line) {
            $lineSum = $lineSum->plus($line->netAmount ?? BigDecimal::zero());
        }
        self::assertTrue($lineSum->isEqualTo($totals->lineNetAmount), 'Sum of line amounts equals BT-106.');
        self::assertTrue(
            $totals->taxExclusive->plus($totals->taxAmount ?? BigDecimal::zero())->isEqualTo($totals->taxInclusive),
            'BT-109 + BT-110 equals BT-112.',
        );
    }

    /** Every public value of the model, as scalars and nested arrays. */
    private static function project(Invoice $invoice): mixed
    {
        return self::value($invoice);
    }

    private static function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BigDecimal => (string) $value,
            $value instanceof \DateTimeImmutable => $value->format('Y-m-d'),
            $value instanceof Attachment => [
                'id' => $value->id,
                'description' => $value->description,
                'filename' => $value->filename,
                'mimeCode' => $value->mimeCode,
                'externalUri' => $value->externalUri,
                'content' => $value->content(),
                'typeCode' => $value->typeCode,
                'idScheme' => $value->idScheme,
            ],
            \is_object($value) => [\get_class($value) => \array_map(self::value(...), \get_object_vars($value))],
            \is_array($value) => \array_map(self::value(...), $value),
            default => $value,
        };
    }

    private static function assertDecimal(string $expected, ?BigDecimal $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected, (string) $actual);
    }

    private static function document(string $body): string
    {
        return '<rsm:CrossIndustryInvoice ' . self::NAMESPACES . '>' . $body . '</rsm:CrossIndustryInvoice>';
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }
}
