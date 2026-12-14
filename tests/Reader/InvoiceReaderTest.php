<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Reader\Envelope;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceReaderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    public function testReadsEveryHeaderTermOfAnInvoice(): void
    {
        $result = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'));
        $invoice = $result->invoice;

        self::assertSame(Format::UblInvoice, $result->format);
        self::assertNull($result->envelope);
        self::assertFalse($invoice->isCreditNote);
        self::assertSame('FV-2026/000123', $invoice->number);
        self::assertSame('380', $invoice->typeCode);
        self::assertSame('EUR', $invoice->currency);
        self::assertNull($invoice->taxCurrency);
        self::assertSame('2027-01-15', $invoice->issueDate?->format('Y-m-d'));
        self::assertSame('2027-01-29', $invoice->dueDate?->format('Y-m-d'));
        self::assertSame('2027-01-29', $invoice->effectiveDueDate()?->format('Y-m-d'));
        self::assertSame('2027-01-14', $invoice->taxPointDate?->format('Y-m-d'));
        self::assertSame('2027-01-14', $invoice->supplyDate()?->format('Y-m-d'));
        self::assertSame('OBJ-77', $invoice->buyerReference);
        self::assertSame('PO-2027-0042', $invoice->orderReference);
        self::assertSame(['Ďakujeme za objednávku.'], $invoice->notes);
        self::assertSame('Splatnosť 14 dní.', $invoice->paymentTerms);
        self::assertSame('urn:fdc:peppol.eu:2017:poacc:billing:01:1.0', $invoice->profileId);
        self::assertStringEndsWith('billing:3.0', (string) $invoice->customizationId);
    }

    public function testReadsBothParties(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'))->invoice;
        $seller = $invoice->seller;

        self::assertSame('Vzorový dodávateľ s.r.o.', $seller->name);
        self::assertSame('Vzorový dodávateľ', $seller->tradingName);
        self::assertEquals(new Identifier('2021234567', '0245'), $seller->endpoint);
        self::assertEquals(new Identifier('12345679', '0158'), $seller->legalId);
        self::assertSame('SK2021234567', $seller->vatId);
        self::assertNull($seller->taxRegistrationId);
        self::assertEquals(
            new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
            $seller->address,
        );
        self::assertSame('fakturacia@dodavatel.example', $seller->contact?->email);

        self::assertSame('Vzorový odberateľ a.s.', $invoice->buyer->name);
        self::assertNull($invoice->buyer->tradingName);
        self::assertSame('Vzorový odberateľ a.s.', $invoice->buyer->displayName());
        self::assertSame('SK2029876541', $invoice->buyer->vatId);
        self::assertNull($invoice->payee);
    }

    public function testReadsAmountsExactly(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'))->invoice;
        $totals = $invoice->totals;

        self::assertDecimal('780.00', $totals->lineNetAmount);
        self::assertDecimal('50.00', $totals->allowances);
        self::assertNull($totals->charges);
        self::assertDecimal('730.00', $totals->taxExclusive);
        self::assertDecimal('135.50', $totals->taxAmount);
        self::assertNull($totals->taxAmountInTaxCurrency);
        self::assertDecimal('865.50', $totals->taxInclusive);
        self::assertDecimal('100.00', $totals->prepaid);
        self::assertDecimal('765.50', $totals->payable);

        self::assertCount(2, $invoice->vatBreakdown);
        self::assertSame('S', $invoice->vatBreakdown[0]->category);
        self::assertDecimal('23', $invoice->vatBreakdown[0]->rate);
        self::assertDecimal('550.00', $invoice->vatBreakdown[0]->taxableAmount);
        self::assertDecimal('126.50', $invoice->vatBreakdown[0]->taxAmount);
        self::assertDecimal('5', $invoice->vatBreakdown[1]->rate);

        self::assertCount(1, $invoice->allowancesCharges);
        self::assertFalse($invoice->allowancesCharges[0]->isCharge);
        self::assertDecimal('50.00', $invoice->allowancesCharges[0]->amount);
        self::assertSame('Vernostná zľava', $invoice->allowancesCharges[0]->reason);
    }

    public function testReadsLinesPaymentAndAttachment(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'))->invoice;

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
        self::assertSame('0160', $invoice->lines[1]->standardItemId?->scheme);

        self::assertCount(1, $invoice->paymentMeans);
        $means = $invoice->paymentMeans[0];
        self::assertSame('30', $means->code);
        self::assertSame('Credit transfer', $means->description);
        self::assertSame('2026000123', $means->remittance);
        self::assertEquals(
            new BankAccount('SK0000000000000000000000', 'Vzorový dodávateľ s.r.o.', 'XXXXSKBX'),
            $means->account,
        );
        self::assertSame($means->account, $invoice->firstBankAccount());

        self::assertCount(1, $invoice->attachments);
        $attachment = $invoice->attachments[0];
        self::assertTrue($attachment->isEmbedded());
        self::assertSame('FV-2026-000123.pdf', $attachment->filename);
        self::assertSame('application/pdf', $attachment->mimeCode);
        self::assertSame('%PDF-1.4 visual copy', $attachment->content());
        self::assertSame(20, $attachment->size());
    }

    public function testReadsACreditNoteThroughItsOwnElementNames(): void
    {
        $result = (new InvoiceReader())->read(self::fixture('sk-credit-note.xml'));
        $note = $result->invoice;

        self::assertSame(Format::UblCreditNote, $result->format);
        self::assertTrue($note->isCreditNote);
        self::assertSame('381', $note->typeCode);
        self::assertSame('2027-02-02', $note->issueDate?->format('Y-m-d'));
        self::assertNull($note->dueDate);
        self::assertSame('2027-02-16', $note->effectiveDueDate()?->format('Y-m-d'));
        self::assertCount(1, $note->precedingInvoices);
        self::assertSame('FV-2026/000123', $note->precedingInvoices[0]->number);
        self::assertSame('2027-01-15', $note->precedingInvoices[0]->issueDate?->format('Y-m-d'));
        self::assertCount(1, $note->lines);
        self::assertDecimal('1', $note->lines[0]->quantity);
        self::assertSame('HUR', $note->lines[0]->unitCode);
    }

    public function testTellsTheDocumentCurrencyVatTotalFromTheTaxCurrencyOne(): void
    {
        // The fixture lists the tax-currency total first, on purpose.
        $note = (new InvoiceReader())->read(self::fixture('sk-credit-note.xml'))->invoice;

        self::assertSame('CZK', $note->taxCurrency);
        self::assertDecimal('11.50', $note->totals->taxAmount);
        self::assertDecimal('290.95', $note->totals->taxAmountInTaxCurrency);
        self::assertCount(1, $note->vatBreakdown);
    }

    public function testKeepsTheBreakdownRowsOfASecondVatTotalAfterTheDocumentOnes(): void
    {
        // Two VAT totals in the invoice currency are not allowed, but the rules that count
        // breakdown rows must see every row, as the official rules do.
        $invoice = (new InvoiceReader())->read(
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
            . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            . '<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode>'
            . '<cac:TaxTotal><cbc:TaxAmount currencyID="EUR">23.00</cbc:TaxAmount>'
            . '<cac:TaxSubtotal><cbc:TaxableAmount currencyID="EUR">100.00</cbc:TaxableAmount><cbc:TaxAmount currencyID="EUR">23.00</cbc:TaxAmount>'
            . '<cac:TaxCategory><cbc:ID>S</cbc:ID><cbc:Percent>23</cbc:Percent></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
            . '<cac:TaxTotal><cbc:TaxAmount currencyID="EUR">0.00</cbc:TaxAmount>'
            . '<cac:TaxSubtotal><cbc:TaxableAmount currencyID="EUR">50.00</cbc:TaxableAmount><cbc:TaxAmount currencyID="EUR">0.00</cbc:TaxAmount>'
            . '<cac:TaxCategory><cbc:ID>Z</cbc:ID><cbc:Percent>0</cbc:Percent></cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>'
            . '</Invoice>',
        )->invoice;

        self::assertSame(['S', 'Z'], \array_map(static fn(VatSubtotal $s): ?string => $s->category, $invoice->vatBreakdown));
        self::assertDecimal('23.00', $invoice->totals->taxAmount);
    }

    public function testUnwrapsAnSbdhEnvelope(): void
    {
        $payload = \preg_replace('/^<\?xml[^>]*\?>\s*/', '', self::fixture('sk-invoice.xml'));
        $wrapped = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <StandardBusinessDocument xmlns="http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader">
              <StandardBusinessDocumentHeader>
                <HeaderVersion>1.0</HeaderVersion>
                <Sender><Identifier Authority="iso6523-actorid-upis">0245:2021234567</Identifier></Sender>
                <Receiver><Identifier Authority="iso6523-actorid-upis">0245:2029876541</Identifier></Receiver>
                <DocumentIdentification><InstanceIdentifier>a1b2-c3</InstanceIdentifier></DocumentIdentification>
              </StandardBusinessDocumentHeader>
              {$payload}
            </StandardBusinessDocument>
            XML;

        $result = (new InvoiceReader())->read($wrapped);

        self::assertSame('FV-2026/000123', $result->invoice->number);
        self::assertEquals(
            new Envelope(
                sender: new Identifier('2021234567', '0245'),
                receiver: new Identifier('2029876541', '0245'),
                instanceId: 'a1b2-c3',
            ),
            $result->envelope,
        );
    }

    public function testReadsTheTermsTheValidatorNeedsBeyondTheBasics(): void
    {
        $invoice = (new InvoiceReader())->read(<<<'XML'
            <Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
                     xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
                     xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
              <cbc:IssueDate>2027-02-02+01:00</cbc:IssueDate>
              <cac:InvoicePeriod>
                <cbc:StartDate>2027-01-01</cbc:StartDate>
                <cbc:DescriptionCode>35</cbc:DescriptionCode>
              </cac:InvoicePeriod>
              <cac:TaxRepresentativeParty>
                <cac:PartyName><cbc:Name>Zástupca s.r.o.</cbc:Name></cac:PartyName>
                <cac:PostalAddress><cac:Country><cbc:IdentificationCode>SK</cbc:IdentificationCode></cac:Country></cac:PostalAddress>
                <cac:PartyTaxScheme>
                  <cbc:CompanyID>SK2120000006</cbc:CompanyID>
                  <cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>
                </cac:PartyTaxScheme>
              </cac:TaxRepresentativeParty>
              <cac:PaymentMeans>
                <cbc:PaymentMeansCode>48</cbc:PaymentMeansCode>
                <cac:CardAccount><cbc:PrimaryAccountNumberID>411111******1111</cbc:PrimaryAccountNumberID></cac:CardAccount>
              </cac:PaymentMeans>
              <cac:InvoiceLine>
                <cbc:ID>1</cbc:ID>
                <cbc:InvoicedQuantity unitCode="C62">10</cbc:InvoicedQuantity>
                <cac:AllowanceCharge>
                  <cbc:ChargeIndicator>false</cbc:ChargeIndicator>
                  <cbc:Amount>5.00</cbc:Amount>
                </cac:AllowanceCharge>
                <cac:Item>
                  <cbc:Name>Kniha</cbc:Name>
                  <cac:OriginCountry><cbc:IdentificationCode>CZ</cbc:IdentificationCode></cac:OriginCountry>
                  <cac:CommodityClassification>
                    <cbc:ItemClassificationCode listID="STI">86101710</cbc:ItemClassificationCode>
                  </cac:CommodityClassification>
                  <cac:CommodityClassification>
                    <cbc:ItemClassificationCode>9999</cbc:ItemClassificationCode>
                  </cac:CommodityClassification>
                  <cac:AdditionalItemProperty>
                    <cbc:Name>Väzba</cbc:Name>
                    <cbc:Value>tvrdá</cbc:Value>
                  </cac:AdditionalItemProperty>
                  <cac:AdditionalItemProperty>
                    <cbc:Name>Farba</cbc:Name>
                  </cac:AdditionalItemProperty>
                </cac:Item>
                <cac:Price>
                  <cbc:PriceAmount>10.00</cbc:PriceAmount>
                  <cbc:BaseQuantity unitCode="C62">1</cbc:BaseQuantity>
                  <cac:AllowanceCharge>
                    <cbc:ChargeIndicator>false</cbc:ChargeIndicator>
                    <cbc:Amount>2.00</cbc:Amount>
                    <cbc:BaseAmount>12.00</cbc:BaseAmount>
                  </cac:AllowanceCharge>
                </cac:Price>
              </cac:InvoiceLine>
            </Invoice>
            XML)->invoice;

        self::assertSame('2027-02-02', $invoice->issueDate?->format('Y-m-d'), 'The timezone suffix of a date is dropped.');
        self::assertSame('35', $invoice->period?->descriptionCode);
        self::assertSame('Zástupca s.r.o.', $invoice->taxRepresentative?->displayName());
        self::assertSame('SK2120000006', $invoice->taxRepresentative->vatId);
        self::assertSame('SK', $invoice->taxRepresentative->address?->countryCode);
        self::assertSame('411111******1111', $invoice->paymentMeans[0]->cardNumber);

        $line = $invoice->lines[0];
        self::assertCount(1, $line->allowancesCharges, 'The price discount is not a line allowance.');
        self::assertDecimal('2.00', $line->priceAllowanceCharge?->amount);
        self::assertDecimal('12.00', $line->priceAllowanceCharge?->baseAmount);
        self::assertFalse($line->priceAllowanceCharge?->isCharge);
        self::assertSame('C62', $line->priceBaseQuantityUnitCode);
        self::assertSame('CZ', $line->originCountry);
        self::assertEquals([new Identifier('86101710', 'STI'), new Identifier('9999')], $line->classifications);
        self::assertEquals([new ItemAttribute('Väzba', 'tvrdá'), new ItemAttribute('Farba')], $line->attributes);
        self::assertNull($invoice->lines[0]->period);
    }

    public function testTheSampleInvoiceHasNoneOfTheRarerTerms(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice.xml'))->invoice;

        self::assertNull($invoice->taxRepresentative);
        self::assertNull($invoice->lines[0]->priceAllowanceCharge);
        self::assertNull($invoice->lines[0]->priceBaseQuantityUnitCode);
        self::assertSame([], $invoice->lines[0]->classifications);
        self::assertSame([], $invoice->lines[0]->attributes);
        self::assertNull($invoice->paymentMeans[0]->cardNumber);
    }

    public function testADocumentWithNothingInItStillReadsAsAnEmptyInvoice(): void
    {
        $invoice = (new InvoiceReader())->read(
            '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>',
        )->invoice;

        self::assertNull($invoice->number);
        self::assertNull($invoice->seller->displayName());
        self::assertNull($invoice->totals->payable);
        self::assertSame([], $invoice->lines);
        self::assertNull($invoice->firstBankAccount());
    }

    /** @return iterable<string, array{string}> */
    public static function documentsThatAreNotInvoices(): iterable
    {
        yield 'a UBL order' => ['<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>'];
        yield 'an Invoice element in no namespace' => ['<Invoice><ID>1</ID></Invoice>'];
        yield 'an Invoice element in a foreign namespace' => ['<Invoice xmlns="urn:example:other"/>'];
        yield 'an envelope with no payload' => [
            '<StandardBusinessDocument xmlns="http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader">'
            . '<StandardBusinessDocumentHeader/></StandardBusinessDocument>',
        ];
    }

    #[DataProvider('documentsThatAreNotInvoices')]
    public function testRefusesDocumentsThatAreNotInvoices(string $xml): void
    {
        $this->expectException(UnsupportedDocumentException::class);

        (new InvoiceReader())->read($xml);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableValues(): iterable
    {
        yield 'amount with a decimal comma' => ['<cbc:PayableAmount>1 234,50</cbc:PayableAmount>', '1 234,50'];
        yield 'date in local notation' => ['<cbc:IssueDate>15.01.2027</cbc:IssueDate>', '15.01.2027'];
        yield 'date that does not exist' => ['<cbc:IssueDate>2027-02-30</cbc:IssueDate>', '2027-02-30'];
    }

    #[DataProvider('unreadableValues')]
    public function testNamesTheValueItCannotRead(string $element, string $value): void
    {
        $xml = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
            . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
            . (\str_contains($element, 'Amount') ? "<cac:LegalMonetaryTotal>{$element}</cac:LegalMonetaryTotal>" : $element)
            . '</Invoice>';

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($value);

        (new InvoiceReader())->read($xml);
    }

    public function testHonoursTheConfiguredSizeLimit(): void
    {
        $this->expectExceptionMessage('larger than the limit');

        (new InvoiceReader(maxBytes: 100))->read(self::fixture('sk-invoice.xml'));
    }

    /** @return iterable<string, array{string}> */
    public static function officialExamples(): iterable
    {
        $files = \glob(self::FIXTURES . '/official/*.xml');
        foreach ($files === false ? [] : $files as $file) {
            yield \basename($file) => [$file];
        }
    }

    /**
     * The official Peppol BIS Billing 3.0 examples (bin/fetch-official-fixtures).
     * They are valid documents, so their own totals must agree with what was read.
     */
    #[DataProvider('officialExamples')]
    public function testReadsTheOfficialPeppolExamplesConsistently(string $file): void
    {
        $invoice = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;

        self::assertNotNull($invoice->number);
        self::assertNotNull($invoice->issueDate);
        self::assertNotNull($invoice->currency);
        self::assertNotNull($invoice->seller->displayName());
        self::assertNotNull($invoice->buyer->displayName());
        self::assertNotNull($invoice->seller->endpoint);
        self::assertNotSame([], $invoice->lines);
        self::assertTotalsAgree($invoice);
    }

    private static function assertTotalsAgree(Invoice $invoice): void
    {
        $totals = $invoice->totals;
        self::assertNotNull($totals->taxExclusive);
        self::assertNotNull($totals->taxInclusive);
        self::assertNotNull($totals->lineNetAmount);

        $lineSum = BigDecimal::zero();
        foreach ($invoice->lines as $line) {
            $lineSum = $lineSum->plus($line->netAmount ?? BigDecimal::zero());
        }
        self::assertTrue($lineSum->isEqualTo($totals->lineNetAmount), 'Sum of line amounts equals BT-106.');

        $taxSum = BigDecimal::zero();
        foreach ($invoice->vatBreakdown as $subtotal) {
            $taxSum = $taxSum->plus($subtotal->taxAmount ?? BigDecimal::zero());
        }
        $tax = $totals->taxAmount ?? BigDecimal::zero();
        self::assertTrue($taxSum->isEqualTo($tax), 'Sum of the VAT breakdown equals BT-110.');
        self::assertTrue(
            $totals->taxExclusive->plus($tax)->isEqualTo($totals->taxInclusive),
            'BT-109 + BT-110 equals BT-112.',
        );
    }

    private static function assertDecimal(string $expected, ?BigDecimal $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected, (string) $actual);
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }
}
