<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

/**
 * The Peppol network to look participants up in, by the DNS zone of its
 * Service Metadata Locator.
 *
 * Since OpenPeppol took the SML over from the European Commission (lookup
 * deadline 31 August 2026), the zones are under tech.peppol.org. The former
 * zones edelivery.tech.ec.europa.eu and acc.edelivery.tech.ec.europa.eu no
 * longer answer participant lookups (checked 16 December 2026).
 */
enum PeppolNetwork: string
{
    case Production = 'production';
    case Test = 'test';

    public function smlZone(): string
    {
        return match ($this) {
            self::Production => 'participant.sml.prod.tech.peppol.org',
            self::Test => 'participant.sml.test.tech.peppol.org',
        };
    }

    /** The base URL of the Peppol Directory of this network. */
    public function directoryUrl(): string
    {
        return match ($this) {
            self::Production => 'https://directory.peppol.eu',
            self::Test => 'https://test-directory.peppol.eu',
        };
    }
}
