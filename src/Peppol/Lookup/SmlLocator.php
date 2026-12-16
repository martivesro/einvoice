<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Dns\DnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\NaptrRecord;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;

/**
 * Finds the SMP of a participant through the SML: a U-NAPTR query
 * (service "Meta:SMP") for the name Policy for use of Identifiers 4.4.0,
 * POLICY 7, defines, as SML specification 1.3.0 section 2.1 describes.
 *
 * The CNAME records of the earlier scheme ("B-" + MD5) are not used: since
 * 1 November 2025 the NAPTR lookup is mandatory and the CNAME lookup
 * forbidden (Peppol CNAME to NAPTR Migration Process 1.0.0, section 4.2).
 */
final readonly class SmlLocator
{
    public const SERVICE = 'Meta:SMP';

    private const NOT_REGISTERED = '-';

    public function __construct(
        private DnsResolver $dns,
        private string $smlZone,
        private bool $allowHttp = false,
        private ?LookupCache $cache = null,
        private int $cacheTtlSeconds = 3600,
    ) {}

    /**
     * The SMP base URL without a trailing slash, e.g. "https://smp.example.org/smp",
     * or null when the participant is not registered in this SML.
     *
     * @throws DnsLookupException
     * @throws SmpResponseException the SML record is not a usable SMP address
     */
    public function smpUrl(ParticipantIdentifier $participant): ?string
    {
        $name = $participant->dnsName($this->smlZone);
        $key = 'peppol_sml_' . \hash('sha256', $name);
        $cached = $this->cache?->get($key);
        if ($cached !== null) {
            return $cached === self::NOT_REGISTERED ? null : $cached;
        }

        $url = $this->resolve($name);
        $this->cache?->set($key, $url ?? self::NOT_REGISTERED, $this->cacheTtlSeconds);

        return $url;
    }

    /**
     * @throws DnsLookupException
     * @throws SmpResponseException
     */
    private function resolve(string $name): ?string
    {
        $candidates = \array_values(\array_filter(
            $this->dns->naptr($name),
            static fn(NaptrRecord $record): bool => \strcasecmp($record->services, self::SERVICE) === 0
                && \strcasecmp($record->flags, 'U') === 0,
        ));
        if ($candidates === []) {
            return null;
        }
        \usort($candidates, static fn(NaptrRecord $a, NaptrRecord $b): int => [$a->order, $a->preference] <=> [$b->order, $b->preference]);

        $url = self::applyRegexp($candidates[0]->regexp, $name);
        if ($url === null) {
            throw new SmpResponseException(\sprintf('The SML record of %s has a regular expression that cannot be applied: %s', $name, \substr($candidates[0]->regexp, 0, 200)));
        }

        return self::checkUrl($url, $this->allowHttp, \sprintf('The SMP address in the SML record of %s', $name));
    }

    /**
     * Applies an RFC 3402 substitution expression ("!pattern!replacement!flags")
     * to the application unique string, here the queried name. Returns null
     * when the expression is malformed or does not match.
     *
     * @internal
     */
    public static function applyRegexp(string $expression, string $subject): ?string
    {
        if (\strlen($expression) < 3) {
            return null;
        }
        $delimiter = $expression[0];
        if (\ctype_alnum($delimiter) || $delimiter === '\\') {
            return null;
        }
        $parts = [];
        $current = '';
        $length = \strlen($expression);
        for ($i = 1; $i < $length; ++$i) {
            $char = $expression[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $current .= $char . $expression[++$i];
                continue;
            }
            if ($char === $delimiter && \count($parts) < 2) {
                $parts[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (\count($parts) !== 2 || !\in_array($current, ['', 'i'], true)) {
            return null;
        }
        [$pattern, $replacement] = $parts;
        $pattern = \str_replace('\\' . $delimiter, $delimiter, $pattern);
        $pcre = '#' . \str_replace('#', '\#', $pattern) . '#' . ($current === 'i' ? 'i' : '');
        $matched = @\preg_match($pcre, $subject, $groups);
        if ($matched !== 1) {
            return null;
        }

        // In the replacement, \1 to \9 are back-references; any other escaped character stands for itself.
        $result = '';
        $length = \strlen($replacement);
        for ($i = 0; $i < $length; ++$i) {
            $char = $replacement[$i];
            if ($char === '\\' && $i + 1 < $length) {
                $next = $replacement[++$i];
                $result .= \ctype_digit($next) && $next !== '0' ? ($groups[(int) $next] ?? '') : $next;
                continue;
            }
            $result .= $char;
        }

        return $result;
    }

    /**
     * The URL rules of SML 1.3.0 section 2.1.1: https only, no user
     * information, no query, no fragment. Returns it without a trailing slash.
     *
     * @throws SmpResponseException
     *
     * @internal
     */
    public static function checkUrl(string $url, bool $allowHttp, string $what): string
    {
        $parts = \parse_url($url);
        $scheme = \is_array($parts) ? \strtolower($parts['scheme'] ?? '') : '';
        $problem = match (true) {
            !\is_array($parts), !isset($parts['host']) || $parts['host'] === '' => 'is not an absolute URL',
            $scheme !== 'https' && !($allowHttp && $scheme === 'http') => 'does not use https',
            isset($parts['user']) || isset($parts['pass']) => 'contains user information',
            isset($parts['query']) || isset($parts['fragment']) || \str_contains($url, '?') || \str_contains($url, '#') => 'contains a query or fragment',
            \preg_match('/[\s"<>\\\\^`{|}]/', $url) === 1 => 'contains characters a URL cannot hold',
            default => null,
        };
        if ($problem !== null) {
            throw new SmpResponseException(\sprintf('%s %s: "%s".', $what, $problem, \substr($url, 0, 200)));
        }

        return \rtrim($url, '/');
    }
}
