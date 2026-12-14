<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

/** One broken rule, with enough context for a person to find and fix it. */
final readonly class Finding
{
    public function __construct(
        /** The official ID ("BR-CO-15", "PEPPOL-EN16931-R010", "SK-R-003"), or "MRT-…" for this library's own checks. */
        public string $ruleId,
        public Severity $severity,
        /** English, names the business term and the offending values. */
        public string $message,
        /** The business term or group the finding is about, e.g. "BT-112" or "BG-23". */
        public ?string $term = null,
        /** Where in the document, e.g. "line 3" or "VAT breakdown S 23%". */
        public ?string $location = null,
    ) {}

    public static function fatal(string $ruleId, string $message, ?string $term = null, ?string $location = null): self
    {
        return new self($ruleId, Severity::Fatal, $message, $term, $location);
    }

    public static function warning(string $ruleId, string $message, ?string $term = null, ?string $location = null): self
    {
        return new self($ruleId, Severity::Warning, $message, $term, $location);
    }

    public function isFatal(): bool
    {
        return $this->severity === Severity::Fatal;
    }

    public function __toString(): string
    {
        return \sprintf(
            '[%s] %s%s',
            $this->ruleId,
            $this->location === null ? '' : $this->location . ': ',
            $this->message,
        );
    }
}
