<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** What both validators said about one document. */
final readonly class Result
{
    /**
     * @param array<string, string> $official rule ID => official flag
     * @param array<string, string> $ours     rule ID => our severity
     * @param list<string>          $failed   stylesheets that could not process the document
     */
    public function __construct(
        public Document $document,
        public array $official,
        public ?string $officialError,
        public array $ours,
        public ?string $ourError,
        public array $failed = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...$this->document->toArray(),
            'official' => $this->official,
            'official_error' => $this->officialError,
            'ours' => $this->ours,
            'our_error' => $this->ourError,
            'failed_stylesheets' => $this->failed,
        ];
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $what = 'results.json entry';

        return new self(
            document: Document::fromArray($data),
            official: Json::stringMap($data, 'official', $what),
            officialError: ($data['official_error'] ?? null) === null ? null : Json::string($data, 'official_error', $what),
            ours: Json::stringMap($data, 'ours', $what),
            ourError: ($data['our_error'] ?? null) === null ? null : Json::string($data, 'our_error', $what),
            failed: Json::strings($data, 'failed_stylesheets', $what),
        );
    }
}
