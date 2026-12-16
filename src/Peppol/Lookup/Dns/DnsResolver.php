<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Dns;

use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;

/** Answers the one DNS question the Peppol lookup asks: the NAPTR records of a name. */
interface DnsResolver
{
    /**
     * @return list<NaptrRecord> empty when the name does not exist or has no NAPTR record
     *
     * @throws DnsLookupException when the query itself fails
     */
    public function naptr(string $name): array;
}
