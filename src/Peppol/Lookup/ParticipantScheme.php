<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/** One row of the Peppol participant identifier scheme code list. */
final readonly class ParticipantScheme
{
    public function __construct(
        /** The numeric ICD, e.g. "0245". */
        public string $icd,
        /** The scheme ID of the code list, e.g. "SK:DIC". */
        public string $schemeId,
        /** ISO 3166-1 alpha-2 code, or "international". */
        public string $country,
        public ParticipantSchemeState $state,
    ) {}
}
