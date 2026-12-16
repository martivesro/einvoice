<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;

/** Settings of ParticipantLookup; the defaults follow the Peppol specifications. */
final readonly class LookupOptions
{
    public function __construct(
        /**
         * The certificates an SMP signing certificate must chain to. Without
         * them a signature is still checked against the certificate in the
         * answer, and the result says SignatureStatus::SignerNotChecked.
         */
        public ?TrustAnchors $trustAnchors = null,
        /** Throw unless the signature is SignatureStatus::Trusted, instead of reporting a weaker status. */
        public bool $requireTrustedSignature = false,
        /** How long answers stay in the LookupCache, if one is given. */
        public int $cacheTtlSeconds = 3600,
        /** The largest SMP answer read. Large service groups list hundreds of document types. */
        public int $maxResponseBytes = 5 * 1024 * 1024,
        /**
         * Accept an SMP address with "http". SML 1.3.0 requires https, and
         * since 1 February 2026 every SMP must run on https only; leave this
         * off unless you test against an old SMP of your own.
         */
        public bool $allowHttpSmp = false,
        /** A DNS zone of your own, instead of the network's SML zone (a private test SML). */
        public ?string $smlZone = null,
    ) {}
}
