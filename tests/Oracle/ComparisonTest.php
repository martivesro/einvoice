<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Tools\Oracle\Comparison;
use Martive\EInvoice\Tools\Oracle\Corpus;
use Martive\EInvoice\Tools\Oracle\Document;
use Martive\EInvoice\Tools\Oracle\KnownDifference;
use Martive\EInvoice\Tools\Oracle\Manifest;
use Martive\EInvoice\Tools\Oracle\Mismatch;
use Martive\EInvoice\Tools\Oracle\Result;
use Martive\EInvoice\Tools\Oracle\RuleCatalogue;
use PHPUnit\Framework\TestCase;

final class ComparisonTest extends TestCase
{
    private const IMPLEMENTED = ['R-1' => 'fatal', 'R-2' => 'fatal', 'R-3' => 'warning'];
    private const OWNERS = ['R-1' => ['cen', 'cen-cii'], 'R-2' => ['cen'], 'R-3' => ['peppol'], 'R-9' => ['cen'], 'R-SYNTAX' => ['peppol']];
    private const SYNTAXES = ['cen' => 'ubl', 'peppol' => 'ubl', 'cen-cii' => 'cii'];

    public function testSortsTheDifferencesByKind(): void
    {
        $comparison = Comparison::run([
            self::documentResult('agree', ['R-1' => 'fatal'], ['R-1' => 'fatal']),
            self::documentResult('missed', ['R-2' => 'fatal'], []),
            self::documentResult('extra', [], ['R-1' => 'fatal']),
            self::documentResult('severity', ['R-3' => 'fatal'], ['R-3' => 'warning']),
            self::documentResult('not-ours', ['R-9' => 'fatal'], []),
        ], self::IMPLEMENTED, [], self::OWNERS, self::SYNTAXES);

        self::assertSame(5, $comparison->documents);
        self::assertSame(2, $comparison->agreeing);
        self::assertSame(
            [
                ['R-2', Mismatch::FALSE_NEGATIVE, 'c/missed'],
                ['R-1', Mismatch::FALSE_POSITIVE, 'c/extra'],
                ['R-3', Mismatch::SEVERITY, 'c/severity'],
            ],
            \array_map(static fn(Mismatch $m): array => [$m->rule, $m->kind, $m->document], $comparison->unexplained),
        );
        self::assertSame(['R-9' => 1], $comparison->notImplemented);
        self::assertFalse($comparison->passed());
    }

    public function testAUnitTestIsComparedOnlyOnTheRulesInItsScope(): void
    {
        $document = new Document('c/unit#1', 'c', Corpus::UNIT, 'd1.xml', ['R-1'], ['R-1' => 'error']);
        $comparison = Comparison::run(
            [new Result($document, ['R-1' => 'fatal', 'R-2' => 'fatal'], null, ['R-1' => 'fatal'], null)],
            self::IMPLEMENTED,
            [],
            self::OWNERS,
            self::SYNTAXES,
        );

        self::assertSame([], $comparison->unexplained);
        self::assertSame([], $comparison->expectationMisses);
        self::assertTrue($comparison->passed());
    }

    public function testAllowedDifferencesPassAndStaleOnesFail(): void
    {
        $known = [
            new KnownDifference(['R-2'], Mismatch::FALSE_NEGATIVE, ['c/missed', 'c/gone'], 'An explanation long enough to count.'),
        ];
        $comparison = Comparison::run([self::documentResult('missed', ['R-2' => 'fatal'], [])], self::IMPLEMENTED, $known, self::OWNERS, self::SYNTAXES);

        self::assertSame([], $comparison->unexplained);
        self::assertSame(1, $comparison->agreeingWithAllowances);
        self::assertCount(1, $comparison->unusedAllowances);
        self::assertSame(['c/gone'], $comparison->unusedAllowances[0]->documents);
        self::assertFalse($comparison->passed());
    }

    public function testADocumentIsComparedOnlyOnTheRulesOfItsSyntax(): void
    {
        // R-3 is a UBL-only (Peppol) rule: ours fires it on a CII document, which nothing official checks for it.
        $cii = new Document('c/cii', 'c', Corpus::DOCUMENTS, 'cii.xml', null, [], Document::CII);
        $comparison = Comparison::run(
            [new Result($cii, ['R-1' => 'fatal'], null, ['R-1' => 'fatal', 'R-3' => 'warning'], null)],
            self::IMPLEMENTED,
            [],
            self::OWNERS,
            self::SYNTAXES,
        );

        self::assertSame([], $comparison->unexplained);
    }

    public function testABuiltInvoiceMustBreakNoFatalOfficialRule(): void
    {
        $comparison = Comparison::run(
            [self::builtResult('fine', ['R-3' => 'warning']), self::builtResult('broken', ['R-9' => 'fatal'])],
            self::IMPLEMENTED,
            [],
            self::OWNERS,
            self::SYNTAXES,
        );

        self::assertSame(2, $comparison->written);
        self::assertSame(1, $comparison->writtenPassing);
        self::assertSame([['written-built/fine', 'R-3']], $comparison->writtenWarnings);
        self::assertSame(
            [['R-9', Mismatch::WRITTEN_FATAL, 'written-built/broken']],
            \array_map(static fn(Mismatch $m): array => [$m->rule, $m->kind, $m->document], $comparison->unexplained),
        );
    }

