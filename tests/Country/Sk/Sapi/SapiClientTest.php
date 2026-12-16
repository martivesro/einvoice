<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\AccessToken;
use Martive\EInvoice\Country\Sk\Sapi\ClientCredentials;
use Martive\EInvoice\Country\Sk\Sapi\ErrorCategory;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AccessDeniedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AuthenticationFailedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\NotFoundException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderRejectedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderServerException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\RateLimitedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ResponseTooLargeException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\SapiException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\SapiHttpException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\TransportException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\UnexpectedResponseException;
use Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore;
use Martive\EInvoice\Country\Sk\Sapi\ReceivedDocumentStatus;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoice\Country\Sk\Sapi\SapiOptions;
use Martive\EInvoice\Country\Sk\Sapi\SendMetadata;
use Martive\EInvoice\Country\Sk\Sapi\SendStatus;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoice\Format;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class SapiClientTest extends TestCase
{
    private const BASE_URL = 'https://ap.example/sapi';
    private const CLIENT_ID = 'erp-client-7f3a';
    private const SECRET = 'cs_live_Q9vXk2LmP0sZ';
    private const TOKEN = 'eyJhbGciOiJSUzI1NiJ9.first.sig';
    private const PARTICIPANT = '0245:2021234567';
    private const KEY_1 = '0b6a2f6e-6c1d-4f7a-9a51-3c2d1e0f9a01';
    private const KEY_2 = '0b6a2f6e-6c1d-4f7a-9a51-3c2d1e0f9a02';

    private FakeHttpClient $http;

    private FakeClock $clock;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
        $this->clock = new FakeClock();
    }

    // Authentication

    public function testFetchesATokenWithClientCredentialsThenCallsWithBearerAndParticipantHeader(): void
    {
        $this->http->queue(self::token(), self::json(200, self::listBody(['doc-1'], null)));

        $this->client()->listReceivedPage(ReceivedDocumentStatus::Received, 50);

        self::assertCount(2, $this->http->requests);
        [$tokenRequest, $listRequest] = $this->http->requests;

        self::assertSame('POST', $tokenRequest->getMethod());
        self::assertSame('https://ap.example/sapi/auth/token', (string) $tokenRequest->getUri());
        self::assertSame('application/json', $tokenRequest->getHeaderLine('Content-Type'));
        self::assertSame('application/json', $tokenRequest->getHeaderLine('Accept'));
        self::assertFalse($tokenRequest->hasHeader('Authorization'));
        self::assertFalse($tokenRequest->hasHeader(SapiClient::PARTICIPANT_HEADER));
        self::assertSame([
            'grant_type' => 'client_credentials',
            'client_id' => self::CLIENT_ID,
            'client_secret' => self::SECRET,
        ], self::body($tokenRequest));

        self::assertSame('GET', $listRequest->getMethod());
        self::assertSame('https://ap.example/sapi/document/receive?limit=50&status=RECEIVED', (string) $listRequest->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $listRequest->getHeaderLine('Authorization'));
        self::assertSame(self::PARTICIPANT, $listRequest->getHeaderLine('X-Peppol-Participant-Id'));
        self::assertSame('application/json', $listRequest->getHeaderLine('Accept'));
        self::assertSame('', (string) $listRequest->getBody());
    }

    public function testSendsTheScopeAndExtraHeadersWhenConfigured(): void
    {
        $this->http->queue(self::token(), self::json(200, self::listBody([], null)));

        $this->client(new SapiOptions(
            tokenEndpoint: 'https://login.ap.example/oauth/token',
            scope: 'document:receive',
            extraHeaders: ['X-Tenant-Id' => 'tenant-42'],
        ))->listReceivedPage();

        [$tokenRequest, $listRequest] = $this->http->requests;
        self::assertSame('https://login.ap.example/oauth/token', (string) $tokenRequest->getUri());
        self::assertSame('document:receive', self::body($tokenRequest)['scope'] ?? null);
        self::assertSame('tenant-42', $tokenRequest->getHeaderLine('X-Tenant-Id'));
        self::assertSame('tenant-42', $listRequest->getHeaderLine('X-Tenant-Id'));
        self::assertSame('https://ap.example/sapi/document/receive', (string) $listRequest->getUri());
    }

    /** @return iterable<string, array{int, bool}> */
    public static function tokenAges(): iterable
    {
        // Token lives 900 s, refresh margin 60 s.
        yield 'fresh' => [0, false];
        yield 'just inside the margin' => [839, false];
        yield 'at the margin' => [840, true];
        yield 'expired' => [3600, true];
    }

    #[DataProvider('tokenAges')]
    public function testReusesTheTokenUntilShortlyBeforeItExpires(int $secondsLater, bool $refetched): void
    {
        $client = $this->client();
        $this->http->queue(self::token(), self::json(200, self::listBody([], null)));
        $client->listReceivedPage();

        $this->clock->advance($secondsLater);
        if ($refetched) {
            $this->http->queue(self::token('eyJ.second.sig'));
        }
        $this->http->queue(self::json(200, self::listBody([], null)));
        $client->listReceivedPage();

        $last = $this->http->requests[\count($this->http->requests) - 1];
        self::assertCount($refetched ? 4 : 3, $this->http->requests);
        self::assertSame('Bearer ' . ($refetched ? 'eyJ.second.sig' : self::TOKEN), $last->getHeaderLine('Authorization'));
    }

    public function testSharesTheTokenThroughTheStoreAcrossClientsAndParticipants(): void
    {
        $store = new InMemoryTokenStore();
        $this->http->queue(self::token(), self::json(200, self::listBody([], null)));
        $this->client(store: $store)->listReceivedPage();

        $other = $this->client(store: $store)->forParticipant(self::participant('2029876541'));
        $this->http->queue(self::json(200, self::listBody([], null)));
        $other->listReceivedPage();

        self::assertCount(3, $this->http->requests);
        self::assertSame('0245:2029876541', $this->http->requests[2]->getHeaderLine(SapiClient::PARTICIPANT_HEADER));
        self::assertSame('Bearer ' . self::TOKEN, $this->http->requests[2]->getHeaderLine('Authorization'));
        self::assertSame('0245:2029876541', (string) $other->participantId());
    }

    public function testUsesATokenPutIntoTheStoreByAnotherProcess(): void
    {
        $store = new class implements TokenStore {
            /** @var array<string, AccessToken> */
            public array $saved = [];

            public function get(string $key): AccessToken
            {
                return new AccessToken('eyJ.shared.sig', new \DateTimeImmutable('2027-01-20T08:10:00Z'));
            }

            public function save(string $key, AccessToken $token): void
            {
                $this->saved[$key] = $token;
            }

            public function delete(string $key): void {}
        };
        $this->http->queue(self::json(200, self::listBody([], null)));

        $this->client(store: $store)->listReceivedPage();

        self::assertCount(1, $this->http->requests);
        self::assertSame('Bearer eyJ.shared.sig', $this->http->requests[0]->getHeaderLine('Authorization'));
        self::assertSame([], $store->saved);
    }

    public function testRefreshesTheTokenOnceAndRetriesOnceAfterA401(): void
    {
        $this->http->queue(
            self::token(),
            self::error(401, 'AUTH', 'SAPI-AUTH-002', 'Access token expired.'),
            self::token('eyJ.second.sig'),
            self::json(200, self::listBody(['doc-1'], null)),
        );

        $page = $this->client()->listReceivedPage();

        self::assertSame('doc-1', $page->documents[0]->documentId);
        self::assertCount(4, $this->http->requests);
        self::assertSame('/sapi/auth/token', $this->http->requests[2]->getUri()->getPath());
        self::assertSame('Bearer eyJ.second.sig', $this->http->requests[3]->getHeaderLine('Authorization'));
        self::assertSame((string) $this->http->requests[1]->getUri(), (string) $this->http->requests[3]->getUri());
    }

    public function testGivesUpWhenTheRefreshedTokenIsRefusedToo(): void
    {
        $this->http->queue(
            self::token(),
            self::error(401, 'AUTH', 'SAPI-AUTH-001', 'Invalid token.'),
            self::token('eyJ.second.sig'),
            self::error(401, 'AUTH', 'SAPI-AUTH-001', 'Invalid token.'),
        );

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an exception.');
        } catch (AuthenticationFailedException $e) {
            self::assertSame(401, $e->httpStatus);
            self::assertSame('SAPI-AUTH-001', $e->error?->code);
        }
        self::assertCount(4, $this->http->requests);
        self::assertSame(0, $this->http->pending());
    }

    public function testRefusedCredentialsAreAnAuthenticationFailureInEitherErrorShape(): void
    {
        $this->http->queue(new Response(401, ['Content-Type' => 'application/json'], (string) \json_encode([
            'error' => 'invalid_client',
            'error_description' => 'Client authentication failed.',
            'correlation_id' => 'c0ffee00-0000-4000-8000-000000000001',
        ])));

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an exception.');
        } catch (AuthenticationFailedException $e) {
            self::assertSame('invalid_client', $e->error?->code);
            self::assertSame('Client authentication failed.', $e->error->message);
            self::assertStringContainsString('token request', $e->getMessage());
        }
        self::assertCount(1, $this->http->requests, 'A refused token request is not retried.');
    }

    /** @return iterable<string, array{array<string, mixed>, class-string<\Throwable>}> */
    public static function badTokenResponses(): iterable
    {
        yield 'no access token' => [['token_type' => 'Bearer', 'expires_in' => 900], UnexpectedResponseException::class];
        yield 'empty access token' => [['access_token' => '', 'expires_in' => 900], UnexpectedResponseException::class];
        yield 'other token type' => [['access_token' => 'x', 'token_type' => 'MAC', 'expires_in' => 900], UnexpectedResponseException::class];
    }

    /**
     * @param array<string, mixed>       $body
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('badTokenResponses')]
    public function testRejectsAnUnusableTokenResponse(array $body, string $exception): void
    {
        $this->http->queue(self::json(200, $body));

        $this->expectException($exception);
        $this->client()->listReceivedPage();
    }

    public function testFallsBackToAShortLifetimeWhenTheTokenResponseHasNoExpiry(): void
    {
        $client = $this->client();
        $this->http->queue(self::json(200, ['access_token' => self::TOKEN]), self::json(200, self::listBody([], null)));
        $client->listReceivedPage();

        $this->clock->advance(241);
        $this->http->queue(self::token('eyJ.second.sig'), self::json(200, self::listBody([], null)));
        $client->listReceivedPage();

        self::assertCount(4, $this->http->requests);
    }

    // Receiving

    public function testIteratesLazilyAcrossPages(): void
    {
        $this->http->queue(
            self::token(),
            self::json(200, self::listBody(['doc-1', 'doc-2'], 'MjAyNy0wMS0yMFQwODowMDowMHwy')),
            self::json(200, self::listBody(['doc-3'], 'MjAyNy0wMS0yMFQwODowMDowMHwz')),
            self::json(200, self::listBody([], null)),
        );

        $list = $this->client()->listReceived(ReceivedDocumentStatus::Received, 2);
        self::assertSame(0, $this->http->requestCount(), 'Nothing is requested before iteration.');

        $ids = [];
        foreach ($list as $index => $summary) {
            $ids[$index] = $summary->documentId;
        }

        self::assertSame(['doc-1', 'doc-2', 'doc-3'], $ids);
        self::assertSame('limit=2&status=RECEIVED', $this->http->requests[1]->getUri()->getQuery());
        self::assertSame('pageToken=MjAyNy0wMS0yMFQwODowMDowMHwy&limit=2&status=RECEIVED', $this->http->requests[2]->getUri()->getQuery());
        self::assertSame('pageToken=MjAyNy0wMS0yMFQwODowMDowMHwz&limit=2&status=RECEIVED', $this->http->requests[3]->getUri()->getQuery());
    }

    public function testStopsFetchingWhenTheLoopEndsEarly(): void
    {
        $this->http->queue(self::token(), self::json(200, self::listBody(['doc-1', 'doc-2'], 'next')));

        foreach ($this->client()->listReceived() as $summary) {
            self::assertSame('doc-1', $summary->documentId);
            break;
        }

        self::assertCount(2, $this->http->requests);
    }

    public function testResumesFromASavedPageToken(): void
    {
        $this->http->queue(self::token(), self::json(200, self::listBody(['doc-9'], null)));

        $ids = \array_map(
            static fn($summary): string => $summary->documentId,
            \iterator_to_array($this->client()->listReceived(pageToken: 'saved+cursor/=')),
        );

        self::assertSame(['doc-9'], $ids);
        self::assertSame('pageToken=saved%2Bcursor%2F%3D', $this->http->requests[1]->getUri()->getQuery());
    }

    public function testStopsWhenTheProviderRepeatsAPageToken(): void
    {
        $this->http->queue(
            self::token(),
            self::json(200, self::listBody(['doc-1'], 'same')),
            self::json(200, self::listBody(['doc-2'], 'same')),
        );

        $this->expectException(UnexpectedResponseException::class);
        \iterator_to_array($this->client()->listReceived());
    }

    public function testReadsListEntriesLeniently(): void
    {
        $this->http->queue(self::token(), self::json(200, [
            'documents' => [
                [
                    'documentId' => 'doc-1',
                    'documentTypeId' => SendMetadata::DOCUMENT_TYPE_INVOICE,
                    'processId' => SendMetadata::PROCESS_BILLING,
                    'senderParticipantId' => '0245:2029876541',
                    'receiverParticipantId' => self::PARTICIPANT,
                    'creationDateTime' => '2027-01-15T09:12:44.123Z',
                    'providerSpecificField' => ['ignored' => true],
                ],
                ['documentId' => 'doc-2', 'creationDateTime' => 'yesterday', 'senderParticipantId' => 42],
                'not an object',
            ],
            'nextPageToken' => '',
            'totalCount' => 2,
        ]));

        $page = $this->client()->listReceivedPage();

        self::assertCount(2, $page->documents);
        self::assertNull($page->nextPageToken, 'An empty token means no next page.');
        [$full, $sparse] = $page->documents;
        self::assertSame('0245:2029876541', $full->senderParticipantId);
        self::assertSame(self::PARTICIPANT, $full->receiverParticipantId);
        self::assertSame(SendMetadata::PROCESS_BILLING, $full->processId);
        self::assertSame(SendMetadata::DOCUMENT_TYPE_INVOICE, $full->documentTypeId);
        self::assertSame('2027-01-15T09:12:44.123+00:00', $full->creationDateTime?->format('Y-m-d\TH:i:s.vP'));
        self::assertNull($sparse->creationDateTime);
        self::assertNull($sparse->senderParticipantId);
        self::assertNull($sparse->documentTypeId);
    }

    /** @return iterable<string, array{string}> */
    public static function unusableLists(): iterable
    {
        yield 'no documents field' => ['{"data": []}'];
        yield 'entry without id' => ['{"documents": [{"documentTypeId": "x"}]}'];
        yield 'malformed JSON' => ['{"documents": ['];
        yield 'JSON array instead of object' => ['[1, 2]'];
        yield 'HTML error page with status 200' => ['<html><body>Maintenance</body></html>'];
    }

    #[DataProvider('unusableLists')]
    public function testRefusesAListItCannotRead(string $body): void
    {
        $this->http->queue(self::token(), new Response(200, ['Content-Type' => 'application/json'], $body));

        $this->expectException(UnexpectedResponseException::class);
        $this->client()->listReceivedPage();
    }

    public function testFetchesTheDocumentBytesUnalteredWithoutAcknowledging(): void
    {
        $xml = self::fixture();
        $this->http->queue(self::token(), self::json(200, self::detailBody('INV/2027 01', $xml)));

        $document = $this->client()->fetchDocument('INV/2027 01');

        self::assertSame($xml, $document->payload);
        self::assertSame('XML', $document->payloadFormat);
        self::assertSame('INV/2027 01', $document->metadata->documentId);
        self::assertSame('0245:2029876541', $document->metadata->senderParticipantId);
        self::assertCount(2, $this->http->requests);
        self::assertSame('GET', $this->http->requests[1]->getMethod());
        self::assertSame('/sapi/document/receive/INV%2F2027%2001', $this->http->requests[1]->getUri()->getPath());
        self::assertSame(self::PARTICIPANT, $this->http->requests[1]->getHeaderLine(SapiClient::PARTICIPANT_HEADER));
    }

    public function testFetchesAndParsesTheInvoice(): void
    {
        $this->http->queue(self::token(), self::json(200, self::detailBody('doc-1', self::fixture())));

        $result = $this->client()->fetchInvoice('doc-1');

        self::assertSame(Format::UblInvoice, $result->format);
        self::assertSame('FV-2026/000123', $result->invoice->number);
        self::assertSame('Vzorový dodávateľ s.r.o.', $result->invoice->seller->name);
        self::assertCount(2, $this->http->requests, 'Parsing does not acknowledge either.');
    }

    public function testRefusesADocumentAboveTheSizeLimit(): void
    {
        $this->http->queue(self::token(), self::json(200, self::detailBody('doc-1', self::fixture())));

        $this->expectException(ResponseTooLargeException::class);
        $this->client(new SapiOptions(maxDocumentBytes: 1000))->fetchDocument('doc-1');
    }

    public function testStopsReadingAResponseAboveTheResponseLimit(): void
    {
        $this->http->queue(self::token(), self::json(200, self::detailBody('doc-1', self::fixture())));

        $this->expectException(ResponseTooLargeException::class);
        $this->client(new SapiOptions(maxResponseBytes: 2048))->fetchDocument('doc-1');
    }

    public function testRefusesADocumentWithoutPayload(): void
    {
        $this->http->queue(self::token(), self::json(200, ['metadata' => ['documentId' => 'doc-1'], 'payloadFormat' => 'XML']));

        $this->expectException(UnexpectedResponseException::class);
        $this->client()->fetchDocument('doc-1');
    }

    public function testAcknowledgesExplicitly(): void
    {
        $this->http->queue(self::token(), self::json(200, [
            'documentId' => 'doc-1',
            'status' => 'ACKNOWLEDGED',
            'acknowledgedDateTime' => '2027-01-20T08:00:05Z',
        ]));

        $ack = $this->client()->acknowledge('doc-1');

        self::assertSame('doc-1', $ack->documentId);
        self::assertSame('ACKNOWLEDGED', $ack->status);
        self::assertSame('2027-01-20T08:00:05+00:00', $ack->acknowledgedAt?->format(\DATE_ATOM));
        $request = $this->http->requests[1];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://ap.example/sapi/document/receive/doc-1/acknowledge', (string) $request->getUri());
        self::assertSame('Bearer ' . self::TOKEN, $request->getHeaderLine('Authorization'));
        self::assertSame(self::PARTICIPANT, $request->getHeaderLine(SapiClient::PARTICIPANT_HEADER));
        self::assertSame('', (string) $request->getBody());
    }

    // Sending

    public function testSendsTheDocumentWithMetadataChecksumAndIdempotencyKey(): void
    {
        $xml = self::fixture();
        $this->http->queue(self::token(), self::json(202, [
            'providerDocumentId' => 'b1f2c3d4-5678-49ab-cdef-0123456789ab',
            'status' => 'ACCEPTED',
            'receivedAt' => '2027-01-20T08:00:01.123Z',
            'timestamp' => '2027-01-20T08:00:01.200Z',
        ]));

        $result = $this->client()->send($xml, new SendMetadata(
            'FV-2026/000123',
            '0245:2029876541',
            new \DateTimeImmutable('2027-01-20T09:00:00+01:00'),
        ), '550e8400-e29b-41d4-a716-446655440000');

        self::assertTrue($result->isAccepted());
        self::assertSame('b1f2c3d4-5678-49ab-cdef-0123456789ab', $result->providerDocumentId);
        self::assertSame('2027-01-20T08:00:01', $result->receivedAt?->format('Y-m-d\TH:i:s'));

        $request = $this->http->requests[1];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://ap.example/sapi/document/send', (string) $request->getUri());
        self::assertSame('550e8400-e29b-41d4-a716-446655440000', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame(self::PARTICIPANT, $request->getHeaderLine(SapiClient::PARTICIPANT_HEADER));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame([
            'metadata' => [
                'documentId' => 'FV-2026/000123',
                'documentTypeId' => SendMetadata::DOCUMENT_TYPE_INVOICE,
                'processId' => SendMetadata::PROCESS_BILLING,
                'senderParticipantId' => self::PARTICIPANT,
                'receiverParticipantId' => '0245:2029876541',
                'creationDateTime' => '2027-01-20T08:00:00Z',
            ],
            'payload' => $xml,
            'payloadFormat' => 'XML',
            'checksum' => \hash('sha256', $xml),
        ], self::body($request));
    }

    public function testRetriesASendAfter401WithTheSameKeyAndBody(): void
    {
        $this->http->queue(
            self::token(),
            self::error(401, 'AUTH', 'SAPI-AUTH-002', 'Access token expired.'),
            self::token('eyJ.second.sig'),
            self::json(202, ['providerDocumentId' => 'p-1', 'status' => 'ACCEPTED', 'timestamp' => '2027-01-20T08:00:01Z']),
        );

        $this->client()->send('<Invoice/>', self::sendMetadata(), self::KEY_1);

        [, $first, , $retry] = $this->http->requests;
        self::assertSame(self::KEY_1, $retry->getHeaderLine('Idempotency-Key'));
        self::assertSame((string) $first->getBody(), (string) $retry->getBody());
    }

    public function testReturnsARejectionAndKeepsAnUnknownStatus(): void
    {
        $this->http->queue(
            self::token(),
            self::json(202, ['providerDocumentId' => 'p-1', 'status' => 'REJECTED', 'timestamp' => '2027-01-20T08:00:01Z']),
            self::json(202, ['providerDocumentId' => 'p-2', 'status' => 'QUEUED']),
        );
        $client = $this->client();

        $rejected = $client->send('<Invoice/>', self::sendMetadata(), self::KEY_1);
        $unknown = $client->send('<Invoice/>', self::sendMetadata(), self::KEY_2);

        self::assertSame(SendStatus::Rejected, $rejected->status);
        self::assertFalse($rejected->isAccepted());
        self::assertNull($rejected->receivedAt);
        self::assertNull($unknown->status);
        self::assertSame('QUEUED', $unknown->rawStatus);
    }

    // Errors

    /** @return iterable<string, array{ResponseInterface, class-string<\Throwable>, ?string, ?bool}> */
    public static function errorResponses(): iterable
    {
        yield '400 validation' => [self::error(400, 'VALIDATION', 'SAPI-VAL-001', 'Document payload is invalid'), ProviderRejectedException::class, 'SAPI-VAL-001', false];
        yield '403 no access to participant' => [self::error(403, 'AUTH', 'SAPI-AUTH-003', 'No access to this organization'), AccessDeniedException::class, 'SAPI-AUTH-003', false];
        yield '404 not found' => [self::error(404, 'VALIDATION', 'SAPI-RES-001', 'Document not found'), NotFoundException::class, 'SAPI-RES-001', false];
        yield '409 idempotency conflict' => [self::error(409, 'PROCESSING', 'SAPI-PROC-001', 'Idempotency-Key reused with a different payload'), ProviderRejectedException::class, 'SAPI-PROC-001', false];
        yield '422 unprocessable' => [self::error(422, 'VALIDATION', 'SAPI-PROC-005', 'Delivery could not be verified'), ProviderRejectedException::class, 'SAPI-PROC-005', false];
        yield '423 locked' => [self::error(423, 'AUTH', 'SAPI-AUTH-004', 'Account temporarily locked'), AuthenticationFailedException::class, 'SAPI-AUTH-004', false];
        yield '429 rate limited' => [self::error(429, 'TEMPORARY', 'SAPI-TMP-001', 'Too many requests', true, ['Retry-After' => '30']), RateLimitedException::class, 'SAPI-TMP-001', true];
        yield '500 processing' => [self::error(500, 'PROCESSING', 'SAPI-PROC-999', 'Internal error'), ProviderServerException::class, 'SAPI-PROC-999', false];
        yield '503 without body' => [new Response(503), ProviderServerException::class, null, true];
        yield '502 HTML from a proxy' => [new Response(502, ['Content-Type' => 'text/html'], '<html>Bad gateway</html>'), ProviderServerException::class, null, true];
        yield '302 redirect' => [new Response(302, ['Location' => 'https://elsewhere.example/']), UnexpectedResponseException::class, null, null];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('errorResponses')]
    public function testMapsEachErrorStatusToATypedException(ResponseInterface $response, string $exception, ?string $code, ?bool $retryable): void
    {
        $this->http->queue(self::token(), $response);

        try {
            $this->client()->fetchDocument('doc-1');
            self::fail('Expected an exception.');
        } catch (\Throwable $e) {
            self::assertInstanceOf($exception, $e);
            self::assertInstanceOf(SapiException::class, $e);
            if ($e instanceof SapiHttpException) {
                self::assertSame($response->getStatusCode(), $e->httpStatus);
                self::assertSame($code, $e->error?->code);
                self::assertSame($retryable, $e->isRetryable());
            }
        }
    }

    public function testExposesTheProviderErrorBody(): void
    {
        $this->http->queue(self::token(), new Response(400, ['Content-Type' => 'application/json'], (string) \json_encode([
            'error' => [
                'category' => 'VALIDATION',
                'code' => 'SAPI-VAL-003',
                'message' => 'Checksum mismatch',
                'details' => [
                    ['field' => 'checksum', 'issue' => 'Does not match payload', 'value' => 'e3b0c442'],
                    'not an object',
                ],
                'retryable' => false,
                'correlation_id' => '7d444840-9dc0-11d1-b245-5ffdce74fad2',
                'hint' => 'unknown fields are ignored',
            ],
        ])));

        try {
            $this->client()->send('<Invoice/>', self::sendMetadata(), self::KEY_1);
            self::fail('Expected an exception.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(ErrorCategory::Validation, $e->error?->category);
            self::assertSame('Checksum mismatch', $e->error->message);
            self::assertSame('7d444840-9dc0-11d1-b245-5ffdce74fad2', $e->error->correlationId);
            self::assertFalse($e->error->retryable);
            self::assertCount(1, $e->error->details);
            self::assertSame('checksum', $e->error->details[0]->field);
            self::assertSame('Does not match payload', $e->error->details[0]->issue);
            self::assertSame('e3b0c442', $e->error->details[0]->value);
            self::assertSame(
                'SAPI POST /document/send failed with HTTP 400 [SAPI-VAL-003]: Checksum mismatch (correlation id 7d444840-9dc0-11d1-b245-5ffdce74fad2).',
                $e->getMessage(),
            );
        }
    }

    /** @return iterable<string, array{string, ?int}> */
    public static function retryAfterValues(): iterable
    {
        yield 'seconds' => ['120', 120];
        yield 'HTTP date' => ['Wed, 20 Jan 2027 08:01:30 GMT', 90];
        yield 'HTTP date in the past' => ['Wed, 20 Jan 2027 07:00:00 GMT', 0];
        yield 'garbage' => ['soon', null];
    }

    #[DataProvider('retryAfterValues')]
    public function testExposesRetryAfter(string $header, ?int $seconds): void
    {
        $this->http->queue(self::token(), new Response(429, ['Retry-After' => $header]));

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an exception.');
        } catch (RateLimitedException $e) {
            self::assertSame($seconds, $e->retryAfterSeconds);
            self::assertTrue($e->isRetryable());
        }
    }

    public function testWrapsTransportFailures(): void
    {
        $request = (new Psr17Factory())->createRequest('GET', self::BASE_URL);
        $this->http->queue(self::token(), new FakeNetworkException('Connection timed out after 10001 ms', $request));

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an exception.');
        } catch (TransportException $e) {
            self::assertSame('SAPI GET /document/receive failed: Connection timed out after 10001 ms', $e->getMessage());
            self::assertInstanceOf(FakeNetworkException::class, $e->getPrevious());
        }
    }

    /** @return iterable<string, array{list<ResponseInterface|string>}> */
    public static function leakyAnswers(): iterable
    {
        yield 'token endpoint echoes the secret' => [[
            self::error(401, 'AUTH', 'SAPI-AUTH-001', 'Unknown client_secret ' . self::SECRET),
        ]];
        yield 'resource echoes the token' => [[
            self::token(),
            self::error(400, 'VALIDATION', 'SAPI-VAL-001', 'Bad header Bearer ' . self::TOKEN, false, [], [['field' => 'Authorization', 'value' => self::TOKEN]]),
        ]];
        yield 'OAuth error echoes the secret' => [[
            new Response(400, [], (string) \json_encode(['error' => 'invalid_client', 'error_description' => 'secret ' . self::SECRET . ' revoked'])),
        ]];
        yield 'HTTP client message contains the secret' => [[
            'transport: cannot send {"client_secret":"' . self::SECRET . '"}',
        ]];
        yield 'HTTP client message contains the token' => [[
            self::token(),
            'transport: header Authorization: Bearer ' . self::TOKEN . ' rejected by proxy',
        ]];
    }

    /** @param list<ResponseInterface|string> $answers */
    #[DataProvider('leakyAnswers')]
    public function testNeverPutsTheSecretOrTokenIntoAnException(array $answers): void
    {
        $request = (new Psr17Factory())->createRequest('GET', self::BASE_URL);
        foreach ($answers as $answer) {
            $this->http->queue(\is_string($answer) ? new FakeNetworkException($answer, $request) : $answer);
        }

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an exception.');
        } catch (SapiException $e) {
            $dump = '';
            for ($current = $e; $current !== null; $current = $current->getPrevious()) {
                $dump .= $current->getMessage() . "\n";
            }
            $dump .= \print_r($e instanceof SapiHttpException ? $e->error : null, true);

            self::assertStringNotContainsString(self::SECRET, $dump);
            self::assertStringNotContainsString(self::TOKEN, $dump);
            self::assertStringContainsString('[redacted]', $dump);
        }
    }

    public function testDumpingTheClientDoesNotShowTheSecretOrToken(): void
    {
        $client = $this->client();
        $this->http->queue(self::token(), self::json(200, self::listBody([], null)));
        $client->listReceivedPage();

        $dump = \print_r($client, true);

        self::assertStringNotContainsString(self::SECRET, $dump);
        self::assertStringNotContainsString(self::TOKEN, $dump);
        self::assertStringNotContainsString(self::TOKEN, \print_r(new AccessToken(self::TOKEN, new \DateTimeImmutable()), true));
    }

    // Arguments

    /** @return iterable<string, array{\Closure(SapiClient): mixed}> */
    public static function invalidCalls(): iterable
    {
        yield 'page size 0' => [static fn(SapiClient $c): mixed => $c->listReceivedPage(pageSize: 0)];
        yield 'page size 101' => [static fn(SapiClient $c): mixed => $c->listReceived(pageSize: 101)];
        yield 'empty document id' => [static fn(SapiClient $c): mixed => $c->fetchDocument(' ')];
        yield 'empty acknowledge id' => [static fn(SapiClient $c): mixed => $c->acknowledge('')];
        yield 'empty payload' => [static fn(SapiClient $c): mixed => $c->send('', self::sendMetadata(), self::KEY_1)];
        yield 'empty idempotency key' => [static fn(SapiClient $c): mixed => $c->send('<Invoice/>', self::sendMetadata(), '')];
        yield 'idempotency key that is not a UUID' => [static fn(SapiClient $c): mixed => $c->send('<Invoice/>', self::sendMetadata(), 'invoice-2027-0001')];
        yield 'idempotency key UUID with extra text' => [static fn(SapiClient $c): mixed => $c->send('<Invoice/>', self::sendMetadata(), self::KEY_1 . "\n")];
        yield 'idempotency key with newline' => [static fn(SapiClient $c): mixed => $c->send('<Invoice/>', self::sendMetadata(), "key\r\nX-Evil: 1")];
        yield 'payload not UTF-8' => [static fn(SapiClient $c): mixed => $c->send("<Invoice>\xC3\x28</Invoice>", self::sendMetadata(), self::KEY_1)];
    }

    /** @param \Closure(SapiClient): mixed $call */
    #[DataProvider('invalidCalls')]
    public function testRejectsInvalidArgumentsBeforeAnyRequest(\Closure $call): void
    {
        try {
            $call($this->client());
            self::fail('Expected an exception.');
        } catch (InvalidArgumentException) {
            self::assertCount(0, $this->http->requests);
        }
    }

    /** @return iterable<string, array{string, SapiOptions}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'plain http' => ['http://ap.example/sapi', new SapiOptions()];
        yield 'query in base URL' => ['https://ap.example/sapi?x=1', new SapiOptions()];
        yield 'not a URL' => ['ap.example/sapi', new SapiOptions()];
        yield 'plain http token endpoint' => [self::BASE_URL, new SapiOptions(tokenEndpoint: 'http://login.ap.example/token')];
    }

    #[DataProvider('invalidConfigurations')]
    public function testRefusesAnUnsafeConfiguration(string $baseUrl, SapiOptions $options): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->client($options, baseUrl: $baseUrl);
    }

    public function testAllowsPlainHttpOnlyWhenAskedTo(): void
    {
        $this->http->queue(self::token(), self::json(200, self::listBody([], null)));

        $this->client(new SapiOptions(allowInsecureHttp: true), baseUrl: 'http://localhost:8080/sapi/')->listReceivedPage();

        self::assertSame('http://localhost:8080/sapi/auth/token', (string) $this->http->requests[0]->getUri());
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function invalidValues(): iterable
    {
        yield 'empty secret' => [static fn(): mixed => new ClientCredentials('id', '')];
        yield 'header with newline' => [static fn(): mixed => new SapiOptions(extraHeaders: ['X-Tenant-Id' => "a\r\nb"])];
        yield 'header name with space' => [static fn(): mixed => new SapiOptions(extraHeaders: ['X Tenant' => 'a'])];
        yield 'negative margin' => [static fn(): mixed => new SapiOptions(tokenRefreshMarginSeconds: -1)];
        yield 'zero byte limit' => [static fn(): mixed => new SapiOptions(maxDocumentBytes: 0)];
        yield 'empty receiver' => [static fn(): mixed => new SendMetadata('FV-1', ' ', new \DateTimeImmutable())];
    }

    /** @param \Closure(): mixed $create */
    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValueObjects(\Closure $create): void
    {
        $this->expectException(InvalidArgumentException::class);
        $create();
    }

    // Helpers

    private function client(?SapiOptions $options = null, ?TokenStore $store = null, string $baseUrl = self::BASE_URL): SapiClient
    {
        $factory = new Psr17Factory();

        return new SapiClient(
            $baseUrl,
            new ClientCredentials(self::CLIENT_ID, self::SECRET),
            self::participant('2021234567'),
            $this->http,
            $factory,
            $factory,
            $options ?? new SapiOptions(),
            $store,
            $this->clock,
        );
    }

    private static function participant(string $dic): ParticipantId
    {
        $id = ParticipantId::fromDic($dic);
        self::assertNotNull($id);

        return $id;
    }

    private static function sendMetadata(): SendMetadata
    {
        return new SendMetadata('FV-2026/000123', '0245:2029876541', new \DateTimeImmutable('2027-01-20T08:00:00Z'));
    }

    private static function token(string $value = self::TOKEN, int $expiresIn = 900): ResponseInterface
    {
        return self::json(200, [
            'access_token' => $value,
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
            'scope' => 'document:send document:receive',
            'refresh_token' => 'eyJ.refresh.sig',
            'refresh_expires_in' => 2592000,
        ]);
    }

    /**
     * @param array<string, string>            $headers
     * @param list<array<string, string>> $details
     */
    private static function error(int $status, string $category, string $code, string $message, bool $retryable = false, array $headers = [], array $details = []): ResponseInterface
    {
        return self::json($status, ['error' => [
            'category' => $category,
            'code' => $code,
            'message' => $message,
            'details' => $details,
            'retryable' => $retryable,
            'correlation_id' => '550e8400-e29b-41d4-a716-446655440000',
        ]], $headers);
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, mixed>
     */
    private static function listBody(array $ids, ?string $next): array
    {
        $body = ['documents' => \array_map(static fn(string $id): array => self::metadata($id), $ids)];
        if ($next !== null) {
            $body['nextPageToken'] = $next;
        }

        return $body;
    }

    /** @return array<string, string> */
    private static function metadata(string $id): array
    {
        return [
            'documentId' => $id,
            'documentTypeId' => SendMetadata::DOCUMENT_TYPE_INVOICE,
            'processId' => SendMetadata::PROCESS_BILLING,
            'senderParticipantId' => '0245:2029876541',
            'receiverParticipantId' => self::PARTICIPANT,
            'creationDateTime' => '2027-01-15T09:12:44Z',
        ];
    }

    /** @return array<string, mixed> */
    private static function detailBody(string $id, string $payload): array
    {
        return ['metadata' => self::metadata($id), 'payload' => $payload, 'payloadFormat' => 'XML'];
    }

    /**
     * @param array<mixed>          $body
     * @param array<string, string> $headers
     */
    private static function json(int $status, array $body, array $headers = []): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, (string) \json_encode($body));
    }

    /** @return array<mixed> */
    private static function body(RequestInterface $request): array
    {
        $decoded = \json_decode((string) $request->getBody(), true, 64, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    private static function fixture(): string
    {
        return (string) \file_get_contents(__DIR__ . '/../../../fixtures/sk-invoice.xml');
    }
}
