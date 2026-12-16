<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Signature;

/** The outcome of checking the XML signature of an SMP answer. */
final readonly class SignatureCheck
{
    public function __construct(
        public SignatureStatus $status,
        /** The certificate that made the signature, as found in the answer; null when not checked. */
        public ?Certificate $signer,
        /** Why the status is not Trusted, in English. */
        public string $note,
    ) {}

    public function isTrusted(): bool
    {
        return $this->status === SignatureStatus::Trusted;
    }
}