    public function testACommittedDocumentOfACleanCorpusMayBreakNoFatalOfficialRule(): void
    {
        // R-9 is not ours, so the comparison alone would only count it; R-3 is a warning.
        $results = [self::documentResult('fixture', ['R-9' => 'fatal', 'R-3' => 'warning'], ['R-3' => 'warning'])];

        self::assertSame([], Comparison::run($results, self::IMPLEMENTED, [], self::OWNERS, self::SYNTAXES)->unexplained);
        self::assertSame(
            [['R-9', Mismatch::FIXTURE_FATAL, 'c/fixture']],
            \array_map(
                static fn(Mismatch $m): array => [$m->rule, $m->kind, $m->document],
                Comparison::run($results, self::IMPLEMENTED, [], self::OWNERS, self::SYNTAXES, ['c'])->unexplained,
            ),
        );
    }

    public function testOurCommittedFixturesAreInCleanCorpora(): void
    {
        $clean = Manifest::load(\dirname(__DIR__, 2) . '/tools/oracle/manifest.json')->cleanCorpora();

        self::assertSame(['own-fixtures', 'own-xrechnung'], $clean);
    }

    public function testABuiltCiiInvoiceIsJudgedOnlyByTheStylesheetsForCii(): void
    {
        $document = new Document('written-cii-built/x', 'written-cii-built', Corpus::BUILT, 'x.xml', null, [], Document::CII);
        // R-9 comes from a UBL stylesheet, which matches nothing meaningful in CII; R-1 is also checked by the CII one.
        $comparison = Comparison::run([new Result($document, ['R-1' => 'fatal', 'R-9' => 'fatal'], null, ['R-1' => 'fatal'], null)], self::IMPLEMENTED, [], self::OWNERS, self::SYNTAXES);

        self::assertSame(
            [['R-1', Mismatch::WRITTEN_FATAL]],
            \array_map(static fn(Mismatch $m): array => [$m->rule, $m->kind], $comparison->unexplained),
        );
    }

    public function testARewrittenDocumentKeepsTheVerdictsOfItsSource(): void
    {
        $source = self::documentResult('source', ['R-1' => 'fatal', 'R-SYNTAX' => 'fatal'], ['R-1' => 'fatal']);
        $comparison = Comparison::run(
            [$source, self::rewrittenResult('same', ['R-1' => 'fatal']), self::rewrittenResult('changed', ['R-2' => 'fatal'])],
            self::IMPLEMENTED,
            [],
            self::OWNERS,
            self::SYNTAXES,
        );

        // R-SYNTAX is not ours: that the written document no longer breaks it is listed, not failed.
        self::assertSame(['R-SYNTAX'], $comparison->writtenNormalised['written-rewritten/same']);
        self::assertSame(1, $comparison->writtenPassing);
        $changed = \array_values(\array_filter($comparison->unexplained, static fn(Mismatch $m): bool => $m->kind === Mismatch::WRITTEN_CHANGED));
        self::assertSame(['R-1', 'R-2'], \array_map(static fn(Mismatch $m): string => $m->rule, $changed));
    }

    public function testTheCommittedAllowListAndRuleTableLoad(): void
    {
        $known = KnownDifference::load(__DIR__ . '/../../tools/oracle/known-differences.php');
        $implemented = RuleCatalogue::implemented(__DIR__ . '/../../docs/rules.md');

        self::assertNotSame([], $known);
        self::assertSame('fatal', $implemented['BR-CO-17']);
        self::assertSame('warning', $implemented['PEPPOL-COMMON-R059']);
        self::assertArrayNotHasKey('PEPPOL-EN16931-CL007', $implemented);
        self::assertArrayNotHasKey('MRT-001', $implemented);
    }

    /**
     * @param array<string, string> $official
     * @param array<string, string> $ours
     */
    private static function documentResult(string $name, array $official, array $ours): Result
    {
        return new Result(new Document('c/' . $name, 'c', Corpus::DOCUMENTS, $name . '.xml', null, []), $official, null, $ours, null);
    }

    /**
     * A built document on which our validator agrees with the official one.
     *
     * @param array<string, string> $official
     */
    private static function builtResult(string $name, array $official): Result
    {
        $document = new Document('written-built/' . $name, 'written-built', Corpus::BUILT, $name . '.xml', null, []);

        return new Result($document, $official, null, $official, null);
    }

    /**
     * A document rewritten from c/source; ours fires R-1 like on the source.
     *
     * @param array<string, string> $official
     */
    private static function rewrittenResult(string $name, array $official): Result
    {
        $document = new Document('written-rewritten/' . $name, 'written-rewritten', Corpus::REWRITTEN, $name . '.xml', null, [], Document::UBL, 'c/source');

        return new Result($document, $official, null, ['R-1' => 'fatal'], null);
    }
}
