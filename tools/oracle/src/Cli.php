<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * bin/oracle: compare this library's validator with the official EN 16931
 * and Peppol BIS Billing 3.0 Schematron on the official test documents.
 *
 *   bin/oracle fetch    download and verify the pinned artefacts (var/oracle/cache)
 *   bin/oracle run      validate every test document with both sides (var/oracle/results.json)
 *   bin/oracle report   compare, print the summary, exit 1 on an unexplained difference
 *   bin/oracle          all three
 */
final readonly class Cli
{
    private Paths $paths;

    public function __construct(string $root)
    {
        $this->paths = new Paths($root);
    }

    /** @param array<mixed> $argv the command line, as in $_SERVER['argv'] */
    public function main(array $argv): int
    {
        $argv = \array_values(\array_filter($argv, \is_string(...)));
        $command = $argv[1] ?? 'all';
        $verbose = \in_array('-v', $argv, true) || \in_array('--verbose', $argv, true);
        try {
            return match ($command) {
                'fetch' => $this->fetch(),
                'run' => $this->run(),
                'report' => $this->report($verbose),
                'all' => $this->fetch() + $this->run() + $this->report($verbose),
                'help', '-h', '--help' => $this->help(),
                default => throw new OracleException(\sprintf('Unknown command "%s"; try bin/oracle help.', $command)),
            };
        } catch (OracleException $e) {
            \fwrite(\STDERR, 'oracle: ' . $e->getMessage() . "\n");

            return 2;
        }
    }

    private function help(): int
    {
        echo "Usage: bin/oracle [fetch|run|report|all] [-v]\nSee docs/oracle.md.\n";

        return 0;
    }

    private function fetch(): int
    {
        (new Fetcher($this->paths, $this->manifest(), self::log(...)))->fetchAll();

        return 0;
    }

    private function run(): int
    {
        $started = \microtime(true);
        $manifest = $this->manifest();
        if (!(new Fetcher($this->paths, $manifest, self::log(...)))->isComplete()) {
            throw new OracleException('The artefacts are not downloaded yet; run bin/oracle fetch.');
        }
        $saxon = new Saxon($this->paths, $manifest, self::log(...));
        $saxon->prepareStylesheets();
        $documents = (new Corpus($this->paths, $manifest))->extract();
        self::log(\sprintf('validate %d documents with the official stylesheets (%s)', \count($documents), \implode(', ', \array_keys($manifest->stylesheets))));
        $problems = $saxon->validateAll();
        foreach ($problems as $stylesheet => $log) {
            self::log(\sprintf('Saxon reported problems with %s; affected documents count as official errors:%s%s', $stylesheet, "\n", self::tail($log)));
        }
        $official = \microtime(true);

        $ours = new OurValidator();
        $results = [];
        foreach ($documents as $document) {
            if ($document->file === '') {
                // Nothing was written (see the document's error): no verdict on either side.
                $results[] = (new Result($document, [], null, [], null))->toArray();
                continue;
            }
            $fired = [];
            $failed = [];
            $excluded = $document->excludedStylesheets(\array_keys($manifest->stylesheets));
            foreach ($manifest->stylesheets as $stylesheet => $definition) {
                if (\in_array($stylesheet, $excluded, true)) {
                    // Not a rule set of the specification this corpus's documents claim.
                    continue;
                }
                if ($definition['syntax'] !== $document->syntax) {
                    // A stylesheet for the other syntax: rules without a syntax-specific context (Peppol's
                    // "no empty elements") would fire on the wrong document and count for rules both share.
                    continue;
                }
                $svrl = @\file_get_contents($this->paths->svrl($stylesheet) . '/' . $document->file);
                if ($svrl === false || \trim($svrl) === '') {
                    // No output, or the empty file Saxon leaves when the transformation fails.
                    $failed[] = $stylesheet;
                    continue;
                }
                foreach (Svrl::firedRules($svrl) as $rule => $flag) {
                    if (!isset($fired[$rule]) || $flag === 'fatal') {
                        $fired[$rule] = $flag;
                    }
                }
            }
            \ksort($fired);
            $our = $ours->check((string) \file_get_contents($this->paths->documents() . '/' . $document->file));
            $error = $failed === [] ? null : \sprintf('the %s stylesheet failed on this document', \implode(', ', $failed));
            $results[] = (new Result($document, $fired, $error, $our['rules'], $our['error'], $failed))->toArray();
        }
        Json::writeFile($this->paths->results(), $results);
        Json::writeFile($this->paths->owners(), $saxon->ruleOwners());
        self::log(\sprintf(
            'wrote %s: %d documents (official side %.1f s, ours %.1f s)',
            self::relative($this->paths->results(), $this->paths->root),
            \count($results),
            $official - $started,
            \microtime(true) - $official,
        ));

        return 0;
    }

    private function report(bool $verbose): int
    {
        $manifest = $this->manifest();
        $results = [];
        foreach (Json::readFile($this->paths->results()) as $entry) {
            if (!\is_array($entry)) {
                throw new OracleException('results.json holds a malformed entry; run bin/oracle run again.');
            }
            $results[] = Result::fromArray($entry);
        }
        $implemented = RuleCatalogue::implemented($this->paths->rulesDoc());
        $known = KnownDifference::load($this->paths->knownDifferences());
        $owners = Json::stringListMap(['owners' => Json::readFile($this->paths->owners())], 'owners', 'rules.json');
        $c = Comparison::run($results, $implemented, $known, $owners, $manifest->syntaxes(), $manifest->cleanCorpora());

        $out = [];
        $out[] = 'Validation oracle';
        foreach ($manifest->artifacts as $artifact) {
            $out[] = '  ' . $artifact->describe();
        }
        $out[] = '  image ' . $manifest->image;
        $out[] = '';
        $out[] = \sprintf('Documents: %d (%s)', $c->documents, self::pairs($c->corpora));
        $out[] = \sprintf(
            'Agreement on the %d rules we implement: %d documents agree, %d differ only as allowed, %d differ unexplained',
            \count($implemented),
            $c->agreeing,
            $c->agreeingWithAllowances,
            $c->documents - $c->agreeing - $c->agreeingWithAllowances,
        );
        $out[] = \sprintf('Rule verdicts where either side fired: %d; official firings of implemented rules: %d distinct rules', $c->verdicts, \count($c->officialFirings));

        $out[] = '';
        $out[] = \sprintf(
            'Documents this library wrote: %d, %d of them meet the official rules (built: nothing fatal; rewritten: same verdicts as the source)',
            $c->written,
            $c->writtenPassing,
        );
        if ($c->writtenWarnings !== []) {
            $warnings = [];
            foreach ($c->writtenWarnings as [$document, $rule]) {
                $warnings[$rule][] = $document;
            }
            $out[] = '  official warnings on built invoices: ' . self::wrap(\implode(', ', \array_map(
                static fn(string $rule, array $documents): string => \sprintf('%s (%d)', $rule, \count($documents)),
                \array_keys($warnings),
                $warnings,
            )));
        }
        if ($c->writtenNormalised !== []) {
            $normalised = [];
            foreach ($c->writtenNormalised as $rules) {
                foreach ($rules as $rule) {
                    $normalised[$rule] = ($normalised[$rule] ?? 0) + 1;
                }
            }
            \ksort($normalised);
            $out[] = '  no longer broken after writing (XML details or terms outside the model): ' . self::wrap(self::pairs($normalised));
        }
        foreach ($c->writtenUnchecked as $document => $rules) {
            $out[] = \sprintf('  %s: no official rules for its source; the written document breaks %s', $document, $rules === [] ? 'no fatal rule' : \implode(', ', $rules));
        }

        $out[] = '';
        $out[] = \sprintf('Unexplained differences: %d', \count($c->unexplained));
        foreach (self::byRule($c->unexplained) as $key => $mismatches) {
            $out[] = \sprintf('  %-28s %3d  e.g. %s%s', $key, \count($mismatches), $mismatches[0]->document, $mismatches[0]->detail === '' ? '' : ' (' . self::short($mismatches[0]->detail) . ')');
            if ($verbose) {
                foreach (\array_slice($mismatches, 1) as $mismatch) {
                    $out[] = \sprintf('  %-28s       %s%s', '', $mismatch->document, $mismatch->detail === '' ? '' : ' (' . self::short($mismatch->detail) . ')');
                }
            }
        }
        $out[] = \sprintf('Allowed differences: %d, by %d entries of tools/oracle/known-differences.php', \count($c->allowed), \count($known));
        foreach ($c->unusedAllowances as $unused) {
            $out[] = \sprintf('  STALE allow-list entry (remove it): %s %s %s', \implode(',', $unused->rules), $unused->kind, \implode(' ', $unused->documents));
        }

        $out[] = '';
        $out[] = \sprintf('Official rules we do not implement, fired in the corpus (documents): %d rules', \count($c->notImplemented));
        $out[] = '  ' . self::wrap(self::pairs($c->notImplemented));
        $never = \array_keys(\array_diff_key($implemented, $c->officialFirings));
        $out[] = \sprintf('Implemented rules the official side never fired in the corpus: %d', \count($never));
        $out[] = '  ' . self::wrap(\implode(', ', $never));
        $out[] = \sprintf('Official unit-test expectations the official stylesheets do not meet: %d', \count($c->expectationMisses));
        foreach (\array_slice($c->expectationMisses, 0, $verbose ? \PHP_INT_MAX : 10) as [$document, $rule, $expected, $actual]) {
            $out[] = \sprintf('  %s %s: expected %s, got %s', $document, $rule, $expected, $actual);
        }

        $summary = \sprintf(
            'oracle: %s; %d/%d documents agree (%d more only with allowed differences), %d/%d written documents meet the official rules, %d unexplained differences, %d allow-list entries, %s',
            $c->passed() ? 'PASS' : 'FAIL',
            $c->agreeing,
            $c->documents,
            $c->agreeingWithAllowances,
            $c->writtenPassing,
            $c->written,
            \count($c->unexplained),
            \count($known),
            \implode(', ', \array_map(static fn(Artifact $a): string => $a->name . ' ' . $a->version, $manifest->artifacts)),
        );
        $out[] = '';
        $out[] = $summary;
        echo \implode("\n", $out), "\n";

        Json::writeFile($this->paths->report(), [
            'summary' => $summary,
            'passed' => $c->passed(),
            'documents' => $c->documents,
            'corpora' => $c->corpora,
            'agreeing' => $c->agreeing,
            'agreeing_with_allowances' => $c->agreeingWithAllowances,
            'implemented_rules' => \count($implemented),
            'unexplained' => \array_map(static fn(Mismatch $m): array => $m->toArray(), $c->unexplained),
            'allowed' => \array_map(static fn(array $pair): array => [...$pair[0]->toArray(), 'reason' => $pair[1]->reason], $c->allowed),
            'unused_allowances' => \array_map(static fn(KnownDifference $d): array => (array) $d, $c->unusedAllowances),
            'not_implemented' => $c->notImplemented,
            'implemented_never_fired' => $never,
            'expectation_misses' => $c->expectationMisses,
            'written' => $c->written,
            'written_passing' => $c->writtenPassing,
            'written_warnings' => $c->writtenWarnings,
            'written_unchecked' => $c->writtenUnchecked,
            'written_normalised' => $c->writtenNormalised,
        ]);

        return $c->passed() ? 0 : 1;
    }

    private function manifest(): Manifest
    {
        return Manifest::load($this->paths->manifest());
    }

    /**
     * @param list<Mismatch> $mismatches
     *
     * @return array<string, non-empty-list<Mismatch>> "RULE kind" => its mismatches
     */
    private static function byRule(array $mismatches): array
    {
        $groups = [];
        foreach ($mismatches as $mismatch) {
            $groups[$mismatch->rule . ' ' . $mismatch->kind][] = $mismatch;
        }
        \ksort($groups);

        return $groups;
    }

    /** @param array<string, int> $counts */
    private static function pairs(array $counts): string
    {
        $pairs = [];
        foreach ($counts as $name => $count) {
            $pairs[] = $name . ' ' . $count;
        }

        return \implode(', ', $pairs);
    }

    private static function wrap(string $text): string
    {
        return \wordwrap($text, 110, "\n  ");
    }

    private static function short(string $text): string
    {
        $line = \trim(\explode("\n", $text)[0]);

        return \strlen($line) > 120 ? \substr($line, 0, 117) . '...' : $line;
    }

    private static function tail(string $log): string
    {
        $lines = \explode("\n", $log);

        return \implode("\n", \array_slice($lines, -15));
    }

    private static function relative(string $path, string $root): string
    {
        return \str_starts_with($path, $root . '/') ? \substr($path, \strlen($root) + 1) : $path;
    }

    private static function log(string $message): void
    {
        \fwrite(\STDERR, $message . "\n");
    }
}
