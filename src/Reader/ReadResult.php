<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;

final readonly class ReadResult
{
    public function __construct(
        public Invoice $invoice,
        public Format $format,
        /** Set when the document arrived wrapped in an SBDH envelope. */
        public ?Envelope $envelope = null,
    ) {}
}
