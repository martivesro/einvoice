<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Extra;

use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SanityRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new SanityRules(today: V::date(V::TODAY));
    }

    public static function violations(): iterable
    {
        yield 'MRT-001 issued next year' => ['MRT-001', Edit::invoice(['issueDate' => V::date('2027-12-14'), 'dueDate' => null])];
        yield 'MRT-002 due before issued' => ['MRT-002', Edit::invoice(['dueDate' => V::date('2026-12-13')])];
        yield 'MRT-003 IBAN with a typo' => ['MRT-003', Edit::payment(['account' => new BankAccount('SK3112000000198742637542')])];
        yield 'MRT-003 IBAN with spaces and a typo' => ['MRT-003', Edit::payment(['code' => '58', 'account' => new BankAccount('SK31 1200 0000 1987 4263 7542')])];
        yield 'MRT-004 seller IČO check digit' => ['MRT-004', Edit::seller(['legalId' => new Identifier('12345678', '0158')])];
        yield 'MRT-005 buyer IČ DPH not divisible by 11' => ['MRT-005', Edit::buyer(['vatId' => 'SK2029876542'])];
        yield 'MRT-006 buyer address is not a DIČ' => ['MRT-006', Edit::buyer(['endpoint' => new Identifier('SK2029876541', '0245')])];
    }

    /** @return iterable<string, array{Invoice}> */
    public static function plausibleInvoices(): iterable
    {
        yield 'issued a week ahead' => [Edit::invoice(['issueDate' => V::date('2026-12-21'), 'dueDate' => V::date('2026-12-21')])];
        yield 'due the day it is issued' => [Edit::invoice(['dueDate' => V::date(V::TODAY)])];
        yield 'local account number, not an IBAN' => [Edit::payment(['account' => new BankAccount('2600000001/1100')])];
        yield 'IBAN typo on a card payment' => [Edit::payment(['code' => '48', 'account' => new BankAccount('SK3112000000198742637542')])];
        yield 'no issue date at all' => [Edit::invoice(['issueDate' => null])];
    }

    #[DataProvider('plausibleInvoices')]
    public function testStaysQuietOnPlausibleInvoices(Invoice $invoice): void
    {
        self::assertCount(0, (new Validator(self::ruleSet()))->validate($invoice));
    }

    public function testUsesTheCurrentDateWhenNoneIsGiven(): void
    {
        $tomorrow = new \DateTimeImmutable('tomorrow', new \DateTimeZone('UTC'));
        $farAhead = $tomorrow->modify('+1 year');

        self::assertFalse((new Validator(new SanityRules()))->validate(Edit::invoice(['issueDate' => $tomorrow, 'dueDate' => null]))->hasRule('MRT-001'));
        self::assertTrue((new Validator(new SanityRules()))->validate(Edit::invoice(['issueDate' => $farAhead, 'dueDate' => null]))->hasRule('MRT-001'));
    }

    public function testEverySanityFindingIsAWarning(): void
    {
        $report = (new Validator(self::ruleSet()))->validate(Edit::invoice(['dueDate' => V::date('2020-01-01')]));

        self::assertTrue($report->isValid());
        self::assertCount(1, $report->warnings());
    }
}
