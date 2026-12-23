<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Isdoc;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\Sk\TaxIds;
use Martive\EInvoice\Country\Sk\VariableSymbol;
use Martive\EInvoice\Country\Sk\VariableSymbolSource;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IsdocReaderTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    public function testReadsTheHeader(): void
    {
        $result = (new InvoiceReader())->read(self::fixture());
        $invoice = $result->invoice;

        self::assertSame(Format::Isdoc, $result->format);
        self::assertNull($result->container);
        self::assertFalse($invoice->isCreditNote);
        self::assertSame('380', $invoice->typeCode);
        self::assertSame('FV-2026/000123', $invoice->number);
        self::assertSame('2027-01-15', $invoice->issueDate?->format('Y-m-d'));
        self::assertSame('2027-01-14', $invoice->taxPointDate?->format('Y-m-d'));
        self::assertSame('EUR', $invoice->currency);
        self::assertNull($invoice->taxCurrency);
        self::assertNull($invoice->dueDate);
        self::assertSame('2027-01-29', $invoice->effectiveDueDate()?->format('Y-m-d'));
        self::assertSame(['Ďakujeme za objednávku.'], $invoice->notes);
        self::assertSame('PO-2027-0042', $invoice->orderReference);
        self::assertSame('ZAK-2027-0007', $invoice->salesOrderReference);
        self::assertSame('DL-2027-0031', $invoice->despatchAdviceReference, 'The first delivery note is the despatch advice (BT-16).');
        self::assertNull($invoice->receivingAdviceReference);
        self::assertSame([], $invoice->noteSubjectCodes);
        self::assertNull($invoice->buyerReference);
        self::assertNull($invoice->customizationId);
        self::assertNull($invoice->delivery);
        self::assertSame([], $invoice->allowancesCharges);
    }

    public function testReadsBothPartiesWithTheirSlovakNumbers(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture())->invoice;
        $seller = $invoice->seller;

        self::assertSame('Vzorový dodávateľ s.r.o.', $seller->name);
        self::assertEquals(new Identifier('12345679'), $seller->legalId);
        self::assertSame('SK2021234567', $seller->vatId);
        self::assertSame('2021234567', $seller->taxRegistrationId);
        self::assertSame('Okresný súd Bratislava I, oddiel Sro, vložka 1/B', $seller->legalForm);
        self::assertEquals(
            new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
            $seller->address,
        );
        self::assertEquals(new Contact('Jana Vzorová', '+421900000000', 'fakturacia@dodavatel.example'), $seller->contact);
        self::assertEquals(new TaxIds('12345679', '2021234567', 'SK2021234567'), TaxIds::fromParty($seller));

        self::assertSame('Vzorový odberateľ a.s.', $invoice->buyer->name);
        self::assertEquals(new TaxIds('36000124', '2029876541', 'SK2029876541'), TaxIds::fromParty($invoice->buyer));
    }

    public function testReadsAmountsLinesAndPayment(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture())->invoice;
        $totals = $invoice->totals;

        self::assertNull($totals->lineNetAmount, 'ISDOC has no sum of line amounts; it is not computed.');
        self::assertDecimal('780.00', $totals->taxExclusive);
        self::assertDecimal('147.00', $totals->taxAmount);
        self::assertDecimal('927.00', $totals->taxInclusive);
        self::assertDecimal('100.00', $totals->prepaid);
        self::assertDecimal('827.00', $totals->payable);

        self::assertCount(2, $invoice->vatBreakdown);
        self::assertNull($invoice->vatBreakdown[0]->category);
        self::assertDecimal('23', $invoice->vatBreakdown[0]->rate);
        self::assertDecimal('600.00', $invoice->vatBreakdown[0]->taxableAmount);
        self::assertDecimal('138.00', $invoice->vatBreakdown[0]->taxAmount);

        self::assertCount(2, $invoice->lines);
        $line = $invoice->lines[0];
        self::assertSame('1', $line->id);
        self::assertSame('Konzultácie za január', $line->note);
        self::assertDecimal('12', $line->quantity);
        self::assertSame('HUR', $line->unitCode);
        self::assertDecimal('600.00', $line->netAmount);
        self::assertDecimal('50.00', $line->unitPrice);
        self::assertDecimal('23', $line->vatRate);
        self::assertNull($line->vatCategory);
        self::assertSame('Konzultačné služby', $line->itemName);
        self::assertSame('KONZ-01', $line->sellerItemId);
        self::assertSame('10', $line->orderLineReference);
        self::assertEquals(new Identifier('9780000000002'), $invoice->lines[1]->standardItemId);

        self::assertCount(2, $invoice->paymentMeans);
        $means = $invoice->paymentMeans[0];
        self::assertSame('42', $means->code);
        self::assertSame('2026000123', $means->remittance);
        self::assertSame('2027-01-29', $means->dueDate?->format('Y-m-d'));
        self::assertEquals(new BankAccount('SK0000000000000000000000', null, 'XXXXSKBX'), $means->account);
        self::assertEquals(new BankAccount('9876543210/1100'), $invoice->paymentMeans[1]->account);
        self::assertNull($invoice->paymentMeans[1]->remittance);
        self::assertSame('42', $invoice->paymentMeans[1]->code, 'An alternate bank account is a payment to a bank account.');

        self::assertCount(1, $invoice->attachments);
        self::assertSame('FV-2026-000123.pdf', $invoice->attachments[0]->filename);
        self::assertFalse($invoice->attachments[0]->isEmbedded(), 'A bare ISDOC only names its supplements.');
    }

    public function testTheSlovakHelperFindsTheVariableSymbol(): void
    {
        $symbol = VariableSymbol::fromInvoice((new InvoiceReader())->read(self::fixture())->invoice);

        self::assertNotNull($symbol);
        self::assertSame('2026000123', $symbol->value);
        self::assertSame(VariableSymbolSource::Remittance, $symbol->source);
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function documentTypes(): iterable
    {
        yield '1 invoice' => ['1', '380', false];
        yield '2 credit note' => ['2', '381', true];
        yield '3 debit note' => ['3', '383', false];
        yield '4 proforma invoice' => ['4', null, false];
        yield '5 advance invoice with VAT' => ['5', null, false];
        yield '6 credit note for an advance invoice' => ['6', '381', true];
        yield '7 simplified tax document' => ['7', null, false];
    }

    #[DataProvider('documentTypes')]
    public function testMapsTheDocumentType(string $documentType, ?string $typeCode, bool $isCreditNote): void
    {
        $xml = \str_replace('<DocumentType>1</DocumentType>', "<DocumentType>{$documentType}</DocumentType>", self::fixture());
        $invoice = (new InvoiceReader())->read($xml)->invoice;

        self::assertSame($typeCode, $invoice->typeCode);
        self::assertSame($isCreditNote, $invoice->isCreditNote);
    }

    public function testReadsTheOriginalDocumentOfACreditNote(): void
    {
        $invoice = (new InvoiceReader())->read(self::minimal(
            '<DocumentType>2</DocumentType><ID>DB-2027/0007</ID>'
            . '<OriginalDocumentReferences><OriginalDocumentReference id="R1"><ID>FV-2026/000123</ID>'
            . '<IssueDate>2027-01-15</IssueDate></OriginalDocumentReference></OriginalDocumentReferences>',
        ))->invoice;

        self::assertTrue($invoice->isCreditNote);
        self::assertCount(1, $invoice->precedingInvoices);
        self::assertSame('FV-2026/000123', $invoice->precedingInvoices[0]->number);
        self::assertSame('2027-01-15', $invoice->precedingInvoices[0]->issueDate?->format('Y-m-d'));
    }

    /**
     * An invoice in a foreign currency carries every amount twice; the
     * "...Curr" one is the invoice currency, the plain one the local
     * (tax accounting) currency.
     */
    public function testReadsAForeignCurrencyInvoiceInItsOwnCurrency(): void
    {
        $invoice = (new InvoiceReader())->read(self::minimal(
            '<DocumentType>1</DocumentType><LocalCurrencyCode>CZK</LocalCurrencyCode><ForeignCurrencyCode>EUR</ForeignCurrencyCode>'
            . '<InvoiceLines><InvoiceLine><ID>1</ID><LineExtensionAmountCurr>100.00</LineExtensionAmountCurr>'
            . '<LineExtensionAmount>2500.00</LineExtensionAmount><UnitPrice>2500.00</UnitPrice></InvoiceLine></InvoiceLines>'
            . '<TaxTotal><TaxSubTotal><TaxableAmountCurr>100.00</TaxableAmountCurr><TaxableAmount>2500.00</TaxableAmount>'
            . '<TaxAmountCurr>21.00</TaxAmountCurr><TaxAmount>525.00</TaxAmount><TaxCategory><Percent>21</Percent></TaxCategory></TaxSubTotal>'
            . '<TaxAmountCurr>21.00</TaxAmountCurr><TaxAmount>525.00</TaxAmount></TaxTotal>'
            . '<LegalMonetaryTotal><TaxExclusiveAmount>2500.00</TaxExclusiveAmount><TaxExclusiveAmountCurr>100.00</TaxExclusiveAmountCurr>'
            . '<PayableAmount>3025.00</PayableAmount><PayableAmountCurr>121.00</PayableAmountCurr></LegalMonetaryTotal>',
        ))->invoice;

        self::assertSame('EUR', $invoice->currency);
        self::assertSame('CZK', $invoice->taxCurrency);
        self::assertDecimal('100.00', $invoice->totals->taxExclusive);
        self::assertDecimal('21.00', $invoice->totals->taxAmount);
        self::assertDecimal('525.00', $invoice->totals->taxAmountInTaxCurrency);
        self::assertDecimal('121.00', $invoice->totals->payable);
        self::assertDecimal('100.00', $invoice->vatBreakdown[0]->taxableAmount);
        self::assertDecimal('21.00', $invoice->vatBreakdown[0]->taxAmount);
        self::assertDecimal('100.00', $invoice->lines[0]->netAmount);
        self::assertNull($invoice->lines[0]->unitPrice, 'ISDOC has a unit price in the local currency only.');
    }

    public function testReadsAnAnonymousBuyer(): void
    {
        $invoice = (new InvoiceReader())->read(self::minimal(
            '<DocumentType>7</DocumentType><AnonymousCustomerParty><ID>Z-1</ID><IDScheme>custom</IDScheme></AnonymousCustomerParty>',
        ))->invoice;

        self::assertNull($invoice->buyer->name);
        self::assertEquals([new Identifier('Z-1', 'custom')], $invoice->buyer->identifiers);
    }

    public function testAnIsdocFiveDocumentIsNotRead(): void
    {
        $this->expectExceptionMessage('not a supported invoice');

        (new InvoiceReader())->read('<Invoice xmlns="http://isdoc.cz/namespace/invoice" version="5.2"/>');
    }

    private static function assertDecimal(string $expected, ?BigDecimal $actual): void
    {
        self::assertNotNull($actual);
        self::assertSame($expected, (string) $actual);
    }

    private static function minimal(string $body): string
    {
        return '<Invoice xmlns="http://isdoc.cz/namespace/2013" version="6.0.2">' . $body . '</Invoice>';
    }

    private static function fixture(): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/sk-invoice.isdoc');
    }
}
