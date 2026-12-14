<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/** The provider's answer to acknowledge(). */
final readonly class Acknowledgement
{
    public function __construct(
        public string $documentId,
        /** "ACKNOWLEDGED" per spec. */
        public ?string $status,
        /** For a repeated acknowledge, providers may return the original time. */
        public ?\DateTimeImmutable $acknowledgedAt,
    ) {}
}
