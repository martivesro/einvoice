<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/**
 * One entry of the received-documents list (the spec's DocumentMetadata).
 *
 * Only the id is guaranteed: it is what fetch and acknowledge need. The other
 * fields are required by the spec but read leniently, so one sloppy entry
 * does not stop a whole inbox from being listed.
 */
final readonly class ReceivedDocumentSummary
{
    public function __construct(
        /** The id to pass to fetchDocument() and acknowledge(). */
        public string $documentId,
        /** Peppol document type, e.g. "urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##…". */
        public ?string $documentTypeId,
        /** Peppol process, e.g. "urn:fdc:peppol.eu:2017:poacc:billing:01:1.0". */
        public ?string $processId,
        /** As sent, e.g. "0245:2021234567"; a foreign sender may use another scheme. */
        public ?string $senderParticipantId,
        public ?string $receiverParticipantId,
        public ?\DateTimeImmutable $creationDateTime,
    ) {}
}
