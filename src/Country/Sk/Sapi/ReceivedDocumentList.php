<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\Sapi\Exception\UnexpectedResponseException;

/**
 * Every received document matching a filter, fetched one page at a time.
 *
 * Nothing is requested until iteration starts, and the next page only when
 * the current one is used up, so breaking out of the loop early costs no
 * further calls. Each new foreach starts again from the first page.
 *
 * @implements \IteratorAggregate<int, ReceivedDocumentSummary>
 */
final readonly class ReceivedDocumentList implements \IteratorAggregate
{
    /**
     * @param \Closure(?string): ReceivedDocumentPage $fetchPage
     */
    public function __construct(
        private \Closure $fetchPage,
        private ?string $firstPageToken = null,
    ) {}

    /** @return \Generator<int, ReceivedDocumentSummary> */
    public function getIterator(): \Generator
    {
        $token = $this->firstPageToken;
        $seen = [];
        $index = 0;
        do {
            $page = ($this->fetchPage)($token);
            foreach ($page->documents as $document) {
                yield $index++ => $document;
            }
            $token = $page->nextPageToken;
            // A provider bug that hands out the same cursor twice would loop forever.
            if ($token !== null) {
                if (isset($seen[$token])) {
                    throw new UnexpectedResponseException('The provider returned a page token it had already returned; stopping to avoid an endless loop.');
                }
                $seen[$token] = true;
            }
        } while ($token !== null);
    }
}
