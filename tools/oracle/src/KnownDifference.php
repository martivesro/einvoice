<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * One justified, committed exception to "the oracle and we agree", from
 * tools/oracle/known-differences.php.
 */
final readonly class KnownDifference
{
    public const KINDS = [
        Mismatch::FALSE_NEGATIVE,
        Mismatch::FALSE_POSITIVE,
        Mismatch::SEVERITY,
        Mismatch::READER_EXCEPTION,
        Mismatch::OFFICIAL_ERROR,
        Mismatch::WRITTEN_FATAL,
        Mismatch::WRITTEN_CHANGED,
        Mismatch::WRITER_EXCEPTION,
        Mismatch::FIXTURE_FATAL,
    ];

    /**
     * @param list<string> $rules     rule IDs ("*" for reader-exception and official-error)
     * @param list<string> $documents document IDs, or fnmatch() patterns of them
     */
    public function __construct(
        public array $rules,
        public string $kind,
        public array $documents,
        public string $reason,
    ) {}

    /** @return list<self> */
    public static function load(string $path): array
    {
        if (!\is_file($path)) {
            return [];
        }
        $entries = require $path;
        if (!\is_array($entries)) {
            throw new OracleException(\sprintf('%s must return a list.', $path));
        }
        $result = [];
        foreach ($entries as $i => $entry) {
            if (!\is_array($entry)) {
                throw new OracleException(\sprintf('%s: entry %s must be an array.', $path, $i));
            }
            $where = \sprintf('%s entry %s', \basename($path), $i);
            $difference = new self(
                rules: self::list($entry, 'rule', $where),
                kind: Json::string($entry, 'kind', $where),
                documents: self::list($entry, 'document', $where),
                reason: Json::string($entry, 'reason', $where),
            );
            if (!\in_array($difference->kind, self::KINDS, true)) {
                throw new OracleException(\sprintf('%s: kind must be one of %s.', $where, \implode(', ', self::KINDS)));
            }
            if (\strlen(\trim($difference->reason)) < 20) {
                throw new OracleException(\sprintf('%s: give a real reason.', $where));
            }
            $result[] = $difference;
        }

        return $result;
    }

    /** The document pattern that covers the mismatch, or null. */
    public function covers(Mismatch $mismatch): ?string
    {
        if ($this->kind !== $mismatch->kind || !\in_array($mismatch->rule, $this->rules, true)) {
            return null;
        }
        foreach ($this->documents as $pattern) {
            if (\fnmatch($pattern, $mismatch->document, \FNM_NOESCAPE)) {
                return $pattern;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $entry
     *
     * @return list<string>
     */
    private static function list(array $entry, string $key, string $where): array
    {
        $value = $entry[$key] ?? null;
        $list = \is_string($value) ? [$value] : Json::strings($entry, $key, $where);
        if ($list === []) {
            throw new OracleException(\sprintf('%s: "%s" must not be empty.', $where, $key));
        }

        return $list;
    }
}
