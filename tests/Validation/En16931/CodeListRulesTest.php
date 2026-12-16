<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\En16931;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\En16931\CodeListRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CodeListRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new CodeListRules();
    }

    public static function violations(): iterable
    {
        yield 'BR-CL-01 unknown type code' => ['BR-CL-01', Edit::invoice(['typeCode' => '999'])];
        yield 'BR-CL-01 credit note code on an invoice' => ['BR-CL-01', Edit::invoice(['typeCode' => '381'])];
        yield 'BR-CL-01 invoice code on a credit note' => ['BR-CL-01', Edit::invoice(['typeCode' => '380', 'isCreditNote' => true])];
        yield 'BR-CL-04 unknown currency' => ['BR-CL-04', Edit::invoice(['currency' => 'EURO'])];
        yield 'BR-CL-05 unknown VAT currency' => ['BR-CL-05', Edit::invoice(['taxCurrency' => 'SKK'])];
        yield 'BR-CL-06 unknown VAT date code' => ['BR-CL-06', Edit::invoice(['period' => new Period(descriptionCode: '5')])];
        yield 'BR-CL-07 unknown invoiced object identifier scheme' => ['BR-CL-07', Edit::invoice(['attachments' => [new Attachment('MER-1', typeCode: '130', idScheme: 'XXA')]])];
        yield 'BR-CL-07 unknown line object identifier scheme' => ['BR-CL-07', Edit::line(0, ['objectId' => 'MER-1', 'objectIdScheme' => 'XXA'])];
        yield 'BR-CL-07 line object scheme without the identifier' => ['BR-CL-07', Edit::line(1, ['objectIdScheme' => 'abt'])];
        yield 'BR-CL-08 unknown note subject code' => ['BR-CL-08', Edit::invoice(['notes' => ['Text'], 'noteSubjectCodes' => [0 => 'XYZ']])];
        yield 'BR-CL-10 unknown seller identifier scheme' => ['BR-CL-10', Edit::seller(['identifiers' => [new Identifier('123', '9999')]])];
        yield 'BR-CL-10 unknown payee identifier scheme' => ['BR-CL-10', Edit::invoice(['payee' => new Party(tradingName: 'P', identifiers: [new Identifier('1', 'XYZ')])])];
        yield 'BR-CL-11 unknown legal identifier scheme' => ['BR-CL-11', Edit::buyer(['legalId' => new Identifier('36000124', '9950')])];
        yield 'BR-CL-13 unknown classification scheme' => ['BR-CL-13', Edit::line(0, ['classifications' => [new Identifier('1', 'XX')]])];
        yield 'BR-CL-14 unknown seller country' => ['BR-CL-14', Edit::seller(['address' => new Address(countryCode: 'SVK')])];
        yield 'BR-CL-14 unknown deliver-to country' => ['BR-CL-14', Edit::invoice(['delivery' => new Delivery(address: new Address(countryCode: 'EU'))])];
        yield 'BR-CL-15 unknown country of origin' => ['BR-CL-15', Edit::line(1, ['originCountry' => 'UK'])];
        yield 'BR-CL-16 unknown payment means' => ['BR-CL-16', Edit::payment(['code' => '99'])];
        yield 'BR-CL-17 unknown breakdown category' => ['BR-CL-17', Edit::subtotal(0, ['category' => 'X'])];
        yield 'BR-CL-18 unknown line category' => ['BR-CL-18', Edit::line(0, ['vatCategory' => 's'])];
        yield 'BR-CL-18 unknown allowance category' => ['BR-CL-18', Edit::allowanceCharge(0, ['vatCategory' => 'A'])];
        yield 'BR-CL-19 unknown allowance reason code' => ['BR-CL-19', Edit::allowanceCharge(0, ['reasonCode' => 'FC'])];
        yield 'BR-CL-19 unknown line allowance reason code' => ['BR-CL-19', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, V::d('0.00'), reasonCode: '1')]])];
        yield 'BR-CL-20 unknown charge reason code' => ['BR-CL-20', Edit::allowanceCharge(1, ['reasonCode' => '95'])];
        yield 'BR-CL-21 unknown item identifier scheme' => ['BR-CL-21', Edit::line(1, ['standardItemId' => new Identifier('4006381333931', 'GTIN')])];
        yield 'BR-CL-22 unknown exemption reason' => ['BR-CL-22', Edit::subtotal(0, ['exemptionReasonCode' => 'VATEX-SK-1'], V::inCategory('E'))];
        yield 'BR-CL-23 unknown unit' => ['BR-CL-23', Edit::line(0, ['unitCode' => 'hours'])];
        yield 'BR-CL-23 unknown base quantity unit' => ['BR-CL-23', Edit::line(1, ['priceBaseQuantityUnitCode' => 'PCS'])];
        yield 'BR-CL-24 unknown MIME code' => ['BR-CL-24', Edit::invoice(['attachments' => [new Attachment('A1', mimeCode: 'application/zip')]])];
        yield 'BR-CL-25 unknown electronic address scheme' => ['BR-CL-25', Edit::buyer(['endpoint' => new Identifier('SK2029876541', '9950X')])];
        yield 'BR-CL-26 unknown delivery location scheme' => ['BR-CL-26', Edit::invoice(['delivery' => new Delivery(locationId: new Identifier('1', 'GLN'))])];
    }

    /** @return iterable<string, array{CodeList, string}> */
    public static function knownCodes(): iterable
    {
        yield 'credit note type' => [CodeList::DocumentType, '381'];
        yield 'invoice type 471' => [CodeList::InvoiceType, '471'];
        yield 'credit note type 503' => [CodeList::CreditNoteType, '503'];
        yield 'EAS scheme EM in the EN 16931 list' => [CodeList::ElectronicAddressScheme, 'EM'];
        yield 'exemption reason whose code was split over two lines' => [CodeList::VatExemptionReason, 'VATEX-EU-I'];
        yield 'exemption reason with a slash' => [CodeList::VatExemptionReason, 'VATEX-ES-IVA23/24'];
        yield 'spreadsheet attachment' => [CodeList::MimeCode, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        yield 'Kosovo' => [CodeList::Country, '1A'];
        yield 'Northern Ireland' => [CodeList::Country, 'XI'];
        yield 'hour' => [CodeList::UnitCode, 'HUR'];
        yield 'package code of Recommendation 21' => [CodeList::UnitCode, 'XBX'];
        yield 'Slovak DIČ address' => [CodeList::ElectronicAddressScheme, '0245'];
        yield 'GTIN' => [CodeList::IcdScheme, '0160'];
        yield 'SEPA credit transfer' => [CodeList::PaymentMeans, '58'];
        yield 'reverse charge' => [CodeList::VatExemptionReason, 'VATEX-EU-AE'];
        yield 'object identifier scheme of the first row' => [CodeList::ObjectIdScheme, 'AAA'];
        yield 'object identifier scheme with two letters' => [CodeList::ObjectIdScheme, 'AC'];
        yield 'object identifier scheme of the last row' => [CodeList::ObjectIdScheme, 'ZZZ'];
        yield 'meter point object identifier' => [CodeList::ObjectIdScheme, 'AWV'];
        yield 'general information note' => [CodeList::TextSubject, 'AAI'];
        yield 'regulatory information note' => [CodeList::TextSubject, 'REG'];
        yield 'mutually defined note' => [CodeList::TextSubject, 'ZZZ'];
    }

    #[DataProvider('knownCodes')]
    public function testKnowsTheCodesInUse(CodeList $list, string $code): void
    {
        self::assertTrue($list->contains($code));
        self::assertFalse($list->contains(\strtolower($code) . '!'));
    }

    public function testPeppolHasANarrowerElectronicAddressListThanEn16931(): void
    {
        self::assertFalse(CodeList::PeppolElectronicAddressScheme->contains('EM'));
        self::assertTrue(CodeList::PeppolElectronicAddressScheme->contains('0245'));
    }

    public function testTheTypeCodeListsOfInvoiceAndCreditNoteAreSeparate(): void
    {
        self::assertFalse(CodeList::InvoiceType->contains('381'));
        self::assertFalse(CodeList::CreditNoteType->contains('380'));
        self::assertTrue(CodeList::InvoiceType->contains('81') && CodeList::CreditNoteType->contains('81'));
    }

    public function testComparesTheExemptionReasonCodeInUpperCase(): void
    {
        $report = (new Validator(new CodeListRules()))->validate(Edit::subtotal(0, ['exemptionReasonCode' => 'vatex-eu-g'], V::inCategory('E')));

        self::assertFalse($report->hasRule('BR-CL-22'));
    }

    public function testTheCodeListsOfObjectSchemesAndNoteSubjectsAreDistinct(): void
    {
        // UNTDID 1153 has AAH, UNTDID 4451 does not; 4451 has REG, 1153 does not.
        self::assertTrue(CodeList::ObjectIdScheme->contains('AAH'));
        self::assertFalse(CodeList::TextSubject->contains('AAH'));
        self::assertFalse(CodeList::ObjectIdScheme->contains('REG'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function objectSchemesNotChecked(): iterable
    {
        yield 'a supporting document with a scheme' => [['attachments' => [new Attachment('A1', idScheme: 'XXA')]]];
        yield 'an invoiced object identifier without a scheme' => [['attachments' => [new Attachment('MER-1', typeCode: '130')]]];
        yield 'a known scheme' => [['attachments' => [new Attachment('MER-1', typeCode: '130', idScheme: 'ABT')]]];
    }

    /**
     * BR-CL-07 applies to the scheme of an object identifier (type code 130) only, as in the official rule.
     *
     * @param array<string, mixed> $changes
     */
    #[DataProvider('objectSchemesNotChecked')]
    public function testChecksOnlyTheSchemesOfObjectIdentifiers(array $changes): void
    {
        $report = (new Validator(new CodeListRules()))->validate(Edit::invoice($changes));

        self::assertFalse($report->hasRule('BR-CL-07'));
    }

    public function testNamesTheNoteWhoseSubjectCodeIsUnknown(): void
    {
        $report = (new Validator(new CodeListRules()))->validate(
            Edit::invoice(['notes' => ['First', 'Second'], 'noteSubjectCodes' => [0 => 'AAI', 1 => 'aai']]),
        );

        $findings = $report->forRule('BR-CL-08');
        self::assertCount(1, $findings);
        self::assertSame('note 2', $findings[0]->location);
    }

    public function testAcceptsTheSepaCreditorIdentifierAsAPartyIdentifier(): void
    {
        $invoice = Edit::seller(['identifiers' => [new Identifier('SK00ZZZ000000000001', 'SEPA')]]);

        self::assertCount(0, (new Validator(new CodeListRules()))->validate($invoice));
    }
}
