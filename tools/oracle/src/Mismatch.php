<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** One disagreement between the official stylesheets and this library on one document. */
final readonly class Mismatch
{
    /** The official rules fired, ours did not. */
    public const FALSE_NEGATIVE = 'false-negative';
    /** Ours fired, the official rules did not. */
    public const FALSE_POSITIVE = 'false-positive';
    /** Both fired, with different severities. */
    public const SEVERITY = 'severity';
    /** Our reader refused a document the official stylesheets could process (rule "*"). */
    public const READER_EXCEPTION = 'reader-exception';
    /** Saxon could not process the document (rule "*"). */
    public const OFFICIAL_ERROR = 'official-error';
    /** A document this library wrote breaks an official rule with flag fatal. */
    public const WRITTEN_FATAL = 'written-fatal';
    /** A document read and written back gets another official verdict on a rule than its source. */
    public const WRITTEN_CHANGED = 'written-changed';
    /** A committed document of ours, in a corpus marked "clean", breaks a fatal official rule. */
    public const FIXTURE_FATAL = 'fixture-fatal';
    /** InvoiceWriter refused an invoice the reader or the builder produced (rule "*"). */
    public const WRITER_EXCEPTION = 'writer-exception';

    public function __construct(
        public string $rule,
        public string $kind,
        public string $document,
        public string $detail = '',
    ) {}

    /** @return array<string, string> */
    public function toArray(): array
    {
        return ['rule' => $this->rule, 'kind' => $this->kind, 'document' => $this->document, 'detail' => $this->detail];
    }
}
