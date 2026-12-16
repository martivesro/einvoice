<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Signature\Certificate;

/** Where and how a participant's access point receives a document type, from SMP service metadata. */
final readonly class Endpoint
{
    /** The Peppol AS4 profile, the only active transport profile (code list 9.8). */
    public const TRANSPORT_AS4_V2 = 'peppol-transport-as4-v2_0';

    public function __construct(
        /** e.g. "peppol-transport-as4-v2_0". */
        public string $transportProfile,
        /** The access point URL. */
        public string $address,
        /** The access point's certificate; null when the SMP gave none or it cannot be read. */
        public ?Certificate $certificate,
        public bool $requireBusinessLevelSignature,
        public ?string $minimumAuthenticationLevel,
        /** Null means "valid since forever". */
        public ?\DateTimeImmutable $serviceActivationDate,
        /** Null means "valid until eternity". */
        public ?\DateTimeImmutable $serviceExpirationDate,
        public string $serviceDescription,
        /** A URL or, often, an e-mail address. */
        public string $technicalContactUrl,
        public ?string $technicalInformationUrl,
    ) {}

    /** Senders must ignore endpoints that are not yet active or have expired (SMP 1.4.0, section 4.3). */
    public function isActiveAt(\DateTimeImmutable $time): bool
    {
        return ($this->serviceActivationDate === null || $this->serviceActivationDate <= $time)
            && ($this->serviceExpirationDate === null || $this->serviceExpirationDate > $time);
    }
}
