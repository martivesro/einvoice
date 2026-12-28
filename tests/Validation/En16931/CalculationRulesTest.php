<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\En16931;

use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\En16931\CalculationRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalculationRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new CalculationRules();
    }

    public static function violations(): iterable
    {
        yield 'BR-CO-03 VAT point date and its code' => ['BR-CO-03', Edit::invoice([
            'taxPointDate' => V::date('2026-11-30'),
            'period' => new Period(V::date('2026-11-01'), V::date('2026-11-30'), '35'),
        ])];
        yield 'BR-CO-04 line without VAT category' => ['BR-CO-04', Edit::line(0, ['vatCategory' => null])];
        yield 'BR-CO-09 seller VAT identifier without country prefix' => ['BR-CO-09', Edit::seller(['vatId' => '2021234567'])];
        yield 'BR-CO-09 buyer VAT identifier with an unknown prefix' => ['BR-CO-09', Edit::buyer(['vatId' => 'XX2029876541'])];
        yield 'BR-CO-09 tax representative VAT identifier in lower case' => ['BR-CO-09', Edit::invoice([
            'taxRepresentative' => Edit::seller(['vatId' => 'sk2120000006'])->seller,
        ])];
        yield 'BR-CO-09 Greek VAT prefix EL, which the 1.3.17 list dropped' => ['BR-CO-09', Edit::seller(['vatId' => 'EL123456789'])];
        yield 'BR-CO-10 line net total missing' => ['BR-CO-10', Edit::totals(['lineNetAmount' => null])];
        yield 'BR-CO-11 allowance total missing while there are allowances' => ['BR-CO-11', Edit::totals(['allowances' => null, 'taxExclusive' => V::d('305.00')])];
        yield 'BR-CO-13 uses the stated line net total' => ['BR-CO-13', Edit::totals(['lineNetAmount' => V::d('296.00')])];
        yield 'BR-CO-15 total without VAT missing' => ['BR-CO-15', Edit::totals(['taxExclusive' => null])];
        yield 'BR-CO-16 amount due missing' => ['BR-CO-16', Edit::totals(['payable' => null])];
        yield 'BR-CO-17 VAT amount missing' => ['BR-CO-17', Edit::subtotal(0, ['taxAmount' => null])];
        yield 'BR-CO-17 no rate and VAT above half a unit' => ['BR-CO-17', Edit::subtotal(0, ['rate' => null])];
        yield 'BR-CO-26 only a SEPA creditor identifier' => ['BR-CO-26', Edit::seller(['vatId' => null, 'legalId' => null, 'identifiers' => [new Identifier('SK00ZZZ000000000001', 'SEPA')]])];
        yield 'BR-CO-10 line net total off by one cent' => ['BR-CO-10', Edit::totals(['lineNetAmount' => V::d('295.01')])];
        yield 'BR-CO-11 allowance total wrong' => ['BR-CO-11', Edit::totals(['allowances' => V::d('14.00')])];
        yield 'BR-CO-12 charge total wrong' => ['BR-CO-12', Edit::totals(['charges' => V::d('11.00')])];
        yield 'BR-CO-13 total without VAT wrong' => ['BR-CO-13', Edit::totals(['taxExclusive' => V::d('291.00')])];
        yield 'BR-CO-13 allowance not subtracted' => ['BR-CO-13', Edit::totals(['allowances' => null])];
        yield 'BR-CO-14 VAT total differs from the breakdown' => ['BR-CO-14', Edit::totals(['taxAmount' => V::d('66.71')])];
        yield 'BR-CO-15 total with VAT wrong' => ['BR-CO-15', Edit::totals(['taxInclusive' => V::d('356.71')])];
        yield 'BR-CO-16 amount due ignores the prepayment' => ['BR-CO-16', Edit::totals(['payable' => V::d('356.70')])];
        yield 'BR-CO-17 VAT one unit off' => ['BR-CO-17', Edit::subtotal(0, ['taxAmount' => V::d('67.70')])];
        yield 'BR-CO-17 VAT on a zero rate' => ['BR-CO-17', Edit::subtotal(0, ['taxAmount' => V::d('0.50')], V::inCategory('Z'))];
        yield 'BR-CO-18 no VAT breakdown' => ['BR-CO-18', Edit::invoice(['vatBreakdown' => []])];
        yield 'BR-CO-19 empty invoicing period' => ['BR-CO-19', Edit::invoice(['period' => new Period()])];
        yield 'BR-CO-20 empty line period' => ['BR-CO-20', Edit::line(0, ['period' => new Period()])];
        yield 'BR-CO-21 allowance without reason' => ['BR-CO-21', Edit::allowanceCharge(0, ['reason' => null, 'reasonCode' => null])];
        yield 'BR-CO-22 charge without reason' => ['BR-CO-22', Edit::allowanceCharge(1, ['reason' => null, 'reasonCode' => null])];
        yield 'BR-CO-23 line allowance without reason' => ['BR-CO-23', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, V::d('1.00'))]])];
        yield 'BR-CO-24 line charge without reason' => ['BR-CO-24', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, V::d('1.00'))]])];
        yield 'BR-CO-26 seller cannot be identified' => ['BR-CO-26', Edit::seller(['vatId' => null, 'legalId' => null, 'identifiers' => []])];
    }

    /** @return iterable<string, array{Invoice}> */
    public static function acceptedDifferences(): iterable
    {
        yield 'Greek VAT prefix GR' => [Edit::seller(['vatId' => 'GR123456789'])];
        yield 'VAT 99 cents above the rounded product' => [Edit::subtotal(0, ['taxAmount' => V::d('67.69')])];
        yield 'VAT 99 cents below the rounded product' => [Edit::subtotal(0, ['taxAmount' => V::d('65.71')])];
        yield 'rate written with decimals' => [Edit::subtotal(0, ['rate' => V::d('23.00')])];
        yield 'negative amounts of a corrective invoice' => [self::negated()];
        yield 'VAT of a rate that rounds to zero' => [Edit::subtotal(0, ['rate' => V::d('0.4'), 'taxAmount' => V::d('0.49')], V::inCategory('Z'))];
        yield 'VAT of a zero rate below half a cent unit' => [Edit::subtotal(0, ['taxAmount' => V::d('0.49')], V::inCategory('Z'))];
    }

    #[DataProvider('acceptedDifferences')]
    public function testToleratesWhatTheStandardAllows(Invoice $invoice): void
    {
        $report = (new Validator(new CalculationRules()))->validate($invoice);

        self::assertFalse($report->hasRule('BR-CO-09'));
        self::assertFalse($report->hasRule('BR-CO-17'));
    }

    public function testAnInvoicingPeriodWithOnlyAVatDateCodeIsComplete(): void
    {
        $report = (new Validator(new CalculationRules()))->validate(Edit::invoice(['period' => new Period(descriptionCode: '35')]));

        self::assertFalse($report->hasRule('BR-CO-19'));
    }

    public function testTheTotalsAreNotCheckedWithoutTheTotalsGroup(): void
    {
        $invoice = Edit::totals([
            'lineNetAmount' => null, 'allowances' => null, 'charges' => null, 'taxExclusive' => null,
            'taxInclusive' => null, 'prepaid' => null, 'rounding' => null, 'payable' => null,
        ]);
        $report = (new Validator(new CalculationRules()))->validate($invoice);

        foreach (['BR-CO-10', 'BR-CO-11', 'BR-CO-12', 'BR-CO-13', 'BR-CO-16'] as $rule) {
            self::assertFalse($report->hasRule($rule), $rule);
        }
        self::assertTrue($report->hasRule('BR-CO-15'));
    }

    /**
     * BT-110 is optional, and CII leaves it out when no VAT is due (the CEN
     * examples CII_example7 and XRechnung-O, category O): the official CII
     * rules accept that, so a missing VAT total counts as zero.
     */
    public function testAMissingVatTotalCountsAsNoVat(): void
    {
        $invoice = V::inCategory('O');
        self::assertTrue($invoice->totals->taxAmount?->isZero());
        $report = (new Validator(new CalculationRules()))->validate(Edit::totals(['taxAmount' => null], $invoice));

        self::assertFalse($report->hasRule('BR-CO-14'));
        self::assertFalse($report->hasRule('BR-CO-15'));
    }

    /** As in UBL, where no TaxTotal means neither BT-110 nor a breakdown. */
    public function testAMissingVatTotalWithoutABreakdownBreaksBrCo15(): void
    {
        $invoice = Edit::invoice(['vatBreakdown' => []], Edit::totals(['taxAmount' => null], V::inCategory('O')));
        $report = (new Validator(new CalculationRules()))->validate($invoice);

        self::assertTrue($report->hasRule('BR-CO-15'));
    }

    public function testAMissingVatTotalBreaksTheRulesWhenVatIsDue(): void
    {
        $report = (new Validator(new CalculationRules()))->validate(Edit::totals(['taxAmount' => null]));

        self::assertTrue($report->hasRule('BR-CO-14'));
        self::assertTrue($report->hasRule('BR-CO-15'));
    }

    public function testTheAmountDueAppliesTheRoundingAmountOnlyWhenGiven(): void
    {
        $base = V::domestic()->totals;
        self::assertNotNull($base->payable);
        $invoice = Edit::totals(['rounding' => V::d('0.30'), 'payable' => $base->payable->plus(V::d('0.30'))]);

        self::assertFalse((new Validator(new CalculationRules()))->validate($invoice)->hasRule('BR-CO-16'));
    }

    public function testNamesTheExpectedValueInTheMessage(): void
    {
        $report = (new Validator(new CalculationRules()))->validate(Edit::totals(['taxInclusive' => V::d('356.71')]));

        self::assertStringContainsString('356.71', $report->forRule('BR-CO-15')[0]->message);
        self::assertStringContainsString('= 356.70', $report->forRule('BR-CO-15')[0]->message);
        self::assertSame('BT-112', $report->forRule('BR-CO-15')[0]->term);
    }

    private static function negated(): Invoice
    {
        $invoice = V::inCategory('S');

        return Edit::invoice([
            'vatBreakdown' => [new VatSubtotal('S', V::d('23'), V::d('-100.00'), V::d('-23.00'))],
        ], $invoice);
    }
}
