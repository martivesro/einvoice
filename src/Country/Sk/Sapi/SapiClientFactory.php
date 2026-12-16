<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Exception\InvalidValueException;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Builds SAPI-SK clients from values known only at run time, for applications
 * that keep provider credentials per customer (in a database, a vault)
 * instead of in configuration.
 *
 * The HTTP client, the PSR-17 factories, the clock, the token store and the
 * default options are given once; the base URL, the credentials and the
 * participant come with each create() call. Every client built by one factory
 * shares its token store, so a second client for the same provider account
 * and scope reuses the token instead of fetching a new one.
 *
 * Framework bridges can wrap this class instead of repeating it.
 */
final readonly class SapiClientFactory
{
    private TokenStore $tokenStore;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private ?ClockInterface $clock = null,
        ?TokenStore $tokenStore = null,
        /** Used by create() when it gets no options of its own. */
        private SapiOptions $defaultOptions = new SapiOptions(),
    ) {
        $this->tokenStore = $tokenStore ?? new InMemoryTokenStore();
    }

    /**
     * @param string               $baseUrl     the provider's SAPI root including the "/sapi" prefix
     * @param ParticipantId|string $participant the company the client acts for: a ParticipantId,
     *                                          "0245:<DIČ>", "iso6523-actorid-upis::0245:<DIČ>" or a bare DIČ
     * @param SapiOptions|null     $options     provider differences; the factory's default options when null
     *
     * @throws InvalidArgumentException the participant is not a Slovak Peppol participant or DIČ,
     *                                  or the base URL is not usable
     */
    public function create(
        string $baseUrl,
        ClientCredentials $credentials,
        ParticipantId|string $participant,
        ?SapiOptions $options = null,
    ): SapiClient {
        return new SapiClient(
            $baseUrl,
            $credentials,
            $participant instanceof ParticipantId ? $participant : self::participant($participant),
            $this->httpClient,
            $this->requestFactory,
            $this->streamFactory,
            $options ?? $this->defaultOptions,
            $this->tokenStore,
            $this->clock,
        );
    }

    /**
     * create() with the client id and secret as plain strings.
     *
     * @throws InvalidArgumentException as create(), or the id or secret is empty
     */
    public function createWithSecret(
        string $baseUrl,
        string $clientId,
        #[\SensitiveParameter]
        string $clientSecret,
        ParticipantId|string $participant,
        ?SapiOptions $options = null,
    ): SapiClient {
        return $this->create($baseUrl, new ClientCredentials($clientId, $clientSecret), $participant, $options);
    }

    /** The store every client of this factory shares. */
    public function tokenStore(): TokenStore
    {
        return $this->tokenStore;
    }

    /**
     * ParticipantId::fromString() with the SAPI exception type, so callers of
     * the factory catch one family of exceptions.
     *
     * @throws InvalidArgumentException
     */
    public static function participant(string $value): ParticipantId
    {
        try {
            return ParticipantId::fromString($value);
        } catch (InvalidValueException $e) {
            throw new InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['tokenStore' => $this->tokenStore::class, 'defaultOptions' => $this->defaultOptions];
    }
}
