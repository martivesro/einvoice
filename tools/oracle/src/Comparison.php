<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Compares the two sides rule by rule.
 *
 * A complete document is compared on every rule either side reported; a
 * unit-test fragment only on the rules its test names, as the official
 * harness does. Only rules this library implements (docs/rules.md) decide the
 * verdict; official rules we do not implement are counted as coverage
 * information. A document is compared only on the rules of the stylesheets
 * for its syntax (UBL or CII).
 *
 * Documents this library wrote get a second check, against the official side
 * alone: a built invoice must break no fatal official rule, and a document
 * read and written back must get the same official verdicts as its source.
 * Our own committed documents (corpora marked "clean") must break no fatal
 * official rule either, whether we implement it or not.
 */
final class Comparison
{
    /** @var list<Mismatch> */
    public array $mismatches = [];
    /** @var list<array{Mismatch, KnownDifference}> */
    public array $allowed = [];
    /** @var list<Mismatch> */
    public array $unexplained = [];
    /** @var list<KnownDifference> entries reduced to their documents that matched nothing */
    public array $unusedAllowances = [];
    /** @var array<string, int> rule => documents in which only the official side checks it */
    public array $notImplemented = [];
    /** @var array<string, int> implemented rule => documents in which the official side fired it */
    public array $officialFirings = [];
    /** @var array<string, int> corpus => documents */
    public array $corpora = [];
    /** @var list<array{string, string, string, string}> document, rule, expected by the test file, official outcome */
    public array $expectationMisses = [];
    /** @var list<array{string, string}> built document, official warning */
    public array $writtenWarnings = [];
    /**
     * @var array<string, list<string>> rewritten document => official rules its source broke and it no longer does,
     *                                  all of them rules we do not implement: syntax the writer cleans up (empty
     *                                  elements, spellings) or terms the model does not carry
     */
    public array $writtenNormalised = [];
    /** @var array<string, list<string>> rewritten document => official rules it breaks, its source being in a syntax nothing official checks */
    public array $writtenUnchecked = [];
    /** Documents this library wrote, and how many of them meet their expectation. */
    public int $written = 0;
    public int $writtenPassing = 0;
    public int $documents = 0;
    public int $agreeing = 0;
    public int $agreeingWithAllowances = 0;
    /** (document, implemented rule) pairs where at least one side fired. */
    public int $verdicts = 0;

    /**
     * @param list<Result>          $results
     * @param array<string, string> $implemented rule => documented severity
     * @param list<KnownDifference> $known
     * @param array<string, list<string>> $owners   rule => the stylesheets that check it
     * @param array<string, string>       $syntaxes stylesheet => the syntax it checks (ubl, cii)
     * @param list<string>                $clean    corpora whose documents must break no fatal official rule
     */
    public static function run(array $results, array $implemented, array $known, array $owners, array $syntaxes, array $clean = []): self
    {
        $comparison = new self();
        $used = [];
        $byId = [];
        foreach ($results as $result) {
            $byId[$result->document->id] = $result;
        }
        foreach ($results as $result) {
            $document = $result->document;
            ++$comparison->documents;
            $comparison->corpora[$document->corpus] = ($comparison->corpora[$document->corpus] ?? 0) + 1;
            $applies = self::applies($owners, $syntaxes, $document->excludedStylesheets(\array_keys($syntaxes)));
            $mismatches = $document->error !== null
                ? [new Mismatch('*', Mismatch::WRITER_EXCEPTION, $document->id, $document->error)]
                : $comparison->compareDocument($result, $implemented, $applies);
            if (\in_array($document->kind, [Corpus::BUILT, Corpus::REWRITTEN], true)) {
                $written = $document->error !== null ? [] : $comparison->checkWritten($result, $byId, $applies, $implemented);
                ++$comparison->written;
                if ($document->error === null && $written === []) {
                    ++$comparison->writtenPassing;
                }
                $mismatches = [...$mismatches, ...$written];
            }
            if (\in_array($document->corpus, $clean, true) && $document->error === null && $result->officialError === null) {
                foreach ($result->official as $rule => $flag) {
                    if ($flag === 'fatal' && $applies($rule, $document->syntax, $result->failed)) {
                        $mismatches[] = new Mismatch($rule, Mismatch::FIXTURE_FATAL, $document->id, 'official: fatal');
                    }
                }
            }
            $comparison->checkExpectations($result);

            $unexplained = 0;
            foreach ($mismatches as $mismatch) {
                $comparison->mismatches[] = $mismatch;
                $cover = null;
                foreach ($known as $index => $difference) {
                    $pattern = $difference->covers($mismatch);
                    if ($pattern !== null) {
                        $cover = $difference;
                        $used[$index][$pattern] = true;
                        break;
                    }
                }
                if ($cover === null) {
                    $comparison->unexplained[] = $mismatch;
                    ++$unexplained;
                } else {
                    $comparison->allowed[] = [$mismatch, $cover];
                }
            }
            if ($mismatches === []) {
                ++$comparison->agreeing;
            } elseif ($unexplained === 0) {
                ++$comparison->agreeingWithAllowances;
            }
        }
        // An entry, or a document listed in it, that covers nothing any more must go.
        foreach ($known as $index => $difference) {
            $stale = \array_values(\array_filter($difference->documents, static fn(string $p): bool => !isset($used[$index][$p])));
            if ($stale !== []) {
                $comparison->unusedAllowances[] = new KnownDifference($difference->rules, $difference->kind, $stale, $difference->reason);
            }
        }
        \ksort($comparison->notImplemented);
        \ksort($comparison->officialFirings);

        return $comparison;
    }

