<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Cii;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Writer\ModelDiff;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The EN 16931 terms the CII reader reads like the UBL reader: VAT point date
 * code (BT-8), invoiced object identifier (BT-18), payment card (BG-18),
 * creditor identifier (BT-90), gross price and price discount (BT-147,
 * BT-148), price base quantity unit (BT-150), item classification (BT-158),
 * country of origin (BT-159) and item attributes (BG-32).
 */
final class CiiReaderTermsTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';
    private const NAMESPACES = 'xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
        . ' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
        . ' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100"';

    /**
     * The same invoice written in both syntaxes reads into the same model,
     * compared strictly, property by property (amount scales included). The
     * one difference is the card network: UBL requires it, CII has no
     * element for it, and it is not an EN 16931 term.
     */
    public function testTheUblAndCiiTwinsCarryingEveryNewTermReadTheSame(): void
    {
        $reader = new InvoiceReader();
        $ubl = $reader->read(self::fixture('sk-invoice-terms.xml'))->invoice;
        $cii = $reader->read(self::fixture('sk-invoice-terms-cii.xml'))->invoice;

        self::assertSame(
            ['$->paymentMeans[0]->cardNetworkId: "VISA" != null'],
            ModelDiff::between($ubl, $cii),
        );
    }

    /** The twins must actually exercise every term this test class is about. */
    public function testTheTwinsCarryEveryNewTerm(): void
    {
        $invoice = (new InvoiceReader())->read(self::fixture('sk-invoice-terms-cii.xml'))->invoice;
        $means = $invoice->paymentMeans[0];
        $line = $invoice->lines[0];

        self::assertSame('35', $invoice->period?->descriptionCode);
        self::assertSame([null, '130'], \array_map(static fn(Attachment $a): ?string => $a->typeCode, $invoice->attachments));
        self::assertSame('ABT', $invoice->attachments[1]->idScheme);
        self::assertSame('1234', $means->cardNumber);
        self::assertSame('Ján Vzorový', $means->cardHolderName);
        self::assertSame('MANDAT-2027-7', $means->mandateId);
        self::assertEquals([new Identifier('SK00ZZZ00000000000000001', 'SEPA')], $invoice->seller->identifiers);
        self::assertNotNull($line->priceAllowanceCharge);
        self::assertSame('5.00', (string) $line->priceAllowanceCharge->amount);
        self::assertSame('55.00', (string) $line->priceAllowanceCharge->baseAmount);
        self::assertSame('HUR', $line->priceBaseQuantityUnitCode);
        self::assertEquals([new Identifier('80101500', 'TST')], $line->classifications);
        self::assertSame('SK', $line->originCountry);
        self::assertEquals([new ItemAttribute('Úroveň', 'Senior')], $line->attributes);
        self::assertCount(2, $invoice->lines[1]->classifications);
        self::assertCount(2, $invoice->lines[1]->attributes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function vatDateCodes(): iterable
    {
        yield 'invoice date' => ['5', '3'];
        yield 'delivery date' => ['29', '35'];
        yield 'payment date' => ['72', '432'];
        yield 'a code outside the list stays as written' => ['99', '99'];
    }

    /** CII codes BT-8 in UNTDID 2475, the model (like UBL) in UNTDID 2005. */
    #[DataProvider('vatDateCodes')]
    public function testReadsTheVatPointDateCodeAsTheUblCode(string $cii, string $model): void
    {
        $invoice = self::read(self::settlement(
            '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:DueDateTypeCode>' . $cii . '</ram:DueDateTypeCode></ram:ApplicableTradeTax>',
        ));

        self::assertEquals(new Period(descriptionCode: $model), $invoice->period);
    }

    public function testAddsTheVatPointDateCodeToTheInvoicingPeriod(): void
    {
        $invoice = self::read(self::settlement(
            '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:DueDateTypeCode> </ram:DueDateTypeCode></ram:ApplicableTradeTax>'
            . '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:DueDateTypeCode>72</ram:DueDateTypeCode></ram:ApplicableTradeTax>'
            . '<ram:BillingSpecifiedPeriod><ram:StartDateTime><udt:DateTimeString format="102">20270101</udt:DateTimeString></ram:StartDateTime></ram:BillingSpecifiedPeriod>',
        ));

        self::assertSame('2027-01-01', $invoice->period?->start?->format('Y-m-d'));
        self::assertNull($invoice->period->end);
        self::assertSame('432', $invoice->period->descriptionCode);
    }

    public function testReadsTheInvoicedObjectIdentifierWithItsScheme(): void
    {
        $invoice = self::read(self::agreement(
            '<ram:AdditionalReferencedDocument><ram:IssuerAssignedID>Tender 7</ram:IssuerAssignedID><ram:TypeCode>50</ram:TypeCode></ram:AdditionalReferencedDocument>'
            . '<ram:AdditionalReferencedDocument><ram:IssuerAssignedID>DR-1</ram:IssuerAssignedID><ram:TypeCode>130</ram:TypeCode>'
            . '<ram:ReferenceTypeCode>AWV</ram:ReferenceTypeCode></ram:AdditionalReferencedDocument>'
            . '<ram:AdditionalReferencedDocument><ram:IssuerAssignedID>Timesheet</ram:IssuerAssignedID><ram:TypeCode>916</ram:TypeCode>'
            . '<ram:ReferenceTypeCode>AWV</ram:ReferenceTypeCode></ram:AdditionalReferencedDocument>',
        ));

        // The tender reference (50, BT-17) is not in the model; a supporting document has no scheme.
        self::assertEquals(
            [new Attachment(id: 'DR-1', typeCode: '130', idScheme: 'AWV'), new Attachment(id: 'Timesheet')],
            $invoice->attachments,
        );
    }

    public function testReadsThePaymentCard(): void
    {
        $invoice = self::read(self::settlement(
            '<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>48</ram:TypeCode>'
            . '<ram:ApplicableTradeSettlementFinancialCard><ram:ID>5678</ram:ID><ram:CardholderName>J. Vzorová</ram:CardholderName></ram:ApplicableTradeSettlementFinancialCard>'
            . '</ram:SpecifiedTradeSettlementPaymentMeans>'
            . '<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>48</ram:TypeCode></ram:SpecifiedTradeSettlementPaymentMeans>',
        ));

        self::assertSame('5678', $invoice->paymentMeans[0]->cardNumber);
        self::assertSame('J. Vzorová', $invoice->paymentMeans[0]->cardHolderName);
        self::assertNull($invoice->paymentMeans[0]->cardNetworkId, 'CII has no card network.');
        self::assertNull($invoice->paymentMeans[1]->cardNumber);
        self::assertNull($invoice->paymentMeans[1]->cardHolderName);
    }

    public function testGivesTheCreditorIdentifierToTheSellerAsUblDoes(): void
    {
        $invoice = self::read(
            self::agreement('<ram:SellerTradeParty><ram:ID>S-1</ram:ID></ram:SellerTradeParty>')
            . self::settlement('<ram:CreditorReferenceID>DE98ZZZ09999999999</ram:CreditorReferenceID>'),
        );

        self::assertEquals([new Identifier('S-1'), new Identifier('DE98ZZZ09999999999', 'SEPA')], $invoice->seller->identifiers);
        self::assertNull($invoice->payee);
    }

    public function testGivesTheCreditorIdentifierToThePayeeWhenThereIsOne(): void
    {
        $invoice = self::read(
            self::agreement('<ram:SellerTradeParty><ram:Name>Predajca</ram:Name></ram:SellerTradeParty>')
            . self::settlement(
                '<ram:CreditorReferenceID>DE98ZZZ09999999999</ram:CreditorReferenceID>'
                . '<ram:PayeeTradeParty><ram:GlobalID schemeID="0088">5790000435968</ram:GlobalID><ram:Name>Faktoring a.s.</ram:Name></ram:PayeeTradeParty>',
            ),
        );

        self::assertSame([], $invoice->seller->identifiers);
        self::assertEquals(
            [new Identifier('5790000435968', '0088'), new Identifier('DE98ZZZ09999999999', 'SEPA')],
            $invoice->payee?->identifiers,
        );
    }

    public function testKeepsTheCreditorIdentifierWhenTheSellerIsMissing(): void
    {
        $invoice = self::read(self::settlement('<ram:CreditorReferenceID>DE98ZZZ09999999999</ram:CreditorReferenceID>'));

        self::assertEquals([new Identifier('DE98ZZZ09999999999', 'SEPA')], $invoice->seller->identifiers);
    }

    /** @return iterable<string, array{string, ?AllowanceCharge}> */
    public static function grossPrices(): iterable
    {
        $discount = '<ram:AppliedTradeAllowanceCharge><ram:ChargeIndicator><udt:Indicator>%s</udt:Indicator></ram:ChargeIndicator>'
            . '<ram:ActualAmount>1.50</ram:ActualAmount></ram:AppliedTradeAllowanceCharge>';

        yield 'gross price and discount' => [
            '<ram:GrossPriceProductTradePrice><ram:ChargeAmount>11.50</ram:ChargeAmount>' . \sprintf($discount, 'false') . '</ram:GrossPriceProductTradePrice>',
            new AllowanceCharge(false, amount: BigDecimal::of('1.50'), baseAmount: BigDecimal::of('11.50')),
        ];
        yield 'a charge on the price is read as written, for the rules to report' => [
            '<ram:GrossPriceProductTradePrice><ram:ChargeAmount>11.50</ram:ChargeAmount>' . \sprintf($discount, 'true') . '</ram:GrossPriceProductTradePrice>',
            new AllowanceCharge(true, amount: BigDecimal::of('1.50'), baseAmount: BigDecimal::of('11.50')),
        ];
        yield 'gross price alone' => [
            '<ram:GrossPriceProductTradePrice><ram:ChargeAmount>10</ram:ChargeAmount></ram:GrossPriceProductTradePrice>',
            new AllowanceCharge(false, baseAmount: BigDecimal::of('10')),
        ];
        yield 'no gross price' => ['', null];
    }

    #[DataProvider('grossPrices')]
    public function testReadsTheGrossPriceAndPriceDiscountAsUblHoldsThem(string $gross, ?AllowanceCharge $expected): void
    {
        $line = self::read(self::line(
            '<ram:SpecifiedLineTradeAgreement>' . $gross
            . '<ram:NetPriceProductTradePrice><ram:ChargeAmount>10</ram:ChargeAmount><ram:BasisQuantity unitCode="KGM">1</ram:BasisQuantity></ram:NetPriceProductTradePrice>'
            . '</ram:SpecifiedLineTradeAgreement>',
        ))->lines[0];

        self::assertSame([], ModelDiff::between($expected, $line->priceAllowanceCharge));
        self::assertSame('KGM', $line->priceBaseQuantityUnitCode);
        self::assertSame('10', (string) $line->unitPrice);
    }

    public function testReadsItemClassificationsOriginAndAttributes(): void
    {
        $line = self::read(self::line(
            '<ram:SpecifiedTradeProduct><ram:Name>Tovar</ram:Name>'
            . '<ram:ApplicableProductCharacteristic><ram:Description>Farba</ram:Description><ram:Value>modrá</ram:Value></ram:ApplicableProductCharacteristic>'
            . '<ram:ApplicableProductCharacteristic><ram:Description>Veľkosť</ram:Description></ram:ApplicableProductCharacteristic>'
            . '<ram:DesignatedProductClassification><ram:ClassCode listID="STI" listVersionID="2">1234</ram:ClassCode></ram:DesignatedProductClassification>'
            . '<ram:DesignatedProductClassification><ram:ClassCode>99</ram:ClassCode></ram:DesignatedProductClassification>'
            . '<ram:DesignatedProductClassification><ram:ClassCode listID="HS"> </ram:ClassCode></ram:DesignatedProductClassification>'
            . '<ram:OriginTradeCountry><ram:ID>AT</ram:ID></ram:OriginTradeCountry>'
            . '</ram:SpecifiedTradeProduct>',
        ))->lines[0];

        self::assertEquals([new Identifier('1234', 'STI'), new Identifier('99')], $line->classifications);
        self::assertSame('AT', $line->originCountry);
        self::assertEquals([new ItemAttribute('Farba', 'modrá'), new ItemAttribute('Veľkosť', null)], $line->attributes);
    }

    public function testALineWithoutTheNewTermsLeavesThemEmpty(): void
    {
        $line = self::read(self::line('<ram:SpecifiedTradeProduct><ram:Name>Tovar</ram:Name></ram:SpecifiedTradeProduct>'))->lines[0];

        self::assertNull($line->priceAllowanceCharge);
        self::assertNull($line->priceBaseQuantityUnitCode);
        self::assertSame([], $line->classifications);
        self::assertNull($line->originCountry);
        self::assertSame([], $line->attributes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function rulesNowCheckedOnCii(): iterable
    {
        yield 'BR-CO-03: VAT point date and its code' => [
            self::settlement(
                '<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode>'
                . '<ram:TaxPointDate><udt:DateString format="102">20270114</udt:DateString></ram:TaxPointDate>'
                . '<ram:DueDateTypeCode>5</ram:DueDateTypeCode></ram:ApplicableTradeTax>',
            ),
            'BR-CO-03',
        ];
        yield 'BR-CL-06: VAT point date code' => [
            self::settlement('<ram:ApplicableTradeTax><ram:TypeCode>VAT</ram:TypeCode><ram:DueDateTypeCode>99</ram:DueDateTypeCode></ram:ApplicableTradeTax>'),
            'BR-CL-06',
        ];
        yield 'BR-51: complete card number' => [
            self::settlement(
                '<ram:SpecifiedTradeSettlementPaymentMeans><ram:TypeCode>48</ram:TypeCode>'
                . '<ram:ApplicableTradeSettlementFinancialCard><ram:ID>4111111111111111</ram:ID></ram:ApplicableTradeSettlementFinancialCard>'
                . '</ram:SpecifiedTradeSettlementPaymentMeans>',
            ),
            'BR-51',
        ];
        yield 'BR-28: negative gross price' => [
            self::line('<ram:SpecifiedLineTradeAgreement><ram:GrossPriceProductTradePrice><ram:ChargeAmount>-1</ram:ChargeAmount></ram:GrossPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>'),
            'BR-28',
        ];
        yield 'BR-65: classification without scheme' => [
            self::line('<ram:SpecifiedTradeProduct><ram:DesignatedProductClassification><ram:ClassCode>1</ram:ClassCode></ram:DesignatedProductClassification></ram:SpecifiedTradeProduct>'),
            'BR-65',
        ];
        yield 'BR-CL-13: classification scheme' => [
            self::line('<ram:SpecifiedTradeProduct><ram:DesignatedProductClassification><ram:ClassCode listID="XX1">1</ram:ClassCode></ram:DesignatedProductClassification></ram:SpecifiedTradeProduct>'),
            'BR-CL-13',
        ];
        yield 'BR-CL-15: country of origin' => [
            self::line('<ram:SpecifiedTradeProduct><ram:OriginTradeCountry><ram:ID>XX</ram:ID></ram:OriginTradeCountry></ram:SpecifiedTradeProduct>'),
            'BR-CL-15',
        ];
        yield 'BR-54: attribute without value' => [
            self::line('<ram:SpecifiedTradeProduct><ram:ApplicableProductCharacteristic><ram:Description>Farba</ram:Description></ram:ApplicableProductCharacteristic></ram:SpecifiedTradeProduct>'),
            'BR-54',
        ];
        yield 'BR-CL-23: price base quantity unit' => [
            self::line('<ram:SpecifiedLineTradeAgreement><ram:NetPriceProductTradePrice><ram:ChargeAmount>1</ram:ChargeAmount><ram:BasisQuantity unitCode="XYZ1">1</ram:BasisQuantity></ram:NetPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>'),
            'BR-CL-23',
        ];
    }

    /** The validator checks the model, so reading a term is what makes its rules apply to CII input. */
    #[DataProvider('rulesNowCheckedOnCii')]
    public function testTheRulesOfTheNewTermsFireOnCiiInput(string $body, string $ruleId): void
    {
        $report = Validator::en16931()->validate(self::read($body));

        self::assertTrue($report->hasRule($ruleId), \implode(', ', $report->ruleIds()));
    }

    private static function read(string $transaction): Invoice
    {
        return (new InvoiceReader())->read(
            '<rsm:CrossIndustryInvoice ' . self::NAMESPACES . '><rsm:SupplyChainTradeTransaction>'
            . $transaction
            . '</rsm:SupplyChainTradeTransaction></rsm:CrossIndustryInvoice>',
        )->invoice;
    }

    private static function line(string $content): string
    {
        return '<ram:IncludedSupplyChainTradeLineItem>'
            . '<ram:AssociatedDocumentLineDocument><ram:LineID>1</ram:LineID></ram:AssociatedDocumentLineDocument>'
            . $content
            . '</ram:IncludedSupplyChainTradeLineItem>';
    }

    private static function agreement(string $content): string
    {
        return '<ram:ApplicableHeaderTradeAgreement>' . $content . '</ram:ApplicableHeaderTradeAgreement>';
    }

    private static function settlement(string $content): string
    {
        return '<ram:ApplicableHeaderTradeSettlement>' . $content . '</ram:ApplicableHeaderTradeSettlement>';
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }
}
