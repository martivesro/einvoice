<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\En16931;

use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\En16931\DecimalRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class DecimalRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new DecimalRules();
    }

    public static function violations(): iterable
    {
        $three = V::d('1.000');
        $totals = [
            'BR-DEC-09' => 'lineNetAmount',
            'BR-DEC-10' => 'allowances',
            'BR-DEC-11' => 'charges',
            'BR-DEC-12' => 'taxExclusive',
            'BR-DEC-13' => 'taxAmount',
            'BR-DEC-14' => 'taxInclusive',
            'BR-DEC-15' => 'taxAmountInTaxCurrency',
            'BR-DEC-16' => 'prepaid',
            'BR-DEC-17' => 'rounding',
            'BR-DEC-18' => 'payable',
        ];
        foreach ($totals as $rule => $property) {
            yield "{$rule} {$property}" => [$rule, Edit::totals([$property => $three])];
        }
        yield 'BR-DEC-01 allowance amount' => ['BR-DEC-01', Edit::allowanceCharge(0, ['amount' => V::d('15.001')])];
        yield 'BR-DEC-02 allowance base amount' => ['BR-DEC-02', Edit::allowanceCharge(0, ['baseAmount' => V::d('150.001')])];
        yield 'BR-DEC-05 charge amount' => ['BR-DEC-05', Edit::allowanceCharge(1, ['amount' => V::d('10.000')])];
        yield 'BR-DEC-06 charge base amount' => ['BR-DEC-06', Edit::allowanceCharge(1, ['baseAmount' => V::d('0.125')])];
        yield 'BR-DEC-19 taxable amount' => ['BR-DEC-19', Edit::subtotal(0, ['taxableAmount' => V::d('290.004')])];
        yield 'BR-DEC-20 VAT amount' => ['BR-DEC-20', Edit::subtotal(0, ['taxAmount' => V::d('66.700')])];
        yield 'BR-DEC-23 line net amount' => ['BR-DEC-23', Edit::line(0, ['netAmount' => V::d('200.005')])];
        yield 'BR-DEC-24 line allowance amount' => ['BR-DEC-24', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, $three, reason: 'x')]])];
        yield 'BR-DEC-25 line allowance base amount' => ['BR-DEC-25', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, V::d('1'), $three, reason: 'x')]])];
        yield 'BR-DEC-27 line charge amount' => ['BR-DEC-27', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, $three, reason: 'x')]])];
        yield 'BR-DEC-28 line charge base amount' => ['BR-DEC-28', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, V::d('1'), $three, reason: 'x')]])];
    }

    public function testLeavesPricesAndQuantitiesUnlimited(): void
    {
        $invoice = Edit::line(0, ['unitPrice' => V::d('99.999999'), 'quantity' => V::d('2.0001')]);

        self::assertCount(0, (new Validator(new DecimalRules()))->validate($invoice));
    }
}
