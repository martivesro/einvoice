<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Dns;

use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Resolves over HTTPS with the JSON API that Cloudflare
 * (https://cloudflare-dns.com/dns-query) and Google
 * (https://dns.google/resolve) offer, through your PSR-18 client.
 *
 * For hosts where dns_get_record() cannot query NAPTR, or where you want the
 * answer to come from a validating resolver. With requireDnssec: true an
 * answer without the "AD" (authenticated data) flag is refused; the Peppol
 * SML zones are signed. Note that the resolver you choose learns which
 * participants you look up.
 */
final readonly class DnsOverHttpsResolver implements DnsResolver
{
    public const CLOUDFLARE = 'https://cloudflare-dns.com/dns-query';
    public const GOOGLE = 'https://dns.google/resolve';

    private const TYPE_NAPTR = 35;
    private const MAX_BYTES = 256 * 1024;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private string $endpoint = self::CLOUDFLARE,
        private bool $requireDnssec = false,
    ) {}

    public function naptr(string $name): array
    {
        $url = $this->endpoint . (\str_contains($this->endpoint, '?') ? '&' : '?')
            . \http_build_query(['name' => $name, 'type' => 'NAPTR'], '', '&', \PHP_QUERY_RFC3986);
        $request = $this->requestFactory->createRequest('GET', $url)->withHeader('Accept', 'application/dns-json');
        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new DnsLookupException(\sprintf('The DNS-over-HTTPS query for %s failed: %s', $name, $e->getMessage()), 0, $e);
        }
        if ($response->getStatusCode() !== 200) {
            throw new DnsLookupException(\sprintf('The DNS-over-HTTPS resolver answered HTTP %d for %s.', $response->getStatusCode(), $name));
        }
        $body = (string) $response->getBody();
        if (\strlen($body) > self::MAX_BYTES) {
            throw new DnsLookupException(\sprintf('The DNS-over-HTTPS answer for %s is too large.', $name));
        }
        try {
            $json = \json_decode($body, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new DnsLookupException(\sprintf('The DNS-over-HTTPS answer for %s is not JSON.', $name), 0, $e);
        }
        if (!\is_array($json) || !\is_int($json['Status'] ?? null)) {
            throw new DnsLookupException(\sprintf('The DNS-over-HTTPS answer for %s has no status.', $name));
        }
        $status = $json['Status'];
        if ($status === 3) {
            return []; // NXDOMAIN: the name does not exist
        }
        if ($status !== 0) {
            throw new DnsLookupException(\sprintf('The DNS query for %s failed with DNS status %d.', $name, $status));
        }
        if ($this->requireDnssec && ($json['AD'] ?? false) !== true) {
            throw new DnsLookupException(\sprintf('The answer for %s is not DNSSEC-authenticated (no AD flag).', $name));
        }

        $records = [];
        $answers = $json['Answer'] ?? [];
        foreach (\is_array($answers) ? $answers : [] as $answer) {
            if (!\is_array($answer) || ($answer['type'] ?? null) !== self::TYPE_NAPTR || !\is_string($answer['data'] ?? null)) {
                continue;
            }
            $record = self::parse($answer['data']);
            if ($record === null) {
                throw new DnsLookupException(\sprintf('A NAPTR record for %s cannot be read: %s', $name, \substr($answer['data'], 0, 200)));
            }
            $records[] = $record;
        }

        return $records;
    }

    /**
     * Reads the presentation format "100 10 "U" "Meta:SMP" "!.*!https://smp/!" .",
     * with or without quotes around the character strings.
     *
     * @internal
     */
    public static function parse(string $data): ?NaptrRecord
    {
        if (\preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|(\S+)/', $data, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }
        $tokens = [];
        foreach ($matches as $match) {
            $bare = $match[2] ?? null;
            $quoted = $match[1] ?? '';
            $tokens[] = $bare ?? (\preg_replace('/\\\\(.)/', '$1', $quoted) ?? $quoted);
        }
        if (\count($tokens) !== 6 || !\ctype_digit($tokens[0]) || !\ctype_digit($tokens[1])) {
            return null;
        }

        return new NaptrRecord((int) $tokens[0], (int) $tokens[1], $tokens[2], $tokens[3], $tokens[4], $tokens[5] === '.' ? '' : $tokens[5]);
    }
}
