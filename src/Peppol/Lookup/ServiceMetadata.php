<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Signature\SignatureCheck;

/** The signed SMP answer for one participant and document type: processes and endpoints. */
final readonly class ServiceMetadata
{
    /** @param list<ServiceProcess> $processes */
    public function __construct(
        public ParticipantIdentifier $participant,
        public DocumentTypeIdentifier $documentType,
        public array $processes,
        /** How far the signature of the answer was checked. Look at it before you rely on the data. */
        public SignatureCheck $signature,
        /** The URL the metadata was read from. */
        public string $sourceUrl,
        /** When the first SMP redirected: the URL that redirected. */
        public ?string $redirectedFrom = null,
    ) {}

    /**
     * Endpoints for a process and transport that are active at the time given.
     *
     * @return list<Endpoint>
     */
    public function endpoints(?ProcessIdentifier $process, string $transportProfile, \DateTimeImmutable $at): array
    {
        $found = [];
        foreach ($this->processes as $candidate) {
            if ($process !== null && !$candidate->process->equals($process)) {
                continue;
            }
            foreach ($candidate->endpoints as $endpoint) {
                if ($endpoint->transportProfile === $transportProfile && $endpoint->isActiveAt($at)) {
                    $found[] = $endpoint;
                }
            }
        }

        return $found;
    }
}
