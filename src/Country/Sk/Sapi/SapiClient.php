<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AccessDeniedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AuthenticationFailedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\NotFoundException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderRejectedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderServerException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\RateLimitedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ResponseTooLargeException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\SapiException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\TransportException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\UnexpectedResponseException;
use Martive\EInvoice\Country\Sk\Sapi\Internal\JsonObject;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\ReadResult;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Client for SAPI-SK 1.0, the Slovak standard API between business software
 * and a Peppol access point provider ("digitálny poštár").
 *
 * One client acts for one company, the participant sent in the
 * X-Peppol-Participant-Id header. For several companies under one provider
 * account use forParticipant(): the copies share the access token.
 *
 * Reading does not acknowledge. listReceived() and fetchDocument() leave the
 * document's state untouched; only acknowledge() marks it ACKNOWLEDGED, which
 * tells the provider the document was handed over to software. Call it after
 * you have stored the document safely. If two systems consume the same inbox
 * (say an accounting package and an archive), let only the last one
 * acknowledge, or have both read without acknowledging and filter by your own
 * bookkeeping instead of by status.
 *
 * Tokens are fetched on demand with the OAuth 2.0 client-credentials grant,
 * kept in the TokenStore until shortly before they expire, and refreshed once
 * when the provider answers 401 to a call, after which the call is retried
 * once. The refresh-token operations of the spec (/auth/renew) are not used:
 * the client credentials are always at hand, and a long-lived refresh token
 * would be one more secret to store.
 *
 * Every method throws only SapiException implementations (fetchInvoice() also
 * the reader's exceptions). No message carries the client secret or a token.
 */
final readonly class SapiClient
{
    public const PARTICIPANT_HEADER = 'X-Peppol-Participant-Id';

    public const IDEMPOTENCY_HEADER = 'Idempotency-Key';

    /** The spec's "uuid" format for the Idempotency-Key header: any version, either case. */
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    /** Spec bounds of the list "limit" parameter. */
    public const MAX_PAGE_SIZE = 100;

    /** Error bodies are small; more than this is not worth reading. */
    private const MAX_ERROR_BODY_BYTES = 1024 * 1024;

    /** Used if a token response lacks expires_in (required by the spec). Short on purpose. */
    private const FALLBACK_TOKEN_LIFETIME_SECONDS = 300;

    private string $baseUrl;

    private string $tokenUrl;

    private string $tokenKey;

    private TokenStore $tokenStore;

    private ClockInterface $clock;

    private InvoiceReader $invoiceReader;

    /**
     * @param string $baseUrl the provider's SAPI root including the "/sapi" prefix, e.g. "https://provider.example/sapi"
     */
    public function __construct(
        string $baseUrl,
        private ClientCredentials $credentials,
        private ParticipantId $participantId,
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private SapiOptions $options = new SapiOptions(),
        ?TokenStore $tokenStore = null,
        ?ClockInterface $clock = null,
        ?InvoiceReader $invoiceReader = null,
    ) {
        $this->baseUrl = self::checkUrl(\rtrim($baseUrl, '/'), $options->allowInsecureHttp, 'base URL');
        $this->tokenUrl = \preg_match('#^[a-z][a-z0-9+.-]*://#i', $options->tokenEndpoint) === 1
            ? self::checkUrl($options->tokenEndpoint, $options->allowInsecureHttp, 'token endpoint')
            : $this->baseUrl . '/' . \ltrim($options->tokenEndpoint, '/');
        // Never derived from the secret: keys may end up in a shared cache.
        $this->tokenKey = 'sapi-sk.' . \hash('sha256', $this->tokenUrl . "\n" . $credentials->clientId . "\n" . ($options->scope ?? ''));
        $this->tokenStore = $tokenStore ?? new InMemoryTokenStore();
        $this->clock = $clock ?? new SystemClock();
        $this->invoiceReader = $invoiceReader ?? new InvoiceReader($options->maxDocumentBytes);
    }

    /** The same provider account acting for another company; shares the token store. */
    public function forParticipant(ParticipantId $participantId): self
    {
        return new self(
            $this->baseUrl,
            $this->credentials,
            $participantId,
            $this->httpClient,
            $this->requestFactory,
            $this->streamFactory,
            $this->options,
            $this->tokenStore,
            $this->clock,
            $this->invoiceReader,
        );
    }

    public function participantId(): ParticipantId
    {
        return $this->participantId;
    }

    /**
     * Every received document matching the filter, oldest first, fetched
     * lazily page by page. Typical use: status Received, fetch and store each
     * document, then acknowledge it.
     *
     * @param int|null    $pageSize  documents per request, 1 to 100; null leaves the provider default (20 per spec)
     * @param string|null $pageToken resume from a nextPageToken saved earlier
     */
    public function listReceived(
        ?ReceivedDocumentStatus $status = null,
        ?int $pageSize = null,
        ?string $pageToken = null,
    ): ReceivedDocumentList {
        self::checkPageSize($pageSize);

        return new ReceivedDocumentList(
            fn(?string $token): ReceivedDocumentPage => $this->listReceivedPage($status, $pageSize, $token),
            $pageToken,
        );
    }

    /**
     * One page of received documents, for callers that keep the cursor themselves.
     *
     * @throws SapiException
     */
    public function listReceivedPage(
        ?ReceivedDocumentStatus $status = null,
        ?int $pageSize = null,
        ?string $pageToken = null,
    ): ReceivedDocumentPage {
        self::checkPageSize($pageSize);
        $query = [];
        if ($pageToken !== null && $pageToken !== '') {
            $query['pageToken'] = $pageToken;
        }
        if ($pageSize !== null) {
            $query['limit'] = (string) $pageSize;
        }
        if ($status !== null) {
            $query['status'] = $status->value;
        }

        $context = 'SAPI GET /document/receive';
        $json = $this->call('GET', '/document/receive', $query, null, [], $context);
        // Strict here on purpose: reading a renamed or wrapped list as "empty"
        // would silently hide an inbox.
        if (!$json->has('documents')) {
            throw new UnexpectedResponseException($context . ': the response has no "documents".');
        }
        $documents = [];
        foreach ($json->objects('documents') as $item) {
            $documents[] = self::summary($item, null, $context);
        }
        $next = $json->string('nextPageToken');

        return new ReceivedDocumentPage($documents, $next === '' ? null : $next);
    }

    /**
     * One received document with its payload exactly as delivered.
     * Does not acknowledge it.
     *
     * @throws SapiException
     */
    public function fetchDocument(string $documentId): ReceivedDocument
    {
        $path = self::documentPath($documentId);
        $context = 'SAPI GET ' . $path;
        $json = $this->call('GET', $path, [], null, [], $context);

        $metadata = $json->object('metadata');
        $payload = $json->requiredString('payload', $context);
        if (\strlen($payload) > $this->options->maxDocumentBytes) {
            throw new ResponseTooLargeException(\sprintf(
                '%s: the document is larger than the limit of %d bytes.',
                $context,
                $this->options->maxDocumentBytes,
            ));
        }

        return new ReceivedDocument(
            $metadata === null
                ? new ReceivedDocumentSummary($documentId, null, null, null, null, null)
                : self::summary($metadata, $documentId, $context),
            $payload,
            $json->string('payloadFormat'),
        );
    }

    /**
     * fetchDocument() and InvoiceReader::read() in one step. Does not acknowledge.
     *
     * @throws SapiException
     * @throws UnsafeXmlException
     * @throws MalformedXmlException
     * @throws UnsupportedDocumentException
     * @throws InvalidValueException
     */
    public function fetchInvoice(string $documentId): ReadResult
    {
        return $this->invoiceReader->read($this->fetchDocument($documentId)->payload);
    }

    /**
     * Marks the document ACKNOWLEDGED: handed over to software. Idempotent at
     * the provider, so repeating it after a lost response is safe.
     *
     * @throws SapiException
     */
    public function acknowledge(string $documentId): Acknowledgement
    {
        $path = self::documentPath($documentId) . '/acknowledge';
        $json = $this->call('POST', $path, [], null, [], 'SAPI POST ' . $path);

        return new Acknowledgement(
            $json->string('documentId') ?? $documentId,
            $json->string('status'),
            $json->dateTime('acknowledgedDateTime'),
        );
    }

    /**
     * Submits a UBL document for Peppol delivery.
     *
     * The idempotency key must be a UUID, unique per document and reused for
     * every retry of the same document (keys expire after 24 hours at the
     * provider). Retrying with a new key after a timeout can send the invoice
     * twice. A SHA-256 checksum of the payload is always included.
     *
     * A REJECTED status is returned, not thrown; HTTP errors are thrown.
     *
     * @throws SapiException
     */
    public function send(string $ublXml, SendMetadata $metadata, string $idempotencyKey): SendResult
    {
        if ($ublXml === '') {
            throw new InvalidArgumentException('The document to send is empty.');
        }
        if (\preg_match(self::UUID_PATTERN, $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('The idempotency key must be a UUID (e.g. "550e8400-e29b-41d4-a716-446655440000"), as SAPI-SK requires.');
        }

        try {
            $body = \json_encode([
                'metadata' => [
                    'documentId' => $metadata->documentId,
                    'documentTypeId' => $metadata->documentTypeId,
                    'processId' => $metadata->processId,
                    'senderParticipantId' => (string) $this->participantId,
                    'receiverParticipantId' => $metadata->receiverParticipantId,
                    'creationDateTime' => $metadata->creationDateTime
                        ->setTimezone(new \DateTimeZone('UTC'))
                        ->format('Y-m-d\TH:i:s\Z'),
                ],
                'payload' => $ublXml,
                'payloadFormat' => 'XML',
                'checksum' => \hash('sha256', $ublXml),
            ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('The document and its metadata must be UTF-8: ' . $e->getMessage(), 0, $e);
        }

        $context = 'SAPI POST /document/send';
        $json = $this->call('POST', '/document/send', [], $body, [self::IDEMPOTENCY_HEADER => $idempotencyKey], $context);
        $rawStatus = $json->string('status');

        return new SendResult(
            $json->requiredString('providerDocumentId', $context),
            $rawStatus === null ? null : SendStatus::tryFrom($rawStatus),
            $rawStatus,
            $json->dateTime('receivedAt'),
            $json->dateTime('timestamp'),
        );
    }

    /**
     * Keeps dumps of the client short and free of credentials: the injected
     * HTTP client may hold requests with the bearer token.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'tokenUrl' => $this->tokenUrl,
            'participantId' => (string) $this->participantId,
            'credentials' => $this->credentials,
            'options' => $this->options,
        ];
    }

    /**
     * An authenticated resource call with one refresh-and-retry on 401.
     *
     * @param array<string, string> $query
     * @param array<string, string> $headers
     *
     * @throws SapiException
     */
    private function call(string $method, string $path, array $query, ?string $body, array $headers, string $context): JsonObject
    {
        $url = $this->baseUrl . $path . ($query === [] ? '' : '?' . \http_build_query($query, '', '&', \PHP_QUERY_RFC3986));

        $token = $this->accessToken(false, $context);
        $response = $this->transport($this->resourceRequest($method, $url, $token, $body, $headers), $context, [$token]);
        if ($response->getStatusCode() === 401) {
            // Revoked or rotated early: the cached expiry was not the truth.
            $this->tokenStore->delete($this->tokenKey);
            $retryToken = $this->accessToken(true, $context);
            $response = $this->transport($this->resourceRequest($method, $url, $retryToken, $body, $headers), $context, [$token, $retryToken]);
            $token = $retryToken;
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw $this->httpError($response, $context, [$token], false);
        }

        return JsonObject::decode($this->body($response, $context), $context);
    }

    /** @throws SapiException */
    private function accessToken(bool $forceRefresh, string $callContext): string
    {
        $now = $this->clock->now();
        if (!$forceRefresh) {
            $cached = $this->tokenStore->get($this->tokenKey);
            if ($cached !== null && $cached->isValidAt($now, $this->options->tokenRefreshMarginSeconds)) {
                return $cached->value;
            }
        }

        $fields = [
            'grant_type' => 'client_credentials',
            'client_id' => $this->credentials->clientId,
            'client_secret' => $this->credentials->secret(),
        ];
        if ($this->options->scope !== null) {
            $fields['scope'] = $this->options->scope;
        }
        try {
            // JSON, as the SAPI-SK OpenAPI document defines; not the form encoding of RFC 6749.
            $body = \json_encode($fields, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        } catch (\JsonException) {
            throw new InvalidArgumentException('The client credentials and scope must be UTF-8.');
        }
        $request = $this->requestFactory->createRequest('POST', $this->tokenUrl)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream($body));
        $request = $this->withCommonHeaders($request);

        $context = 'SAPI token request (for ' . $callContext . ')';
        $response = $this->transport($request, $context, []);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw $this->httpError($response, $context, [], true);
        }

        $json = JsonObject::decode($this->body($response, $context), $context);
        $value = $json->requiredString('access_token', $context);
        $type = $json->string('token_type');
        if ($type !== null && \strcasecmp($type, 'Bearer') !== 0) {
            throw new UnexpectedResponseException(\sprintf('%s: unsupported token type "%s".', $context, \substr($type, 0, 32)));
        }
        $lifetime = $json->int('expires_in') ?? self::FALLBACK_TOKEN_LIFETIME_SECONDS;

        $this->tokenStore->save(
            $this->tokenKey,
            new AccessToken($value, $now->setTimestamp($now->getTimestamp() + $lifetime)),
        );

        return $value;
    }

    /** @param array<string, string> $headers */
    private function resourceRequest(string $method, string $url, string $token, ?string $body, array $headers): RequestInterface
    {
        $request = $this->withCommonHeaders($this->requestFactory->createRequest($method, $url))
            ->withHeader('Authorization', 'Bearer ' . $token)
            ->withHeader(self::PARTICIPANT_HEADER, (string) $this->participantId);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($body));
        }

        return $request;
    }

    private function withCommonHeaders(RequestInterface $request): RequestInterface
    {
        foreach ($this->options->extraHeaders as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request->withHeader('Accept', 'application/json');
    }

    /**
     * @param list<string> $secrets tokens to redact besides the client secret
     *
     * @throws TransportException
     */
    private function transport(RequestInterface $request, string $context, array $secrets): ResponseInterface
    {
        try {
            return $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $message = $this->redact($e->getMessage(), $secrets);
            // Keep the original as "previous" for debugging, unless its own
            // message would put a secret into the log next to ours.
            throw new TransportException(\sprintf('%s failed: %s', $context, $message), 0, $message === $e->getMessage() ? $e : null);
        }
    }

    /**
     * Reads a success body within the response limit.
     *
     * @throws SapiException
     */
    private function body(ResponseInterface $response, string $context): string
    {
        $body = $this->readLimited($response, $this->options->maxResponseBytes, $context);
        if ($body === null) {
            throw new ResponseTooLargeException(\sprintf(
                '%s: the response is larger than the limit of %d bytes.',
                $context,
                $this->options->maxResponseBytes,
            ));
        }

        return $body;
    }

    /**
     * Reads at most $limit bytes; null if the body is longer. Never trusts
     * Content-Length alone, because streamed responses often have none.
     *
     * @throws TransportException
     */
    private function readLimited(ResponseInterface $response, int $limit, string $context): ?string
    {
        $stream = $response->getBody();
        try {
            $size = $stream->getSize();
            if ($size !== null && $size > $limit) {
                return null;
            }
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $buffer = '';
            while (!$stream->eof()) {
                $chunk = $stream->read(65536);
                if ($chunk === '') {
                    break;
                }
                $buffer .= $chunk;
                if (\strlen($buffer) > $limit) {
                    return null;
                }
            }

            return $buffer;
        } catch (\RuntimeException $e) {
            throw new TransportException(\sprintf('%s: reading the response failed: %s', $context, $this->redact($e->getMessage(), [])), 0, $e);
        }
    }

    /**
     * Maps an HTTP error status to the matching exception, following the
     * status-to-category table of the SAPI-SK spec.
     *
     * @param list<string> $secrets
     */
    private function httpError(ResponseInterface $response, string $context, array $secrets, bool $tokenRequest): SapiException
    {
        $status = $response->getStatusCode();
        $class = match (true) {
            $status === 429 => RateLimitedException::class,
            $tokenRequest && $status >= 400 && $status < 500, $status === 401, $status === 423 => AuthenticationFailedException::class,
            $status === 403 => AccessDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status >= 500 && $status < 600 => ProviderServerException::class,
            $status >= 400 && $status < 500 => ProviderRejectedException::class,
            default => null,
        };
        if ($class === null) {
            return new UnexpectedResponseException(\sprintf('%s: unexpected HTTP status %d.', $context, $status));
        }

        try {
            $body = $this->readLimited($response, self::MAX_ERROR_BODY_BYTES, $context);
        } catch (TransportException) {
            $body = null;
        }
        $error = $body === null ? null : $this->parseError($body, $secrets);

        $message = \sprintf('%s failed with HTTP %d', $context, $status);
        if ($error?->code !== null) {
            $message .= ' [' . self::clip($error->code, 64) . ']';
        }
        if ($error?->message !== null) {
            $message .= ': ' . self::clip($error->message, 500);
        }
        if ($error?->correlationId !== null) {
            $message .= ' (correlation id ' . self::clip($error->correlationId, 64) . ')';
        }

        return new $class($message . '.', $status, $error, $this->retryAfter($response));
    }

    /** @param list<string> $secrets */
    private function parseError(string $body, array $secrets): ?SapiError
    {
        try {
            $json = JsonObject::decode($body, 'error body');
        } catch (UnexpectedResponseException) {
            return null;
        }
        $redact = fn(?string $text): ?string => $text === null ? null : $this->redact($text, $secrets);

        $error = $json->object('error');
        if ($error !== null) {
            $details = [];
            foreach ($error->objects('details') as $detail) {
                $details[] = new SapiErrorDetail(
                    $redact($detail->string('field')),
                    $redact($detail->string('issue')),
                    $redact($detail->string('value')),
                );
            }
            $category = $error->string('category');

            return new SapiError(
                $category === null ? null : ErrorCategory::tryFrom($category),
                $redact($error->string('code')),
                $redact($error->string('message')),
                $details,
                $error->bool('retryable'),
                $redact($error->string('correlation_id')),
            );
        }

        // Some token endpoints answer in the OAuth 2.0 (RFC 6749) shape instead:
        // {"error": "invalid_client", "error_description": "...", ...}.
        $oauthError = $json->string('error');
        if ($oauthError !== null) {
            return new SapiError(
                null,
                $redact($json->string('code') ?? $oauthError),
                $redact($json->string('error_description')),
                [],
                null,
                $redact($json->string('correlation_id')),
            );
        }

        return null;
    }

    /** Retry-After as delta-seconds or an HTTP date; null if absent or unreadable. */
    private function retryAfter(ResponseInterface $response): ?int
    {
        $value = \trim($response->getHeaderLine('Retry-After'));
        if ($value === '') {
            return null;
        }
        if (\preg_match('/^\d{1,9}$/', $value) === 1) {
            return (int) $value;
        }
        $date = \DateTimeImmutable::createFromFormat('D, d M Y H:i:s \G\M\T', $value, new \DateTimeZone('UTC'));
        if ($date === false) {
            return null;
        }

        return \max(0, $date->getTimestamp() - $this->clock->now()->getTimestamp());
    }

    /** @param list<string> $secrets */
    private function redact(string $text, array $secrets): string
    {
        $secrets[] = $this->credentials->secret();
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $text = \str_replace($secret, '[redacted]', $text);
            }
        }

        return $text;
    }

    /** @throws UnexpectedResponseException */
    private static function summary(JsonObject $json, ?string $fallbackId, string $context): ReceivedDocumentSummary
    {
        $id = $json->string('documentId');

        return new ReceivedDocumentSummary(
            $id === null || $id === '' ? $fallbackId ?? $json->requiredString('documentId', $context) : $id,
            $json->string('documentTypeId'),
            $json->string('processId'),
            $json->string('senderParticipantId'),
            $json->string('receiverParticipantId'),
            $json->dateTime('creationDateTime'),
        );
    }

    private static function documentPath(string $documentId): string
    {
        if (\trim($documentId) === '') {
            throw new InvalidArgumentException('The document id must not be empty.');
        }

        return '/document/receive/' . \rawurlencode($documentId);
    }

    private static function checkPageSize(?int $pageSize): void
    {
        if ($pageSize !== null && ($pageSize < 1 || $pageSize > self::MAX_PAGE_SIZE)) {
            throw new InvalidArgumentException(\sprintf('The page size must be between 1 and %d.', self::MAX_PAGE_SIZE));
        }
    }

    private static function checkUrl(string $url, bool $allowHttp, string $what): string
    {
        $pattern = $allowHttp ? '#^https?://[^/?\#\s]+(/[^?\#\s]*)?$#i' : '#^https://[^/?\#\s]+(/[^?\#\s]*)?$#i';
        if (\preg_match($pattern, $url) !== 1) {
            throw new InvalidArgumentException(\sprintf(
                'The %s must be an %s URL without query or fragment.',
                $what,
                $allowHttp ? 'http(s)' : 'https',
            ));
        }

        return $url;
    }

    private static function clip(string $text, int $length): string
    {
        if (\strlen($text) <= $length) {
            return $text;
        }

        return (\preg_match('/^.{0,' . $length . '}/su', $text, $match) === 1 ? $match[0] : \substr($text, 0, $length)) . '…';
    }
}