    public function passed(): bool
    {
        return $this->unexplained === [] && $this->unusedAllowances === [];
    }

    /**
     * Whether a rule has an official verdict on a document: some stylesheet for
     * the document's syntax checks it, did not fail on the document and is not
     * excluded by the document's corpus.
     *
     * @param array<string, list<string>> $owners
     * @param array<string, string>       $syntaxes
     * @param list<string>                $excluded stylesheets that give no verdict on the document
     *
     * @return \Closure(string, string, list<string>): bool rule, syntax, failed stylesheets
     */
    private static function applies(array $owners, array $syntaxes, array $excluded): \Closure
    {
        return static function (string $rule, string $syntax, array $failed) use ($owners, $syntaxes, $excluded): bool {
            foreach ($owners[$rule] ?? [] as $stylesheet) {
                if (($syntaxes[$stylesheet] ?? null) === $syntax && !\in_array($stylesheet, $failed, true) && !\in_array($stylesheet, $excluded, true)) {
                    return true;
                }
            }

            return false;
        };
    }

    /**
     * @param array<string, string>                          $implemented
     * @param \Closure(string, string, list<string>): bool $applies
     *
     * @return list<Mismatch>
     */
    private function compareDocument(Result $result, array $implemented, \Closure $applies): array
    {
        $id = $result->document->id;
        $rules = $result->document->scope ?? \array_keys($result->official + $result->ours);
        $mismatches = [];
        if ($result->officialError !== null) {
            $mismatches[] = new Mismatch('*', Mismatch::OFFICIAL_ERROR, $id, $result->officialError);
        }
        // Only rules with an official verdict on this document: right syntax, stylesheet did not fail.
        $rules = \array_values(\array_filter(
            $rules,
            static fn(string $rule): bool => $applies($rule, $result->document->syntax, $result->failed),
        ));
        if ($result->ourError !== null) {
            $mismatches[] = new Mismatch('*', Mismatch::READER_EXCEPTION, $id, $result->ourError);
        }
        foreach ($rules as $rule) {
            $official = $result->official[$rule] ?? null;
            $ours = $result->ours[$rule] ?? null;
            if (!isset($implemented[$rule]) && $ours === null) {
                if ($official !== null) {
                    $this->notImplemented[$rule] = ($this->notImplemented[$rule] ?? 0) + 1;
                }
                continue;
            }
            if ($official !== null) {
                $this->officialFirings[$rule] = ($this->officialFirings[$rule] ?? 0) + 1;
            }
            if ($official === null && $ours === null) {
                continue;
            }
            ++$this->verdicts;
            if ($result->ourError !== null) {
                continue;
            }
            if ($ours === null) {
                $mismatches[] = new Mismatch($rule, Mismatch::FALSE_NEGATIVE, $id, 'official: ' . $official);
            } elseif ($official === null) {
                $mismatches[] = new Mismatch($rule, Mismatch::FALSE_POSITIVE, $id, 'ours: ' . $ours);
            } elseif ($official !== $ours) {
                $mismatches[] = new Mismatch($rule, Mismatch::SEVERITY, $id, \sprintf('official %s, ours %s', $official, $ours));
            }
        }

        return $mismatches;
    }

