<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** One test document as both validators see it. */
final readonly class Document
{
    public const UBL = 'ubl';
    public const CII = 'cii';
    /** A syntax no official stylesheet checks (ISDOC): no rule is compared. */
    public const OTHER = 'other';

    /**
     * @param ?list<string>         $scope    the rules compared for it; null compares every rule
     * @param array<string, string> $expected rule => "success" | "error" | "warning", from a unit-test file
     */
    public function __construct(
        /** Stable name: corpus, path inside the artefact and, for unit tests, "#n" for the n-th test. */
        public string $id,
        public string $corpus,
        public string $kind,
        /** File name under var/oracle/documents; empty when there is no document (see $error). */
        public string $file,
        public ?array $scope,
        public array $expected,
        /** ubl, cii or other: which official stylesheets apply. */
        public string $syntax = self::UBL,
        /** For a document read and written back: the ID of the document it was read from. */
        public ?string $source = null,
        /** Why a document that should have been written could not be. */
        public ?string $error = null,
        /**
         * The stylesheets whose verdict counts for this document (its corpus's "stylesheets");
         * null: every stylesheet for its syntax.
         *
         * @var ?list<string>
         */
        public ?array $stylesheets = null,
    ) {}

    /**
     * The stylesheets of the manifest that give no verdict on this document.
     *
     * @param list<string> $all
     *
     * @return list<string>
     */
    public function excludedStylesheets(array $all): array
    {
        return $this->stylesheets === null ? [] : \array_values(\array_diff($all, $this->stylesheets));
    }

    /** @param ?list<string> $stylesheets */
    public function withStylesheets(?array $stylesheets): self
    {
        return new self($this->id, $this->corpus, $this->kind, $this->file, $this->scope, $this->expected, $this->syntax, $this->source, $this->error, $stylesheets);
    }

    /** The syntax of an XML document, from its root element. */
    public static function syntaxOf(string $xml): string
    {
        $dom = new \DOMDocument();
        if (\str_contains($xml, '<!DOCTYPE') || !@$dom->loadXML($xml, \LIBXML_NONET)) {
            return self::OTHER;
        }

        // Any UBL document is UBL, not only Invoice and CreditNote: the Peppol
        // stylesheet checks the identifier rules on Order documents too, and our
        // reader refusing them is a difference the comparison must see.
        $namespace = $dom->documentElement->namespaceURI ?? '';

        return match (true) {
            \str_starts_with($namespace, 'urn:oasis:names:specification:ubl:schema:xsd:') => self::UBL,
            $namespace === 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100' => self::CII,
            default => self::OTHER,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'corpus' => $this->corpus,
            'kind' => $this->kind,
            'file' => $this->file,
            'scope' => $this->scope,
            'expected' => $this->expected,
            'syntax' => $this->syntax,
            'source' => $this->source,
            'error' => $this->error,
            'stylesheets' => $this->stylesheets,
        ];
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $what = 'documents.json entry';

        return new self(
            id: Json::string($data, 'id', $what),
            corpus: Json::string($data, 'corpus', $what),
            kind: Json::string($data, 'kind', $what),
            file: Json::string($data, 'file', $what),
            scope: ($data['scope'] ?? null) === null ? null : Json::strings($data, 'scope', $what),
            expected: Json::stringMap($data, 'expected', $what),
            syntax: Json::string($data, 'syntax', $what),
            source: Json::optionalString($data, 'source', $what),
            error: Json::optionalString($data, 'error', $what),
            stylesheets: ($data['stylesheets'] ?? null) === null ? null : Json::strings($data, 'stylesheets', $what),
        );
    }

    public function withFile(string $file): self
    {
        return new self($this->id, $this->corpus, $this->kind, $file, $this->scope, $this->expected, $this->syntax, $this->source, $this->error, $this->stylesheets);
    }
}
