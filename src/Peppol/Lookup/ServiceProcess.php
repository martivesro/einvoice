<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/** A business process a document type is received in, and the endpoints that serve it. */
final readonly class ServiceProcess
{
    /** @param list<Endpoint> $endpoints */
    public function __construct(
        public ProcessIdentifier $process,
        public array $endpoints,
    ) {}
}
