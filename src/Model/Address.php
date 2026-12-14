<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

final readonly class Address
{
    /** @param list<string> $lines extra address lines beyond the two street lines */
    public function __construct(
        public ?string $street = null,
        public ?string $additionalStreet = null,
        public ?string $city = null,
        public ?string $postalCode = null,
        public ?string $subdivision = null,
        /** ISO 3166-1 alpha-2, as written in the document. */
        public ?string $countryCode = null,
        public array $lines = [],
    ) {}
}
