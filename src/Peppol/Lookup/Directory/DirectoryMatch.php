<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Directory;

use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;

/** A participant found in the Peppol Directory. */
final readonly class DirectoryMatch
{
    /**
     * @param list<DirectoryEntity>        $entities
     * @param list<DocumentTypeIdentifier> $documentTypes
     */
    public function __construct(
        /** "0245:2020798351"; not checked against the code list, so it is a string. */
        public string $participant,
        public array $entities,
        public array $documentTypes,
    ) {}

    public function name(): ?string
    {
        return $this->entities[0]->names[0] ?? null;
    }
}
