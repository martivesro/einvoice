<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Peppol;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Peppol\PeppolRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PeppolRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new PeppolRules();
    }

    public static function violations(): iterable
    {
        yield 'R001 no business process' => ['PEPPOL-EN16931-R001', Edit::invoice(['profileId' => null])];
        yield 'R002 two notes' => ['PEPPOL-EN16931-R002', Edit::invoice(['notes' => ['a', 'b']])];
        yield 'R003 no buyer or order reference' => ['PEPPOL-EN16931-R003', Edit::invoice(['buyerReference' => null, 'orderReference' => null])];
        yield 'R004 plain EN 16931 specification' => ['PEPPOL-EN16931-R004', Edit::invoice(['customizationId' => 'urn:cen.eu:en16931:2017'])];
        yield 'R004 double colon' => ['PEPPOL-EN16931-R004', Edit::invoice([
            'customizationId' => 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::x',
        ])];
        yield 'R005 VAT currency equal to invoice currency' => ['PEPPOL-EN16931-R005', Edit::invoice(['taxCurrency' => 'EUR'])];
        yield 'R007 unknown business process' => ['PEPPOL-EN16931-R007', Edit::invoice(['profileId' => 'urn:fdc:peppol.eu:2017:poacc:billing:1:1.0'])];
        yield 'R010 no buyer address' => ['PEPPOL-EN16931-R010', Edit::buyer(['endpoint' => null])];
        yield 'R020 no seller address' => ['PEPPOL-EN16931-R020', Edit::seller(['endpoint' => null])];
        yield 'R040 percentage does not give the amount' => ['PEPPOL-EN16931-R040', Edit::line(1, [
            'allowancesCharges' => [new AllowanceCharge(false, V::d('5.03'), V::d('100.00'), V::d('5'), reason: 'x')],
        ])];
        yield 'R040 document level, amount missing' => ['PEPPOL-EN16931-R040', Edit::allowanceCharge(0, [
            'amount' => null, 'baseAmount' => V::d('100.00'), 'percentage' => V::d('15'),
        ])];
        yield 'R041 percentage without base' => ['PEPPOL-EN16931-R041', Edit::allowanceCharge(0, ['percentage' => V::d('5')])];
        yield 'R042 base without percentage' => ['PEPPOL-EN16931-R042', Edit::allowanceCharge(1, ['baseAmount' => V::d('100.00')])];
        yield 'R044 charge on the price' => ['PEPPOL-EN16931-R044', Edit::line(1, ['priceAllowanceCharge' => new AllowanceCharge(true, V::d('2.00'), V::d('12.00'))])];
        yield 'R046 net price is not gross minus discount' => ['PEPPOL-EN16931-R046', Edit::line(1, ['priceAllowanceCharge' => new AllowanceCharge(false, V::d('1.99'), V::d('12.00'))])];
        yield 'R051 no invoice currency' => ['PEPPOL-EN16931-R051', Edit::invoice(['currency' => null])];
        yield 'R055 VAT totals of different sign' => ['PEPPOL-EN16931-R055', Edit::totals(['taxAmountInTaxCurrency' => V::d('-1600.00')], Edit::invoice(['taxCurrency' => 'CZK']))];
        yield 'R061 direct debit without mandate' => ['PEPPOL-EN16931-R061', Edit::payment(['code' => '59'])];
        yield 'R110 line starts before the invoicing period' => ['PEPPOL-EN16931-R110', Edit::line(0, ['period' => new Period(V::date('2026-10-31'), V::date('2026-11-15'))])];
        yield 'R111 line ends after the invoicing period' => ['PEPPOL-EN16931-R111', Edit::line(0, ['period' => new Period(V::date('2026-11-01'), V::date('2026-12-01'))])];
        yield 'R120 line amount three cents off' => ['PEPPOL-EN16931-R120', Edit::line(0, ['netAmount' => V::d('200.03')])];
        yield 'R120 base quantity not applied' => ['PEPPOL-EN16931-R120', Edit::line(0, ['priceBaseQuantity' => V::d('2')])];
        yield 'R121 zero base quantity' => ['PEPPOL-EN16931-R121', Edit::line(1, ['priceBaseQuantity' => V::d('0')])];
        yield 'R130 base quantity in another unit' => ['PEPPOL-EN16931-R130', Edit::line(1, ['priceBaseQuantityUnitCode' => 'KGM'])];
        yield 'CL001 MIME type outside the subset' => ['PEPPOL-EN16931-CL001', Edit::invoice(['attachments' => [new Attachment('A', mimeCode: 'text/xml')]])];
        yield 'CL002 allowance reason code' => ['PEPPOL-EN16931-CL002', Edit::allowanceCharge(0, ['reasonCode' => 'ZZZ'])];
        yield 'CL002 price discount reason code' => ['PEPPOL-EN16931-CL002', Edit::line(1, [
            'priceAllowanceCharge' => new AllowanceCharge(false, V::d('2.00'), V::d('12.00'), reasonCode: 'X'),
        ])];
        yield 'CL003 charge reason code' => ['PEPPOL-EN16931-CL003', Edit::allowanceCharge(1, ['reasonCode' => '100'])];
        yield 'CL006 invoice period description code' => ['PEPPOL-EN16931-CL006', Edit::invoice(['period' => new Period(V::date('2026-11-01'), null, '29')])];
        yield 'R007 another billing process number' => ['PEPPOL-EN16931-R007', Edit::invoice(['profileId' => 'urn:fdc:peppol.eu:2017:poacc:billing:02:1.0'])];
        yield 'R055 VAT accounting currency without its total' => ['PEPPOL-EN16931-R055', Edit::invoice(['taxCurrency' => 'CZK'])];
        yield 'R055 VAT accounting currency without the invoice currency' => ['PEPPOL-EN16931-R055', Edit::totals(
            ['taxAmountInTaxCurrency' => V::d('1600.00')],
            Edit::invoice(['taxCurrency' => 'CZK', 'currency' => null]),
        )];
        yield 'R046 gross price without a discount amount' => ['PEPPOL-EN16931-R046', Edit::line(0, ['priceAllowanceCharge' => new AllowanceCharge(isCharge: false, baseAmount: V::d('100.00'))])];
        yield 'R120 missing quantity counts as one' => ['PEPPOL-EN16931-R120', Edit::line(0, ['quantity' => null])];
        yield 'P0112 German VAT numbers at Slovak addresses' => ['PEPPOL-EN16931-P0112', Edit::buyer(['vatId' => 'DE123456789'], Edit::seller(['vatId' => 'DE987654321'], Edit::invoice(['typeCode' => '326'])))];
        yield 'P0112 corrected invoice from a Slovak address with a foreign VAT number' => ['PEPPOL-EN16931-P0112', Edit::seller(['vatId' => 'CZ12345678'], Edit::invoice(['typeCode' => '384']))];
        yield 'R002 two notes between German VAT numbers at Slovak addresses' => ['PEPPOL-EN16931-R002', Edit::buyer(['vatId' => 'DE123456789'], Edit::seller(['vatId' => 'DE987654321'], Edit::invoice(['notes' => ['a', 'b']])))];
        yield 'CL008 electronic address scheme' => ['PEPPOL-EN16931-CL008', Edit::seller(['endpoint' => new Identifier('2021234567', 'SK:DIC')])];
        yield 'P0100 credit note code on an invoice' => ['PEPPOL-EN16931-P0100', Edit::invoice(['typeCode' => '381'])];
        yield 'P0101 invoice code on a credit note' => ['PEPPOL-EN16931-P0101', Edit::invoice(['typeCode' => '380', 'isCreditNote' => true])];
        $codes = [
            'PEPPOL-EN16931-P0104' => ['VATEX-EU-G', 'E'],
            'PEPPOL-EN16931-P0105' => ['VATEX-EU-O', 'E'],
            'PEPPOL-EN16931-P0106' => ['VATEX-EU-IC', 'E'],
            'PEPPOL-EN16931-P0107' => ['VATEX-EU-AE', 'E'],
            'PEPPOL-EN16931-P0108' => ['VATEX-EU-D', 'AE'],
            'PEPPOL-EN16931-P0109' => ['vatex-eu-f', 'AE'],
            'PEPPOL-EN16931-P0110' => ['VATEX-EU-I', 'AE'],
            'PEPPOL-EN16931-P0111' => ['VATEX-EU-J', 'AE'],
        ];
        foreach ($codes as $rule => [$code, $category]) {
            yield "{$rule} {$code} in category {$category}" => [$rule, Edit::subtotal(0, ['exemptionReasonCode' => $code], V::inCategory($category))];
        }
        yield 'P0112 partial invoice between Slovak parties' => ['PEPPOL-EN16931-P0112', Edit::invoice(['typeCode' => '326'])];
        yield 'P0112 corrected invoice to a Czech buyer' => ['PEPPOL-EN16931-P0112', Edit::buyer(['vatId' => 'CZ12345678'], Edit::invoice(['typeCode' => '384']))];

        $schemes = [
            'PEPPOL-COMMON-R040' => ['0088', '4006381333932'],
            'PEPPOL-COMMON-R041' => ['0192', '123456784'],
            'PEPPOL-COMMON-R042' => ['0184', 'DK1234567'],
            'PEPPOL-COMMON-R043' => ['0208', '0123456748'],
            'PEPPOL-COMMON-R049' => ['0007', '1234567890'],
            'PEPPOL-COMMON-R050' => ['0151', '51824753557'],
            'PEPPOL-COMMON-R052' => ['0096', '123456789'],
            'PEPPOL-COMMON-R053' => ['0198', '12345678'],
            'PEPPOL-COMMON-R054' => ['0106', '1234567'],
            'PEPPOL-COMMON-R055' => ['0190', '1234567890'],
            'PEPPOL-COMMON-R056-1' => ['9944', 'NL123456789'],
            'PEPPOL-COMMON-R057' => ['0217', '12345678901'],
            'PEPPOL-COMMON-R044' => ['0201', 'UFY9M'],
            'PEPPOL-COMMON-R045' => ['0210', 'RSSMRA85T10A56S2'],
            'PEPPOL-COMMON-R047' => ['0211', 'IT01234567890'],
            'PEPPOL-COMMON-R059' => ['0240', '19902212340'],
        ];
        foreach ($schemes as $rule => [$scheme, $value]) {
            yield "{$rule} scheme {$scheme}" => [$rule, Edit::buyer(['identifiers' => [new Identifier($value, $scheme)]])];
        }
        yield 'PEPPOL-COMMON-R040 as an endpoint' => ['PEPPOL-COMMON-R040', Edit::seller(['endpoint' => new Identifier('400638133393', '0088')])];
        yield 'PEPPOL-COMMON-R046 codice fiscale endpoint' => ['PEPPOL-COMMON-R046', Edit::buyer(['endpoint' => new Identifier('RSSMRA85T10', '9907')])];
        yield 'PEPPOL-COMMON-R041 all zeros' => ['PEPPOL-COMMON-R041', Edit::buyer(['identifiers' => [new Identifier('000000000', '0192')]])];
        yield 'PEPPOL-COMMON-R059 type below 20' => ['PEPPOL-COMMON-R059', Edit::buyer(['identifiers' => [new Identifier('19901912340', '0240')]])];
        yield 'PEPPOL-COMMON-R041 as a legal identifier' => ['PEPPOL-COMMON-R041', Edit::seller(['legalId' => new Identifier('123456784', '0192')])];
        yield 'PEPPOL-COMMON-R056-2 Dutch VAT number' => ['PEPPOL-COMMON-R056-2', Edit::buyer(['vatId' => 'NL123456789'])];
        yield 'PEPPOL-COMMON-R058 Luxembourg VAT number' => ['PEPPOL-COMMON-R058', Edit::buyer(['vatId' => 'LU12345614'])];
        yield 'PEPPOL-COMMON-R062 Belgian VAT number' => ['PEPPOL-COMMON-R062', Edit::buyer(['vatId' => 'BE0123456748'])];
    }

    /** @return iterable<string, array{Invoice}> */
    public static function allowedVariants(): iterable
    {
        // The German exceptions look at the postal addresses only, whatever the VAT numbers say.
        $berlin = new Address(street: 'Hauptstraße 1', city: 'Berlin', postalCode: '10115', countryCode: 'DE');
        $german = static fn(Invoice $invoice): Invoice => Edit::buyer(['address' => $berlin], Edit::seller(['address' => $berlin], $invoice));
        yield 'two notes between German parties' => [$german(Edit::invoice(['notes' => ['a', 'b']]))];
        yield 'partial invoice between German parties' => [$german(Edit::invoice(['typeCode' => '326']))];
        yield 'corrected invoice between Slovak parties' => [Edit::invoice(['typeCode' => '384'])];
        yield 'billing with response profile' => [Edit::invoice(['profileId' => 'urn:peppol:bis:billing_with_response'])];
        yield 'French regulated profile' => [Edit::invoice(['profileId' => 'urn:peppol:france:billing:regulated'])];
        yield 'French non-regulated profile' => [Edit::invoice(['profileId' => 'urn:peppol:france:billing:non-regulated'])];
        yield 'corrected invoice between Slovak VAT numbers at Czech addresses' => [Edit::buyer(
            ['address' => new Address(street: 'Na Příkopě 1', city: 'Praha', postalCode: '11000', countryCode: 'CZ')],
            Edit::seller(['address' => new Address(street: 'Václavské nám. 1', city: 'Praha', postalCode: '11000', countryCode: 'CZ')], Edit::invoice(['typeCode' => '384'])),
        )];

        yield 'line amount two cents off' => [Edit::line(0, ['netAmount' => V::d('200.02')])];
        yield 'credit note with credit note code 381' => [Edit::invoice(['typeCode' => '381', 'isCreditNote' => true])];
        yield 'credit note with VAT in another currency of the same sign' => [Edit::totals(['taxAmountInTaxCurrency' => V::d('1600.00')], Edit::invoice(['taxCurrency' => 'CZK']))];
        yield 'mandate given for a direct debit' => [Edit::payment(['code' => '59', 'mandateId' => 'MANDATE-1'])];
        yield 'identifiers in their published formats' => [Edit::buyer([
            'identifiers' => [
                new Identifier('4006381333931', '0088'),
                new Identifier('123456785', '0192'),
                new Identifier('DK12345678', '0184'),
                new Identifier('0123456749', '0208'),
                new Identifier('1234567897', '0007'),
                new Identifier('51824753556', '0151'),
                new Identifier('NL123456789B01', '9944'),
                new Identifier('UFY9MH', '0201'),
                new Identifier('RSSMRA85T10A562S', '0210'),
                new Identifier('12345678901', '0210'),
                new Identifier('IT01234567897', '0211'),
                new Identifier('01234567890', '0211'),
                new Identifier('19902212348', '0240'),
                new Identifier('20012412349', '0240'),
            ],
            'vatId' => 'LU12345613',
        ])];
        yield 'Belgian VAT number' => [Edit::buyer(['vatId' => 'BE0123456749'])];
    }

    #[DataProvider('allowedVariants')]
    public function testAcceptsWhatPeppolAllows(Invoice $invoice): void
    {
        $report = (new Validator(new PeppolRules()))->validate($invoice);

        self::assertSame([], \array_map(\strval(...), $report->findings));
    }

    public function testTheLuxembourgAndBelgianVatFormatsAreOnlyWarnings(): void
    {
        $report = (new Validator(new PeppolRules()))->validate(
            Edit::seller(['vatId' => 'BE0123456748'], Edit::buyer(['vatId' => 'LU12345614'])),
        );

        self::assertTrue($report->isValid());
        self::assertSame(Severity::Warning, $report->forRule('PEPPOL-COMMON-R062')[0]->severity);
        self::assertSame(Severity::Warning, $report->forRule('PEPPOL-COMMON-R058')[0]->severity);
    }

    public function testAnUnknownProfileIsNotHeldToTheProfileTypeCodes(): void
    {
        $report = (new Validator(new PeppolRules()))->validate(Edit::invoice(['profileId' => 'urn:example:other', 'typeCode' => '999']));

        self::assertTrue($report->hasRule('PEPPOL-EN16931-R007'));
        self::assertFalse($report->hasRule('PEPPOL-EN16931-P0100'));
    }

    public function testAGermanPartyIsRecognisedByItsAddressWithoutAVatIdentifier(): void
    {
        $german = new Address(street: 'Hauptstraße 1', city: 'Berlin', postalCode: '10115', countryCode: 'DE');
        $invoice = Edit::buyer(['vatId' => null, 'address' => $german], Edit::seller(['vatId' => null, 'address' => $german], Edit::invoice(['typeCode' => '389'])));

        self::assertFalse((new Validator(new PeppolRules()))->validate($invoice)->hasRule('PEPPOL-EN16931-P0112'));
    }

    public function testTheItalianAndLuxembourgIdentifierFormatsAreOnlyWarnings(): void
    {
        $report = (new Validator(new PeppolRules()))->validate(Edit::buyer(['identifiers' => [
            new Identifier('UFY9M', '0201'),
            new Identifier('RSSMRA85T10', '0210'),
            new Identifier('IT01234567890', '0211'),
            new Identifier('19902212340', '0240'),
        ]]));

        self::assertTrue($report->isValid());
        foreach (['PEPPOL-COMMON-R044', 'PEPPOL-COMMON-R045', 'PEPPOL-COMMON-R047', 'PEPPOL-COMMON-R059'] as $rule) {
            self::assertSame(Severity::Warning, $report->forRule($rule)[0]->severity, $rule);
        }
    }

    public function testScheme9907IsOnlyCheckedOnAnEndpoint(): void
    {
        $report = (new Validator(new PeppolRules()))->validate(Edit::buyer(['identifiers' => [new Identifier('anything', '9907')]]));

        self::assertFalse($report->hasRule('PEPPOL-COMMON-R046'));
    }

    public function testAVatAccountingCurrencyEqualToTheInvoiceCurrencyUsesTheDocumentVatTotal(): void
    {
        // R005 reports the equal currencies; R055 has both totals in the one element and stays quiet.
        $report = (new Validator(new PeppolRules()))->validate(Edit::invoice(['taxCurrency' => 'EUR']));

        self::assertTrue($report->hasRule('PEPPOL-EN16931-R005'));
        self::assertFalse($report->hasRule('PEPPOL-EN16931-R055'));
    }

    public function testWithoutAnInvoiceCurrencyR051ReportsEachAmountOnce(): void
    {
        $price = new AllowanceCharge(isCharge: false, amount: V::d('2.00'), baseAmount: V::d('12.00'));
        $lineCharge = new AllowanceCharge(isCharge: true, amount: V::d('1.00'), baseAmount: V::d('10.00'), percentage: V::d('10'), reason: 'x');
        $invoice = Edit::line(1, ['priceAllowanceCharge' => $price, 'allowancesCharges' => [$lineCharge]], Edit::invoice(['currency' => null]));

        $findings = (new Validator(new PeppolRules()))->validate($invoice)->forRule('PEPPOL-EN16931-R051');

        // In document order; the VAT total in accounting currency (BT-111) is the one amount the rule leaves out.
        self::assertSame([
            'BT-92 document allowance #1', 'BT-99 document charge #2',
            'BT-110 -', 'BT-116 VAT breakdown S 23%', 'BT-117 VAT breakdown S 23%',
            'BT-106 -', 'BT-109 -', 'BT-112 -', 'BT-107 -', 'BT-108 -', 'BT-113 -', 'BT-114 -', 'BT-115 -',
            'BT-131 line 1', 'BT-146 line 1',
            'BT-131 line 2', 'BT-141 line 2, charge #1', 'BT-142 line 2, charge #1', 'BT-146 line 2', 'BT-147 line 2', 'BT-148 line 2',
        ], \array_map(static fn(Finding $f): string => $f->term . ' ' . ($f->location ?? '-'), $findings));
    }

    public function testWithoutAVatBreakdownTheVatTotalIsNotAnAmountOfR051(): void
    {
        // R051 names the VAT total of the TaxTotal that has a breakdown; a bare TaxTotal is not one of its amounts.
        $invoice = Edit::invoice(['currency' => null, 'vatBreakdown' => []]);

        $terms = \array_map(static fn(Finding $f): ?string => $f->term, (new Validator(new PeppolRules()))->validate($invoice)->forRule('PEPPOL-EN16931-R051'));

        self::assertNotContains('BT-110', $terms);
        self::assertContains('BT-112', $terms);
    }

    public function testAnInvoiceCurrencySilencesR051(): void
    {
        self::assertFalse((new Validator(new PeppolRules()))->validate(V::domestic())->hasRule('PEPPOL-EN16931-R051'));
    }

    public function testABaseQuantityOfZeroCountsAsOneInTheLineNetAmount(): void
    {
        $report = (new Validator(new PeppolRules()))->validate(Edit::line(0, ['priceBaseQuantity' => V::d('0')]));

        self::assertTrue($report->hasRule('PEPPOL-EN16931-R121'));
        self::assertFalse($report->hasRule('PEPPOL-EN16931-R120'));
    }

    public function testTheLineNetAmountUsesTheRoundedSumOfItsAllowances(): void
    {
        // Two allowances of 0.005 sum to 0.01; 200.00 - 0.01 = 199.99 matches exactly.
        $allowance = new AllowanceCharge(isCharge: false, amount: V::d('0.005'), reason: 'Discount');
        $invoice = Edit::line(0, ['allowancesCharges' => [$allowance, $allowance], 'netAmount' => V::d('199.99')]);

        self::assertFalse((new Validator(new PeppolRules()))->validate($invoice)->hasRule('PEPPOL-EN16931-R120'));
    }
}
