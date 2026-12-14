<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** A received document: its metadata and the bytes exactly as they arrived over Peppol. */
final readonly class ReceivedDocument
{
    public function __construct(
        public ReceivedDocumentSummary $metadata,
        /** The business document, unaltered by the provider (UBL XML in SAPI-SK 1.0). */
        public string $payload,
        /** "XML" in SAPI-SK 1.0; null if the provider omitted it. */
        public ?string $payloadFormat,
    ) {}
}
