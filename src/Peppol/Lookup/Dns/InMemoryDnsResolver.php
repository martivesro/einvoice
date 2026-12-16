<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Dns;

use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;

/**
 * Answers from a fixed table, for tests and for pinning a participant to an
 * SMP of your own. Names are compared without case and trailing dot.
 */
final class InMemoryDnsResolver implements DnsResolver
{
    /** @var array<string, list<NaptrRecord>|DnsLookupException> */
    private array $records = [];

    /** @var list<string> */
    public array $queries = [];

    public function add(string $name, NaptrRecord ...$records): self
    {
        $key = self::key($name);
        $existing = $this->records[$key] ?? [];
        $this->records[$key] = [...(\is_array($existing) ? $existing : []), ...\array_values($records)];

        return $this;
    }

    /** Makes queries for this name fail, as an unreachable resolver would. */
    public function fail(string $name, string $message = 'The DNS server did not answer.'): self
    {
        $this->records[self::key($name)] = new DnsLookupException($message);

        return $this;
    }

    public function naptr(string $name): array
    {
        $this->queries[] = $name;
        $answer = $this->records[self::key($name)] ?? [];
        if ($answer instanceof DnsLookupException) {
            throw $answer;
        }

        return $answer;
    }

    private static function key(string $name): string
    {
        return \strtolower(\rtrim($name, '.'));
    }
}