    /**
     * The official verdict on a document this library wrote. A built invoice
     * must break no fatal rule of the stylesheets for its syntax (warnings are listed); a rewritten document must
     * get the same verdicts as its source on the rules both syntaxes check.
     * Only one change is not a failure: a rule we do not implement that the
     * source broke and the written document no longer does. Those rules are
     * about the XML (empty elements, spellings) or terms the model does not
     * carry, and writing from the model leaves such things out; they are listed.
     *
     * @param array<string, Result>                          $byId
     * @param \Closure(string, string, list<string>): bool $applies
     * @param array<string, string>                          $implemented
     *
     * @return list<Mismatch>
     */
    private function checkWritten(Result $result, array $byId, \Closure $applies, array $implemented): array
    {
        $document = $result->document;
        $mismatches = [];
        if ($document->kind === Corpus::BUILT) {
            foreach ($result->official as $rule => $flag) {
                if (!$applies($rule, $document->syntax, [])) {
                    // A stylesheet for the other syntax: rules such as "no empty elements" match any XML.
                    continue;
                }
                if ($flag === 'fatal') {
                    $mismatches[] = new Mismatch($rule, Mismatch::WRITTEN_FATAL, $document->id, 'official: fatal');
                } else {
                    $this->writtenWarnings[] = [$document->id, $rule];
                }
            }

            return $mismatches;
        }
        $source = $byId[$document->source ?? ''] ?? null;
        if ($source === null || $source->failed !== [] || $result->failed !== []) {
            return [];
        }
        $syntax = $source->document->syntax;
        if ($syntax === Document::OTHER) {
            // Nothing official to compare with (ISDOC): list what the official rules say about the result.
            $this->writtenUnchecked[$document->id] = \array_keys(\array_filter($result->official, static fn(string $flag): bool => $flag === 'fatal'));

            return [];
        }
        $both = static fn(string $rule): bool => $applies($rule, $syntax, []) && $applies($rule, $document->syntax, []);
        $rules = \array_values(\array_filter(\array_keys($source->official + $result->official), $both));
        foreach ($rules as $rule) {
            $before = $source->official[$rule] ?? null;
            $after = $result->official[$rule] ?? null;
            if ($before !== null && $after === null && !isset($implemented[$rule])) {
                $this->writtenNormalised[$document->id][] = $rule;
            } elseif ($before !== $after) {
                $mismatches[] = new Mismatch($rule, Mismatch::WRITTEN_CHANGED, $document->id, \sprintf('source %s, written %s', $before ?? 'passes', $after ?? 'passes'));
            }
        }

        return $mismatches;
    }

    /** Whether the official stylesheets do what the official unit test expects: a check of the harness itself. */
    private function checkExpectations(Result $result): void
    {
        if ($result->failed !== []) {
            return;
        }
        foreach ($result->document->expected as $rule => $expected) {
            $actual = $result->official[$rule] ?? 'success';
            $matches = match ($expected) {
                'success' => $actual === 'success',
                'error' => $actual === 'fatal',
                // An XML Mutate test says only that the rule fires, whatever its flag.
                'fired' => $actual !== 'success',
                default => $actual === $expected,
            };
            if (!$matches) {
                $this->expectationMisses[] = [$result->document->id, $rule, $expected, $actual];
            }
        }
    }
}
