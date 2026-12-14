<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

/**
 * The findings of one validation run, in the order the rule sets produced them.
 *
 * @implements \IteratorAggregate<int, Finding>
 */
final readonly class ValidationReport implements \IteratorAggregate, \Countable
{
    /** @param list<Finding> $findings */
    public function __construct(
        public array $findings = [],
    ) {}

    /** Valid means no fatal finding: warnings do not make a document unacceptable. */
    public function isValid(): bool
    {
        foreach ($this->findings as $finding) {
            if ($finding->isFatal()) {
                return false;
            }
        }

        return true;
    }

    /** @return list<Finding> */
    public function fatals(): array
    {
        return $this->ofSeverity(Severity::Fatal);
    }

    /** @return list<Finding> */
    public function warnings(): array
    {
        return $this->ofSeverity(Severity::Warning);
    }

    public function hasRule(string $ruleId): bool
    {
        return $this->forRule($ruleId) !== [];
    }

    /** @return list<Finding> */
    public function forRule(string $ruleId): array
    {
        return \array_values(\array_filter($this->findings, static fn(Finding $f): bool => $f->ruleId === $ruleId));
    }

    /** @return list<string> the distinct rule IDs that were broken */
    public function ruleIds(): array
    {
        return \array_values(\array_unique(\array_map(static fn(Finding $f): string => $f->ruleId, $this->findings)));
    }

    /** @return \ArrayIterator<int, Finding> */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->findings);
    }

    public function count(): int
    {
        return \count($this->findings);
    }

    /** @return list<Finding> */
    private function ofSeverity(Severity $severity): array
    {
        return \array_values(\array_filter($this->findings, static fn(Finding $f): bool => $f->severity === $severity));
    }
}
