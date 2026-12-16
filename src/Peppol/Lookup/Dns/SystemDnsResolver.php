<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Dns;

use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;

/**
 * Resolves through PHP's dns_get_record() and the system resolver.
 *
 * PHP 8.2 to 8.5 on Linux return NAPTR records with the keys order, pref,
 * flags, services, regex and replacement. A name that does not exist gives
 * an empty list; a failed query gives false and a warning, which becomes a
 * DnsLookupException here. Timeouts and retries are those of the system
 * resolver (resolv.conf). DNSSEC is not validated by PHP; see
 * DnsOverHttpsResolver for a validating alternative.
 */
final readonly class SystemDnsResolver implements DnsResolver
{
    public function naptr(string $name): array
    {
        if (!\defined('DNS_NAPTR')) {
            throw new DnsLookupException('This PHP build cannot query NAPTR records (DNS_NAPTR is not defined); use DnsOverHttpsResolver.');
        }
        $warning = null;
        \set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });
        try {
            $answer = \dns_get_record($name, \DNS_NAPTR);
        } finally {
            \restore_error_handler();
        }
        if ($answer === false) {
            throw new DnsLookupException(\sprintf('The NAPTR query for %s failed: %s', $name, $warning ?? 'no answer'));
        }

        $records = [];
        foreach ($answer as $row) {
            if (($row['type'] ?? null) !== 'NAPTR') {
                continue; // a CNAME along the way, for example
            }
            $records[] = new NaptrRecord(
                self::int($row['order'] ?? null),
                self::int($row['pref'] ?? null),
                self::string($row['flags'] ?? null),
                self::string($row['services'] ?? null),
                self::string($row['regex'] ?? null),
                self::string($row['replacement'] ?? null),
            );
        }

        return $records;
    }

    private static function int(mixed $value): int
    {
        return \is_int($value) ? $value : (\is_numeric($value) ? (int) $value : 0);
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
