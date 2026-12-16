<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Dns;

/** One DNS NAPTR resource record (RFC 3403). */
final readonly class NaptrRecord
{
    public function __construct(
        public int $order,
        public int $preference,
        /** e.g. "U" for a U-NAPTR record (RFC 4848). */
        public string $flags,
        /** e.g. "Meta:SMP". */
        public string $services,
        /** A substitution expression "!pattern!replacement!", e.g. "!.*!https://smp.example!". */
        public string $regexp,
        /** A domain name, or "" / "." when the regexp is used. */
        public string $replacement = '',
    ) {}
}
