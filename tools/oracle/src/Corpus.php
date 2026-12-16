<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Turns the downloaded test corpora into one flat directory of XML documents
 * plus an index, so both validators see exactly the same bytes.
 *
 * Two kinds of corpus:
 * - "documents": complete invoices; every rule is compared.
 * - "unit": the official unit-test files (vefa-validator testSet format), each
 *   wrapping many small documents with the rules they are meant to trigger or
 *   pass. The fragments are usually not complete invoices, so, like the
 *   official harness, only the rules a test names (its success / error /
 *   warning assertions and the file's scope) are compared for it.
 * - "variants": our own complete invoices, made by editing one of our samples
 *   (see Variants); every rule is compared.
 * - "built": every invoice of the builder scenarios (Tests\Builder\BuiltInvoices,
 *   or the class named by "scenarios"), written with InvoiceWriter, as UBL or,
 *   with "write": "cii", as CII. The official rules must find nothing fatal.
 * - "rewritten": the documents of other corpora, read with InvoiceReader and
 *   written back with InvoiceWriter, as UBL or CII. The official verdicts must
 *   not change.
 * - "mutate": documents with XML Mutate instructions (the KoSIT XRechnung
 *   unit tests), one complete document per mutation (see Mutations); every
 *   rule is compared, and the expectations are checked on the official side.
 *
 * Each document records its syntax (UBL, CII or other), so it is compared
 * only on the rules of the stylesheets for that syntax, and, when its corpus
 * names "stylesheets", only on the rules of those.
 */
final readonly class Corpus
{
    public const DOCUMENTS = 'documents';
    public const UNIT = 'unit';
    public const VARIANTS = 'variants';
    public const BUILT = 'built';
    public const REWRITTEN = 'rewritten';
    public const MUTATE = 'mutate';
    public const TEST_NS = 'http://difi.no/xsd/vefa/validator/1.0';

    public function __construct(
        private Paths $paths,
        private Manifest $manifest,
    ) {}

    /** @return list<Document> */
    public function extract(): array
    {
        Fetcher::clean($this->paths->documents());
        Fetcher::mkdir($this->paths->documents());
        $documents = [];
        foreach ($this->manifest->corpora as $name => $corpus) {
            if ($corpus['kind'] === self::BUILT) {
                foreach (Written::built($corpus['write'], $corpus['scenarios']) as $scenario => $written) {
                    $document = new Document($name . '/' . $scenario, $name, self::BUILT, '', null, [], $corpus['write']);
                    $documents[] = $this->written(\count($documents), $document, $written);
                }

                continue;
            }
            if ($corpus['kind'] === self::REWRITTEN) {
                foreach ($documents as $source) {
                    if ($source->kind !== self::DOCUMENTS || !\in_array($source->corpus, $corpus['from'], true)) {
                        continue;
                    }
                    $written = Written::rewrite((string) \file_get_contents($this->paths->documents() . '/' . $source->file), $corpus['write']);
                    if ($written !== null) {
                        $document = new Document($name . '/' . $source->id, $name, self::REWRITTEN, '', null, [], $corpus['write'], $source->id);
                        $documents[] = $this->written(\count($documents), $document, $written);
                    }
                }

                continue;
            }
            if ($corpus['kind'] === self::VARIANTS) {
                $sample = (string) \file_get_contents($this->paths->root . '/' . $corpus['base']);
                foreach (Variants::load($this->paths->root . '/' . $corpus['variants']) as $variant => $edits) {
                    $id = $name . '/' . $variant;
                    $documents[] = $this->store(\count($documents), new Document($id, $name, self::DOCUMENTS, '', null, []), Variants::apply($sample, $edits, $id));
                }

                continue;
            }
            $base = $corpus['root'] !== null ? $this->paths->root . '/' . $corpus['root'] : $this->paths->unpacked($corpus['artifact'] ?? '');
            foreach (self::files($base, $corpus['patterns']) as $relative) {
                $bytes = (string) \file_get_contents($base . '/' . $relative);
                $id = $name . '/' . $relative;
                if ($corpus['kind'] === self::DOCUMENTS) {
                    $documents[] = $this->store(\count($documents), new Document($id, $name, self::DOCUMENTS, '', null, []), $bytes);
                    continue;
                }
                if ($corpus['kind'] === self::MUTATE) {
                    foreach (Mutations::expand($bytes, $id) as [$mutation, $xml, $expected]) {
                        $document = new Document($id . '#' . $mutation, $name, self::DOCUMENTS, '', null, $expected);
                        $documents[] = $this->store(\count($documents), $document, $xml);
                    }

                    continue;
                }
                foreach (self::unitTests($bytes, $id) as $index => [$xml, $scope, $expected]) {
                    $document = new Document(\sprintf('%s#%d', $id, $index + 1), $name, self::UNIT, '', $scope, $expected);
                    $documents[] = $this->store(\count($documents), $document, $xml);
                }
            }
        }
        foreach ($documents as $index => $document) {
            $documents[$index] = $document->withStylesheets($this->manifest->stylesheetsOf($document->corpus));
        }
        Json::writeFile($this->paths->index(), \array_map(static fn(Document $d): array => $d->toArray(), $documents));

        return $documents;
    }

    /** @return list<Document> */
    public function load(): array
    {
        $documents = [];
        foreach (Json::readFile($this->paths->index()) as $entry) {
            if (!\is_array($entry)) {
                throw new OracleException('documents.json holds a malformed entry; run bin/oracle run again.');
            }
            $documents[] = Document::fromArray($entry);
        }

        return $documents;
    }

    /**
     * The tests of one vefa testSet file: the wrapped document, the rules in
     * scope and the expected outcome per rule ("success", "error", "warning").
     *
     * @return list<array{string, list<string>, array<string, string>}>
     */
    public static function unitTests(string $bytes, string $what): array
    {
        $dom = new \DOMDocument();
        if (\str_contains($bytes, '<!DOCTYPE') || !@$dom->loadXML($bytes, \LIBXML_NONET)) {
            throw new OracleException(\sprintf('%s is not a well-formed test file.', $what));
        }
        $root = $dom->documentElement;
        if ($root === null || $root->namespaceURI !== self::TEST_NS || $root->localName !== 'testSet') {
            throw new OracleException(\sprintf('%s is not a vefa testSet.', $what));
        }
        $setScope = [];
        foreach (self::children($root, 'assert') as $assert) {
            foreach (self::children($assert, 'scope') as $scope) {
                $setScope[] = \trim($scope->textContent);
            }
        }

        $tests = [];
        foreach (self::children($root, 'test') as $test) {
            $expected = [];
            $scope = $setScope;
            foreach (self::children($test, 'assert') as $assert) {
                foreach ($assert->childNodes as $node) {
                    if (!$node instanceof \DOMElement || $node->namespaceURI !== self::TEST_NS) {
                        continue;
                    }
                    $rule = \trim($node->textContent);
                    if (\in_array($node->localName, ['success', 'error', 'warning'], true) && $rule !== '') {
                        $expected[$rule] = $node->localName;
                        $scope[] = $rule;
                    } elseif ($node->localName === 'scope' && $rule !== '') {
                        $scope[] = $rule;
                    }
                }
            }
            $payload = null;
            foreach ($test->childNodes as $node) {
                if ($node instanceof \DOMElement && $node->namespaceURI !== self::TEST_NS) {
                    $payload = $node;
                    break;
                }
            }
            if ($payload === null) {
                continue;
            }
            $single = new \DOMDocument('1.0', 'UTF-8');
            $single->appendChild($single->importNode($payload, true));
            $tests[] = [(string) $single->saveXML(), \array_values(\array_unique($scope)), $expected];
        }

        return $tests;
    }

    private function store(int $position, Document $document, string $bytes): Document
    {
        $file = \sprintf('d%05d.xml', $position + 1);
        if (\file_put_contents($this->paths->documents() . '/' . $file, $bytes) === false) {
            throw new OracleException(\sprintf('Cannot write %s.', $file));
        }

        return new Document(
            $document->id,
            $document->corpus,
            $document->kind,
            $file,
            $document->scope,
            $document->expected,
            Document::syntaxOf($bytes),
            $document->source,
        );
    }

    /** @param array{xml: ?string, error: ?string} $written */
    private function written(int $position, Document $document, array $written): Document
    {
        if ($written['xml'] === null) {
            return new Document($document->id, $document->corpus, $document->kind, '', null, [], $document->syntax, $document->source, $written['error']);
        }

        return $this->store($position, $document, $written['xml']);
    }

    /**
     * @param list<string> $patterns
     *
     * @return list<string> paths relative to $base, sorted
     */
    private static function files(string $base, array $patterns): array
    {
        $files = [];
        foreach ($patterns as $pattern) {
            $found = \glob($base . '/' . $pattern);
            foreach ($found === false ? [] : $found as $path) {
                if (\is_file($path)) {
                    $files[] = \substr($path, \strlen($base) + 1);
                }
            }
        }
        $files = \array_values(\array_unique($files));
        \sort($files);

        return $files;
    }

    /** @return list<\DOMElement> */
    private static function children(\DOMElement $parent, string $name): array
    {
        $result = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->namespaceURI === self::TEST_NS && $node->localName === $name) {
                $result[] = $node;
            }
        }

        return $result;
    }
}
