<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Messages;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Tests\Country\Dk\DanishRulesTest;
use Martive\EInvoice\Tests\Country\Sk\SlovakRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CalculationRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CodeListRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\CoreRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\DecimalRulesTest;
use Martive\EInvoice\Tests\Validation\En16931\VatCategoryRulesTest;
use Martive\EInvoice\Tests\Validation\Extra\SanityRulesTest;
use Martive\EInvoice\Tests\Validation\Peppol\PeppolRulesTest;
use Martive\EInvoice\Tools\Oracle\Variants;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Pins the English text of every finding: rule, severity, term, location and
 * message, for every invoice of the rule tests, our fixtures, the oracle
 * variants and the built invoices. The file was written before messages moved
 * into the catalogues, so it shows that Finding::$message did not change.
 *
 * Changing an English message on purpose: run the test with
 * EINVOICE_WRITE_MESSAGES=1 to rewrite the file, and check the diff.
 */
final class EnglishMessagesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';
    private const FILE = __DIR__ . '/english-messages.txt';

    public function testEveryFindingHasTheEnglishTextItHadBeforeTheCatalogues(): void
    {
        $actual = \implode("\n", self::lines()) . "\n";
        if (\getenv('EINVOICE_WRITE_MESSAGES') === '1') {
            \file_put_contents(self::FILE, $actual);
        }

        self::assertFileExists(self::FILE);
        self::assertSame(
            (string) \file_get_contents(self::FILE),
            $actual,
            'The English text of a finding changed. If that is intended (a new rule, test case, fixture or variant, or a reworded message), '
            . 'rewrite the file with EINVOICE_WRITE_MESSAGES=1 vendor/bin/phpunit --filter EnglishMessagesTest and review the diff.',
        );
    }

    /**
     * One line per finding: source, rule, severity, term, location, message, tab-separated.
     *
     * @return list<string>
     */
    public static function lines(): array
    {
        $lines = [];
        foreach (self::invoices() as $source => $invoice) {
            foreach (self::validator()->validate($invoice) as $finding) {
                $lines[] = \implode("\t", [
                    $source,
                    $finding->ruleId,
                    $finding->severity->value,
                    $finding->term ?? '-',
                    $finding->location ?? '-',
                    $finding->message,
                ]);
            }
        }

        return $lines;
    }

    /**
     * Every invoice the messages are pinned for, by a name for the source.
     *
     * @return iterable<string, Invoice>
     */
    public static function invoices(): iterable
    {
        // The invoice providers of the rule tests, case by case.
        $providers = [
            'CoreRulesTest::violations' => CoreRulesTest::violations(),
            'CoreRulesTest::validSamples' => CoreRulesTest::validSamples(),
            'CalculationRulesTest::violations' => CalculationRulesTest::violations(),
            'CalculationRulesTest::acceptedDifferences' => CalculationRulesTest::acceptedDifferences(),
            'VatCategoryRulesTest::violations' => VatCategoryRulesTest::violations(),
            'CodeListRulesTest::violations' => CodeListRulesTest::violations(),
            'CodeListRulesTest::objectSchemesNotChecked' => CodeListRulesTest::objectSchemesNotChecked(),
            'DecimalRulesTest::violations' => DecimalRulesTest::violations(),
            'PeppolRulesTest::violations' => PeppolRulesTest::violations(),
            'PeppolRulesTest::allowedVariants' => PeppolRulesTest::allowedVariants(),
            'SlovakRulesTest::violations' => SlovakRulesTest::violations(),
            'SlovakRulesTest::notDomestic' => SlovakRulesTest::notDomestic(),
            'DanishRulesTest::violations' => DanishRulesTest::violations(),
            'DanishRulesTest::notApplicable' => DanishRulesTest::notApplicable(),
            'SanityRulesTest::violations' => SanityRulesTest::violations(),
            'SanityRulesTest::plausibleInvoices' => SanityRulesTest::plausibleInvoices(),
        ];
        foreach ($providers as $provider => $cases) {
            foreach ($cases as $name => $arguments) {
                foreach ($arguments as $argument) {
                    if ($argument instanceof Invoice) {
                        yield $provider . '/' . $name => $argument;
                    }
                }
            }
        }
        $reader = new InvoiceReader();
        $fixtures = \glob(self::ROOT . '/tests/fixtures/*.{xml,isdoc}', \GLOB_BRACE);
        $fixtures = $fixtures === false ? [] : $fixtures;
        \sort($fixtures);
        foreach ($fixtures as $path) {
            yield 'fixture/' . \basename($path) => $reader->read((string) \file_get_contents($path))->invoice;
        }
        $sample = (string) \file_get_contents(self::ROOT . '/tests/fixtures/sk-invoice.xml');
        foreach (Variants::load(self::ROOT . '/tools/oracle/corpus/variants.php') as $name => $edits) {
            yield 'variant/' . $name => $reader->read(Variants::apply($sample, $edits, $name))->invoice;
        }
        foreach (BuiltInvoices::all() as $name => $invoice) {
            yield 'built/' . $name => $invoice;
        }
    }

    private static function validator(): Validator
    {
        // A fixed "today", so that MRT-001 does not depend on the day the test runs.
        return Validator::default()->with(new SanityRules(today: new \DateTimeImmutable('2026-12-16', new \DateTimeZone('UTC'))));
    }
}
