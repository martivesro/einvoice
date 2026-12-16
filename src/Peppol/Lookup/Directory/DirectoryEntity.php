<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Directory;

/** One business entity of a Peppol Directory business card, as its SMP published it. */
final readonly class DirectoryEntity
{
    /**
     * @param list<string>                $names       the entity's names, the first is the main one
     * @param list<array{string, string}> $identifiers additional identifiers as [scheme, value]
     * @param list<string>                $websites
     */
    public function __construct(
        public array $names,
        public ?string $countryCode,
        public ?string $registrationDate,
        public array $identifiers = [],
        public ?string $geographicalInformation = null,
        public array $websites = [],
    ) {}
}
