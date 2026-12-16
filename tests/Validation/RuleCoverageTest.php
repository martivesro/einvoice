<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

use Martive\EInvoice\Tests\Country\De\GermanRulesTest;
use Martive\EInvoice\Tests\Country\De\XRechnungRulesTest;
use Martive\EInvoice\Tests\Country\Dk\DanishRulesTest;
use Martive\EInvoice\Tests\Country\Sk\SlovakRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CalculationRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CodeListRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CoreRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\DecimalRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\VatCategoryRulesTest;
use Martive\EInvoice\Tests\Validation\Extra\SanityRulesTest;
use Martive\EInvoice\Tests\Validation\Peppol\PeppolRulesTest;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Keeps docs/rules.md, the rule sets and their tests in step: every rule
 * listed has a test case that breaks it, it fires with the listed severity,
 * and no rule fires in a test without being listed.
 */
final class RuleCoverageTest extends TestCase
{
    /** The rule tests; Messages\MessageTranslatorTest checks the messages of their violations too. */
    public const TESTS = [
        CoreRulesTest::class,
        CalculationRulesTest::class,
        VatCategoryRulesTest::class,
        CodeListRulesTest::class,
        DecimalRulesTest::class,
        PeppolRulesTest::class,
        SlovakRulesTest::class,
        DanishRulesTest::class,
        GermanRulesTest::class,
        XRechnungRulesTest::class,
        SanityRulesTest::class,
    ];

    public function testEveryDocumentedRuleIsBrokenByATestWithTheDocumentedSeverity(): void
    {
        $documented = self::documented();
        $tested = [];
        foreach (self::TESTS as $test) {
            foreach ($test::violations() as $name => [$ruleId, $invoice]) {
                $findings = (new Validator($test::ruleSet()))->validate($invoice)->forRule($ruleId);
                self::assertNotSame([], $findings, $name);
                self::assertArrayHasKey($ruleId, $documented, \sprintf('%s is tested but not in docs/rules.md.', $ruleId));
                self::assertSame($documented[$ruleId], $findings[0]->severity->value, $ruleId);
                $tested[$ruleId] = true;
            }
        }

        self::assertSame([], \array_keys(\array_diff_key($documented, $tested)), 'Documented rules without a failing test case.');
    }

    public function testTheCountInEachSectionMatchesItsTable(): void
    {
        $checked = 0;
        $sections = \preg_split('/^## /m', self::markdown());
        foreach ($sections === false ? [] : $sections as $section) {
            if (\preg_match('/: (\d+) rules\.$/m', $section, $count) === 1) {
                $title = \explode("\n", $section, 2)[0];
                self::assertSame((int) $count[1], \preg_match_all('/^\| `[A-Za-z0-9-]+` \|/m', $section), $title);
                ++$checked;
            }
        }

        self::assertSame(11, $checked);
    }

    /** @return array<string, string> rule ID => severity */
    private static function documented(): array
    {
        \preg_match_all('/^\| `([A-Za-z0-9-]+)` \| (fatal|warning) \|/m', self::markdown(), $matches, \PREG_SET_ORDER);
        $rules = [];
        foreach ($matches as [, $ruleId, $severity]) {
            self::assertArrayNotHasKey($ruleId, $rules, \sprintf('%s is listed twice.', $ruleId));
            $rules[$ruleId] = $severity;
        }

        return $rules;
    }

    private static function markdown(): string
    {
        return (string) \file_get_contents(__DIR__ . '/../../docs/rules.md');
    }
}
