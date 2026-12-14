<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** One page of the received-documents list, oldest first. */
final readonly class ReceivedDocumentPage
{
    /**
     * @param list<ReceivedDocumentSummary> $documents
     */
    public function __construct(
        public array $documents,
        /** Pass to the next list call to continue; null on the last page. Opaque: do not parse it. */
        public ?string $nextPageToken,
    ) {}
}
