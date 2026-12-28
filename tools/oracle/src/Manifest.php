<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * tools/oracle/manifest.json: every external input of the oracle, pinned by
 * version and SHA-256, plus where the stylesheets and test corpora live
 * inside the downloaded archives.
 */
final readonly class Manifest
{
    /**
     * @param array<string, Artifact>                                                                    $artifacts
     * @param array<string, array{
     *     artifact: string,
     *     xslt: ?string,
     *     schematron: ?string,
     *     syntax: string,
     *     optIn: bool,
     *     merge: ?array{stylesheet: string, parameters: array<string, string>, files: array<string, string>},
     * }> $stylesheets
     * @param array<string, array{
     *     kind: string,
     *     artifact: ?string,
     *     root: ?string,
     *     patterns: list<string>,
     *     base: ?string,
     *     variants: ?string,
     *     from: list<string>,
     *     write: string,
     *     stylesheets: ?list<string>,
     *     scenarios: ?string,
     *     clean: bool,
     * }> $corpora
     */
    public function __construct(
        public string $image,
        public array $artifacts,
        public array $stylesheets,
        public array $corpora,
        /** SHA-256 of the manifest file, which keys caches of derived files. */
        public string $hash,
    ) {}

    /** @return list<string> the stylesheets that check documents of the syntax */
    public function stylesheetsFor(string $syntax): array
    {
        return \array_keys(\array_filter($this->stylesheets, static fn(array $s): bool => $s['syntax'] === $syntax));
    }

    /**
     * The stylesheets whose verdict counts for the documents of a corpus: the
     * ones it names, else every stylesheet that is not opt-in; null when that
     * is every stylesheet.
     *
     * @return ?list<string>
     */
    public function stylesheetsOf(string $corpus): ?array
    {
        $named = $this->corpora[$corpus]['stylesheets'] ?? null;
        if ($named !== null) {
            return $named;
        }
        $default = \array_keys(\array_filter($this->stylesheets, static fn(array $s): bool => !$s['optIn']));

        return \count($default) === \count($this->stylesheets) ? null : $default;
    }

    /**
     * The corpora whose documents must break no fatal official rule.
     *
     * @return list<string>
     */
    public function cleanCorpora(): array
    {
        return \array_keys(\array_filter($this->corpora, static fn(array $c): bool => $c['clean']));
    }

    /** @return array<string, string> stylesheet => syntax */
    public function syntaxes(): array
    {
        return \array_map(static fn(array $s): string => $s['syntax'], $this->stylesheets);
    }

    public static function load(string $path): self
    {
        $data = Json::readFile($path);
        $what = \basename($path);

        $artifacts = [];
        foreach (Json::object($data, 'artifacts', $what) as $name => $artifact) {
            if (!\is_array($artifact)) {
                throw new OracleException(\sprintf('%s: artifact "%s" must be an object.', $what, $name));
            }
            $where = \sprintf('%s artifact "%s"', $what, $name);
            $artifacts[(string) $name] = new Artifact(
                name: (string) $name,
                title: Json::string($artifact, 'title', $where),
                version: Json::string($artifact, 'version', $where),
                licence: Json::string($artifact, 'licence', $where),
                type: Json::string($artifact, 'type', $where),
                url: Json::string($artifact, 'url', $where),
                sha256: Json::string($artifact, 'sha256', $where),
                commit: Json::optionalString($artifact, 'commit', $where),
            );
        }

        $stylesheets = [];
        foreach (Json::object($data, 'stylesheets', $what) as $name => $stylesheet) {
            if (!\is_array($stylesheet)) {
                throw new OracleException(\sprintf('%s: stylesheet "%s" must be an object.', $what, $name));
            }
            $where = \sprintf('%s stylesheet "%s"', $what, $name);
            $entry = [
                'artifact' => Json::string($stylesheet, 'artifact', $where),
                'xslt' => Json::optionalString($stylesheet, 'xslt', $where),
                'schematron' => Json::optionalString($stylesheet, 'schematron', $where),
                'syntax' => Json::string($stylesheet, 'syntax', $where),
                // Rules of a specification that applies only to the documents that claim it (XRechnung): the
                // stylesheet checks only the corpora that name it in "stylesheets", none by default.
                'optIn' => ($stylesheet['opt-in'] ?? false) === true,
                'merge' => self::merge($stylesheet, $where),
            ];
            if (!\in_array($entry['syntax'], [Document::UBL, Document::CII], true)) {
                throw new OracleException(\sprintf('%s: syntax must be "ubl" or "cii".', $where));
            }
            if (($entry['xslt'] === null) === ($entry['schematron'] === null)) {
                throw new OracleException(\sprintf('%s: give exactly one of "xslt" and "schematron".', $where));
            }
            self::requireArtifact($artifacts, $entry['artifact'], $where);
            if ($entry['merge'] !== null) {
                if ($entry['schematron'] === null) {
                    throw new OracleException(\sprintf('%s: "merge" needs "schematron".', $where));
                }
                foreach ($entry['merge']['files'] as $from) {
                    self::requireArtifact($artifacts, \explode(':', $from, 2)[0], $where);
                }
            }
            $stylesheets[(string) $name] = $entry;
        }

        $corpora = [];
        foreach (Json::object($data, 'corpora', $what) as $name => $corpus) {
            if (!\is_array($corpus)) {
                throw new OracleException(\sprintf('%s: corpus "%s" must be an object.', $what, $name));
            }
            $where = \sprintf('%s corpus "%s"', $what, $name);
            $entry = [
                'kind' => Json::string($corpus, 'kind', $where),
                'artifact' => Json::optionalString($corpus, 'artifact', $where),
                'root' => Json::optionalString($corpus, 'root', $where),
                'patterns' => isset($corpus['patterns']) ? Json::strings($corpus, 'patterns', $where) : [],
                'base' => Json::optionalString($corpus, 'base', $where),
                'variants' => Json::optionalString($corpus, 'variants', $where),
                'from' => isset($corpus['from']) ? Json::strings($corpus, 'from', $where) : [],
                // The syntax a built or rewritten corpus is written in.
                'write' => Json::optionalString($corpus, 'write', $where) ?? Document::UBL,
                // Only these stylesheets give the official verdict on the corpus's documents, as a national
                // validator runs only the rules of the specification a document claims; default all.
                'stylesheets' => isset($corpus['stylesheets']) ? Json::strings($corpus, 'stylesheets', $where) : null,
                // A built corpus: the class whose static all() returns the invoices to write; default BuiltInvoices.
                'scenarios' => Json::optionalString($corpus, 'scenarios', $where),
                // Our own committed documents, meant as correct examples: an official fatal rule on one fails the run.
                'clean' => ($corpus['clean'] ?? false) === true,
            ];
            foreach ($entry['stylesheets'] ?? [] as $stylesheet) {
                if (!isset($stylesheets[$stylesheet])) {
                    throw new OracleException(\sprintf('%s: unknown stylesheet "%s".', $where, $stylesheet));
                }
            }
            if ($entry['scenarios'] !== null && $entry['kind'] !== Corpus::BUILT) {
                throw new OracleException(\sprintf('%s: only a built corpus takes "scenarios".', $where));
            }
            if (!\in_array($entry['write'], [Document::UBL, Document::CII], true)) {
                throw new OracleException(\sprintf('%s: write must be "ubl" or "cii".', $where));
            }
            switch ($entry['kind']) {
                case Corpus::DOCUMENTS:
                case Corpus::UNIT:
                case Corpus::MUTATE:
                    // Official files come from an artefact, our own from a directory of this repository.
                    if (($entry['artifact'] === null) === ($entry['root'] === null) || $entry['patterns'] === []) {
                        throw new OracleException(\sprintf('%s: give "patterns" and exactly one of "artifact" and "root".', $where));
                    }
                    if ($entry['artifact'] !== null) {
                        self::requireArtifact($artifacts, $entry['artifact'], $where);
                    }
                    break;
                case Corpus::VARIANTS:
                    if ($entry['base'] === null || $entry['variants'] === null) {
                        throw new OracleException(\sprintf('%s: give "base" and "variants".', $where));
                    }
                    break;
                case Corpus::BUILT:
                    break;
                case Corpus::REWRITTEN:
                    foreach ($entry['from'] === [] ? [''] : $entry['from'] as $source) {
                        if (!isset($corpora[$source])) {
                            throw new OracleException(\sprintf('%s: "from" must name corpora listed before it.', $where));
                        }
                    }
                    break;
                default:
                    throw new OracleException(\sprintf('%s: kind must be documents, unit, mutate, variants, built or rewritten.', $where));
            }
            $corpora[(string) $name] = $entry;
        }

        $hash = \hash_file('sha256', $path);

        return new self(
            image: Json::string($data, 'image', $what),
            artifacts: $artifacts,
            stylesheets: $stylesheets,
            corpora: $corpora,
            hash: $hash === false ? '' : $hash,
        );
    }

    public function artifact(string $name): Artifact
    {
        return $this->artifacts[$name] ?? throw new OracleException(\sprintf('The manifest has no artifact "%s".', $name));
    }

    /**
     * "merge": an XSLT shipped with the Schematron that the publisher runs on
     * it before compiling (KoSIT merges the Peppol rules XRechnung adopts into
     * its own this way). "files" puts files of other artifacts where that XSLT
     * looks for them, as "path in a copy of the artifact" => "artifact:path".
     *
     * @param array<mixed> $stylesheet
     *
     * @return ?array{stylesheet: string, parameters: array<string, string>, files: array<string, string>}
     */
    private static function merge(array $stylesheet, string $where): ?array
    {
        if (!isset($stylesheet['merge'])) {
            return null;
        }
        if (!\is_array($stylesheet['merge'])) {
            throw new OracleException(\sprintf('%s: "merge" must be an object.', $where));
        }
        $merge = $stylesheet['merge'];
        $where .= ' merge';
        $files = isset($merge['files']) ? Json::stringMap($merge, 'files', $where) : [];
        foreach ($files as $to => $from) {
            if (\preg_match('/^[a-z0-9-]+:[^:]+$/', $from) !== 1 || \str_contains($to . $from, '..') || \str_starts_with($to, '/')) {
                throw new OracleException(\sprintf('%s: files must map a relative path to "artifact:path", not "%s".', $where, $from));
            }
        }

        return [
            'stylesheet' => Json::string($merge, 'stylesheet', $where),
            'parameters' => isset($merge['parameters']) ? Json::stringMap($merge, 'parameters', $where) : [],
            'files' => $files,
        ];
    }

    /** @param array<string, Artifact> $artifacts */
    private static function requireArtifact(array $artifacts, string $name, string $where): void
    {
        if (!isset($artifacts[$name])) {
            throw new OracleException(\sprintf('%s: unknown artifact "%s".', $where, $name));
        }
    }
}
