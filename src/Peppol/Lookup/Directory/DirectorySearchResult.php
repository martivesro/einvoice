<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Directory;

/** One page of Peppol Directory search results. */
final readonly class DirectorySearchResult
{
    /** @param list<DirectoryMatch> $matches */
    public function __construct(
        public int $totalCount,
        public array $matches,
    ) {}
}
