<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Directory;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Optional: searches the Peppol Directory (directory.peppol.eu) by name,
 * VAT number or any text, through its public JSON search API 1.0.
 *
 * The directory shows the business cards SMPs choose to publish. It is not
 * signed, not complete (publishing a card is optional) and may lag behind
 * the SML. Use it to find a participant identifier; use ParticipantLookup to
 * decide whether and where to send.
 */
final readonly class PeppolDirectoryClient
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private string $baseUrl;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        PeppolNetwork|string $network = PeppolNetwork::Production,
    ) {
        $this->baseUrl = \rtrim($network instanceof PeppolNetwork ? $network->directoryUrl() : $network, '/');
    }

    /**
     * Free-text search over names, identifiers and other card fields.
     *
     * @param string|null $country ISO 3166-1 alpha-2 country code to narrow the search
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    public function search(string $query, ?string $country = null, int $resultsPerPage = 20, int $page = 0): DirectorySearchResult
    {
        $parameters = ['q' => $query];
        if ($country !== null) {
            $parameters['country'] = \strtoupper($country);
        }

        return $this->query($parameters, $resultsPerPage, $page);
    }

    /**
     * The business card of one participant, or null when the directory has none.
     *
     * @throws InvalidValueException
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    public function participant(ParticipantIdentifier|ParticipantId|string $participant): ?DirectoryMatch
    {
        $id = ParticipantIdentifier::from($participant);

        return $this->query(['participant' => $id->uri()], 1, 0)->matches[0] ?? null;
    }

    /**
     * @param array<string, string> $parameters
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    private function query(array $parameters, int $resultsPerPage, int $page): DirectorySearchResult
    {
        $parameters['rpc'] = (string) \max(1, \min(100, $resultsPerPage));
        $parameters['rpi'] = (string) \max(0, $page);
        $url = $this->baseUrl . '/search/1.0/json?' . \http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986);
        try {
            $response = $this->httpClient->sendRequest($this->requestFactory->createRequest('GET', $url)->withHeader('Accept', 'application/json'));
        } catch (ClientExceptionInterface $e) {
            throw new SmpTransportException(\sprintf('The Peppol Directory could not be reached: %s', $e->getMessage()), 0, $e);
        }
        if ($response->getStatusCode() !== 200) {
            throw new SmpResponseException(\sprintf('The Peppol Directory answered HTTP %d.', $response->getStatusCode()));
        }
        $body = (string) $response->getBody();
        if (\strlen($body) > self::MAX_BYTES) {
            throw new SmpResponseException('The Peppol Directory answer is too large.');
        }
        try {
            $json = \json_decode($body, true, 32, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new SmpResponseException('The Peppol Directory answer is not JSON.', 0, $e);
        }
        if (!\is_array($json) || !\is_int($json['total-result-count'] ?? null)) {
            throw new SmpResponseException('The Peppol Directory answer has no result count.');
        }

        $matches = [];
        foreach (self::list($json['matches'] ?? null) as $match) {
            $participant = self::array($match['participantID'] ?? null);
            $value = self::string($participant['value'] ?? null);
            if ($value === null) {
                continue;
            }
            $documentTypes = [];
            foreach (self::list($match['docTypes'] ?? null) as $type) {
                $scheme = self::string($type['scheme'] ?? null);
                $typeValue = self::string($type['value'] ?? null);
                if ($scheme !== null && $typeValue !== null) {
                    $documentTypes[] = new DocumentTypeIdentifier($scheme, $typeValue);
                }
            }
            $entities = [];
            foreach (self::list($match['entities'] ?? null) as $entity) {
                $entities[] = self::entity($entity);
            }
            $matches[] = new DirectoryMatch($value, $entities, $documentTypes);
        }

        return new DirectorySearchResult($json['total-result-count'], $matches);
    }

    /** @param array<mixed> $entity */
    private static function entity(array $entity): DirectoryEntity
    {
        $names = [];
        foreach (self::list($entity['name'] ?? null) as $name) {
            $text = self::string($name['name'] ?? null);
            if ($text !== null) {
                $names[] = $text;
            }
        }
        $identifiers = [];
        foreach (self::list($entity['identifiers'] ?? null) as $identifier) {
            $scheme = self::string($identifier['scheme'] ?? null);
            $value = self::string($identifier['value'] ?? null);
            if ($scheme !== null && $value !== null) {
                $identifiers[] = [$scheme, $value];
            }
        }
        $websites = [];
        $rawWebsites = $entity['websites'] ?? null;
        foreach (\is_array($rawWebsites) ? $rawWebsites : [] as $website) {
            if (\is_string($website)) {
                $websites[] = $website;
            }
        }

        return new DirectoryEntity(
            $names,
            self::string($entity['countryCode'] ?? null),
            self::string($entity['regDate'] ?? null),
            $identifiers,
            self::string($entity['geoInfo'] ?? null),
            $websites,
        );
    }

    /** @return list<array<mixed>> the array elements of a JSON list */
    private static function list(mixed $value): array
    {
        $items = [];
        foreach (\is_array($value) ? $value : [] as $item) {
            if (\is_array($item)) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** @return array<mixed> */
    private static function array(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private static function string(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
