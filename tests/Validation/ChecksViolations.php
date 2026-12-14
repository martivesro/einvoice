<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The two tests every rule set gets: each valid sample passes all of its
 * rules, and each case of violations() makes the named rule fire.
 */
trait ChecksViolations
{
    abstract public static function ruleSet(): RuleSet;

    /** @return iterable<string, array{string, Invoice}> rule ID => an invoice that breaks it */
    abstract public static function violations(): iterable;

    /** @return iterable<string, array{Invoice}> */
    public static function validSamples(): iterable
    {
        yield 'domestic' => [ValidInvoices::domestic()];
        foreach (ValidInvoices::categories() as $name => [$category]) {
            yield $name => [ValidInvoices::inCategory($category)];
        }
    }

    #[DataProvider('validSamples')]
    public function testAValidInvoicePassesEveryRuleOfTheSet(Invoice $invoice): void
    {
        $report = (new Validator(self::ruleSet()))->validate($invoice);

        self::assertSame([], \array_map(\strval(...), $report->findings));
    }

    #[DataProvider('violations')]
    public function testReportsTheBrokenRule(string $ruleId, Invoice $invoice): void
    {
        $report = (new Validator(self::ruleSet()))->validate($invoice);

        self::assertTrue(
            $report->hasRule($ruleId),
            \sprintf('%s was not reported; the report has: %s', $ruleId, \implode(', ', $report->ruleIds())),
        );
    }
}
