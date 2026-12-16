<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Dk;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\Dk\DanishProfile;
use Martive\EInvoice\Country\Dk\DanishRules;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DanishRulesTest extends TestCase
{
    use ChecksViolations {
        validSamples as private slovakSamples;
    }

    public static function ruleSet(): RuleSet
    {
        return (new DanishProfile())->rules();
    }

    /** @return iterable<string, array{Invoice}> */
    public static function validSamples(): iterable
    {
        yield from self::slovakSamples();
        foreach (DanishInvoices::all() as $name => $invoice) {
            yield 'Danish: ' . $name => [$invoice];
        }
    }

    public static function violations(): iterable
    {
        $dk = DanishInvoices::domestic();

        yield 'DK-R-002 seller without a legal registration identifier' => ['DK-R-002', Edit::seller(['legalId' => null], $dk)];
        yield 'DK-R-002 Danish seller, foreign buyer' => ['DK-R-002', Edit::seller(['legalId' => null], DanishInvoices::toSweden($dk))];

        yield 'DK-R-003 UNSPSC without a version' => ['DK-R-003', Edit::line(0, ['classifications' => [new Identifier('43211503', 'TST')]], $dk)];
        yield 'DK-R-003 UNSPSC in an older version' => ['DK-R-003', Edit::line(0, ['classifications' => [new Identifier('43211503', 'TST', '13.0601')]], $dk)];

        $tax = static fn(?string $reason): AllowanceCharge => new AllowanceCharge(true, BigDecimal::of('120.00'), reasonCode: 'ZZZ', reason: $reason, vatCategory: 'S', vatRate: BigDecimal::of('25'));
        yield 'DK-R-004 document charge ZZZ without a reason' => ['DK-R-004', Edit::invoice(['allowancesCharges' => [$tax(null)]], $dk)];
        yield 'DK-R-004 document charge ZZZ with a plain text' => ['DK-R-004', Edit::invoice(['allowancesCharges' => [$tax('Elafgift')]], $dk)];
        yield 'DK-R-004 document charge ZZZ with a trailing #' => ['DK-R-004', Edit::invoice(['allowancesCharges' => [$tax('Elafgift#')]], $dk)];
        yield 'DK-R-004 document charge ZZZ with five digits' => ['DK-R-004', Edit::invoice(['allowancesCharges' => [$tax('10000')]], $dk)];
        yield 'DK-R-004 line charge ZZZ with a leading #' => ['DK-R-004', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, BigDecimal::of('5.00'), reasonCode: 'ZZZ', reason: '#0010')]], $dk)];

        $means = static fn(PaymentMeans $means): Invoice => Edit::invoice(['paymentMeans' => [$means]], $dk);
        yield 'DK-R-005 credit transfer 30' => ['DK-R-005', $means(new PaymentMeans('30', account: new BankAccount('DK5000400440116243')))];
        yield 'DK-R-005 no code' => ['DK-R-005', $means(new PaymentMeans(account: new BankAccount('DK5000400440116243')))];
        yield 'DK-R-006 code 42 without a registration number' => ['DK-R-006', $means(new PaymentMeans('42', account: new BankAccount('0001234567')))];
        yield 'DK-R-006 code 31 without an account' => ['DK-R-006', $means(new PaymentMeans('31'))];
        yield 'DK-R-007 code 49 without a debited account' => ['DK-R-007', $means(new PaymentMeans('49', mandateId: '12345'))];
        yield 'DK-R-008 code 50 with another card type' => ['DK-R-008', $means(new PaymentMeans('50', remittance: '71#000000000000018', account: new BankAccount('1234567')))];
        yield 'DK-R-008 code 50 with a short account' => ['DK-R-008', $means(new PaymentMeans('50', remittance: '01#', account: new BankAccount('123456')))];
        yield 'DK-R-009 card type 04 with a short payment id' => ['DK-R-009', $means(new PaymentMeans('50', remittance: '04#123456789012345', account: new BankAccount('1234567')))];
        yield 'DK-R-010 code 93 without a payment id' => ['DK-R-010', $means(new PaymentMeans('93', account: new BankAccount('87654321')))];
        yield 'DK-R-010 code 93 with a 7-digit creditor' => ['DK-R-010', $means(new PaymentMeans('93', remittance: '73#', account: new BankAccount('8765432')))];
        yield 'DK-R-011 card type 71 with a 14-digit payment id' => ['DK-R-011', $means(new PaymentMeans('93', remittance: '71#12345678901234', account: new BankAccount('87654321')))];

        yield 'DK-R-013 seller identifier without a scheme' => ['DK-R-013', Edit::seller(['identifiers' => [new Identifier('5790000000005')]], $dk)];
        yield 'DK-R-013 buyer identifier without a scheme' => ['DK-R-013', Edit::buyer(['identifiers' => [new Identifier('KUNDE-17')]], $dk)];
        yield 'DK-R-014 seller legal id without a scheme' => ['DK-R-014', Edit::seller(['legalId' => new Identifier('12345674')], $dk)];
        yield 'DK-R-014 seller legal id as an SE number' => ['DK-R-014', Edit::seller(['legalId' => new Identifier('DK12345674', '0198')], $dk)];
        yield 'DK-R-016 negative credit note' => ['DK-R-016', Edit::totals(['payable' => BigDecimal::of('-10.00')], DanishInvoices::creditNote())];
        yield 'DK-R-017 buyer legal id in another scheme' => ['DK-R-017', Edit::buyer(['legalId' => new Identifier('5790000000005', '0088')], $dk)];
        yield 'DK-R-017 buyer legal id without a scheme' => ['DK-R-017', Edit::buyer(['legalId' => new Identifier('87654311')], $dk)];

    }

    /** @return iterable<string, array{Invoice}> */
    public static function notApplicable(): iterable
    {
        $dk = DanishInvoices::domestic();
        $sweden = DanishInvoices::toSweden($dk);
        $card30 = [new PaymentMeans('30', account: new BankAccount('DK5000400440116243'))];

        yield 'Slovak seller without a legal id' => [Edit::seller(['legalId' => null])];
        yield 'Swedish buyer: payment means 30' => [Edit::invoice(['paymentMeans' => $card30], $sweden)];
        yield 'Swedish buyer: buyer legal id in another scheme' => [Edit::buyer(['legalId' => new Identifier('5560000001', '0007')], $sweden)];
        yield 'Swedish buyer: identifier without a scheme' => [Edit::buyer(['identifiers' => [new Identifier('KUND-17')]], $sweden)];
        yield 'Swedish buyer: negative credit note' => [Edit::totals(['payable' => BigDecimal::of('-10.00')], DanishInvoices::toSweden(DanishInvoices::creditNote()))];
        yield 'credit note: payment means are not checked' => [Edit::invoice(['paymentMeans' => $card30], DanishInvoices::creditNote())];
        yield 'negative invoice (not a credit note)' => [Edit::totals(['payable' => BigDecimal::of('-10.00')], $dk)];
        yield 'UNSPSC in 19.0501' => [Edit::line(0, ['classifications' => [new Identifier('43211503', 'TST', '19.0501')]], $dk)];
        yield 'other classification without a version' => [Edit::line(0, ['classifications' => [new Identifier('86101710', 'STI')]], $dk)];
        // As the official rule reads it: an accepted version on any classification of the line is enough.
        yield 'UNSPSC without a version beside a classification in 26.08.01' => [Edit::line(0, ['classifications' => [
            new Identifier('43211503', 'TST'),
            new Identifier('86101710', 'STI', '26.08.01'),
        ]], $dk)];
        $tax = static fn(string $reason): Invoice => Edit::invoice(['allowancesCharges' => [
            new AllowanceCharge(true, BigDecimal::of('120.00'), reasonCode: 'ZZZ', reason: $reason, vatCategory: 'S', vatRate: BigDecimal::of('25')),
        ]], $dk);
        yield 'ZZZ with a 4-digit category' => [$tax('0010')];
        yield 'ZZZ with a 4-character number' => [$tax('12.5')];
        yield 'ZZZ with a #' => [$tax('0010#Elafgift')];
        yield 'giro 15 with 16 digits' => [Edit::invoice(['paymentMeans' => [new PaymentMeans('50', remittance: '15#1234567890123452', account: new BankAccount('12345678'))]], $dk)];
        yield 'FIK 73 without a payment id' => [Edit::invoice(['paymentMeans' => [new PaymentMeans('93', remittance: '73#', account: new BankAccount('87654321'))]], $dk)];
        yield 'seller in lower case dk is not Danish to the official rules' => [Edit::seller(['legalId' => null, 'address' => new Address(countryCode: 'dk')], $dk)];
    }

    #[DataProvider('notApplicable')]
    public function testLeavesOtherInvoicesAlone(Invoice $invoice): void
    {
        self::assertSame([], \array_map(\strval(...), (new Validator(new DanishRules()))->validate($invoice)->findings));
    }

    public function testEveryDanishRuleIsFatal(): void
    {
        $invoice = Edit::buyer(
            ['legalId' => new Identifier('87654311'), 'identifiers' => [new Identifier('KUNDE-17')]],
            Edit::seller(['legalId' => new Identifier('12345674')], DanishInvoices::domestic()),
        );

        $report = (new Validator(new DanishRules()))->validate($invoice);

        self::assertSame(['DK-R-014', 'DK-R-013', 'DK-R-017'], $report->ruleIds());
        foreach ($report->findings as $finding) {
            self::assertSame(Severity::Fatal, $finding->severity);
        }
        self::assertSame('DK', (new DanishProfile())->countryCode());
    }

    public function testTheDefaultValidatorRunsTheDanishRulesForADanishSeller(): void
    {
        $invoice = Edit::seller(['legalId' => null], DanishInvoices::domestic());

        self::assertTrue(Validator::default()->validate($invoice)->hasRule('DK-R-002'));
        foreach (DanishInvoices::all() as $name => $valid) {
            self::assertSame([], \array_map(\strval(...), Validator::default()->validate($valid)->findings), $name);
        }
    }

    /** @return iterable<string, array{?string, bool}> */
    public static function nonVatTaxReasons(): iterable
    {
        yield 'four digits' => ['0010', true];
        yield 'four digits with spaces around' => [' 0010 ', true];
        yield 'zero' => ['0000', true];
        yield 'a decimal of four characters' => ['12.5', true];
        yield 'an exponent' => ['1e3x', false];
        yield 'negative' => ['-001', false];
        yield 'five digits' => ['10000', false];
        yield 'three digits' => ['010', false];
        yield 'code and text' => ['0010#Elafgift', true];
        yield 'leading #' => ['#Elafgift', false];
        yield 'trailing #' => ['Elafgift#', false];
        yield 'plain text' => ['Elafgift', false];
        yield 'missing' => [null, false];
    }

    #[DataProvider('nonVatTaxReasons')]
    public function testReadsANonVatTaxReasonAsTheOfficialRule(?string $reason, bool $accepted): void
    {
        self::assertSame($accepted, DanishRules::isNonVatTaxReason($reason));
    }
}
