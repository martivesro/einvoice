<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/**
 * What an SMP lists for a participant: the document types it has metadata
 * for. The SMP does not sign this list, and listing a document type does not
 * mean an endpoint is active; ParticipantLookup::canReceive() checks that.
 */
final readonly class ServiceGroup
{
    /**
     * @param list<DocumentTypeIdentifier> $documentTypes
     * @param list<string>                 $unreadableReferences references whose URL holds no document type this library can read
     */
    public function __construct(
        public ParticipantIdentifier $participant,
        /** The SMP base URL the list came from. */
        public string $smpUrl,
        public array $documentTypes,
        public array $unreadableReferences = [],
    ) {}

    public function supports(DocumentTypeIdentifier $documentType): bool
    {
        foreach ($this->documentTypes as $candidate) {
            if ($candidate->equals($documentType)) {
                return true;
            }
        }

        return false;
    }
}
