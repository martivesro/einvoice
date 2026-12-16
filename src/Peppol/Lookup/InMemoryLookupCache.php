<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Internal\SystemClock;
use Psr\Clock\ClockInterface;

/** A LookupCache for one process: answers are kept in an array until they expire. */
final class InMemoryLookupCache implements LookupCache
{
    /** @var array<string, array{string, int}> */
    private array $entries = [];

    private readonly ClockInterface $clock;

    public function __construct(?ClockInterface $clock = null)
    {
        $this->clock = $clock ?? new SystemClock();
    }

    public function get(string $key): ?string
    {
        $entry = $this->entries[$key] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry[1] <= $this->clock->now()->getTimestamp()) {
            unset($this->entries[$key]);

            return null;
        }

        return $entry[0];
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        if ($ttlSeconds <= 0) {
            return;
        }
        $this->entries[$key] = [$value, $this->clock->now()->getTimestamp() + $ttlSeconds];
    }
}
