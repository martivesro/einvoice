<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/**
 * Somewhere to keep lookup answers between calls, because a lookup costs a
 * DNS query and one or two HTTPS requests. Implement it on the cache you
 * already have (a PSR-16 or PSR-6 pool, Redis, APCu).
 *
 * Keys are short ASCII strings without characters PSR-16 reserves. Values are
 * the raw answers (an SMP URL, an XML body); signatures are checked again on
 * every read, so a cache does not need to be trusted with integrity, only
 * with availability.
 */
interface LookupCache
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, int $ttlSeconds): void;
}
