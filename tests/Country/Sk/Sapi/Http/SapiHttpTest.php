<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk\Sapi\Http;

use Martive\EInvoice\Country\Sk\Sapi\ClientCredentials;
use Martive\EInvoice\Country\Sk\Sapi\ErrorCategory;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AccessDeniedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\AuthenticationFailedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\NotFoundException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderRejectedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ProviderServerException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\RateLimitedException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\ResponseTooLargeException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\SapiHttpException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\TransportException;
use Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore;
use Martive\EInvoice\Country\Sk\Sapi\ReceivedDocumentStatus;
use Martive\EInvoice\Country\Sk\Sapi\SapiClient;
use Martive\EInvoice\Country\Sk\Sapi\SapiClientFactory;
use Martive\EInvoice\Country\Sk\Sapi\SapiOptions;
use Martive\EInvoice\Country\Sk\Sapi\SendMetadata;
use Martive\EInvoice\Country\Sk\Sapi\SendStatus;
use Martive\EInvoice\Country\Sk\Sapi\TokenStore;
use Martive\EInvoice\Tests\Country\Sk\Sapi\FakeClock;
use Martive\EInvoice\Tests\Support\Sapi\FakeSapiServer;
use Martive\EInvoice\Tests\Support\Sapi\SapiSpec;
use Martive\EInvoice\Tests\Support\Sapi\SpecConformance;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The SAPI-SK client over real HTTP against the fake provider, with every
 * request and response checked against the SAPI-SK OpenAPI document. A test
 * fails when the fake saw anything that breaks the spec, even if the client
 * coped with the answer.
 *
 * Needs build/sapi-sk/openapi.json (bin/fetch-sapi-openapi); skipped without it.
 */
#[Group('sapi-http')]
final class SapiHttpTest extends TestCase
{
    private const CLIENT_ID = 'erp-test-client';
    private const SECRET = 'fake-secret-for-tests-9c1e';
    private const OTHER_CLIENT_ID = 'other-erp';
    private const OTHER_SECRET = 'other-fake-secret-77ab';
    /** The company the client acts for. */
    private const ME = '0245:2021234567';
    /** A second company of the same provider account. */
    private const PARTNER = '0245:2029876541';
    /** A company of another provider account. */
    private const STRANGER = '0245:2020000003';
    private const KEY_1 = '6f1c9a52-2b7e-4c4d-8f0a-1b2c3d4e5f61';
    private const KEY_2 = '6f1c9a52-2b7e-4c4d-8f0a-1b2c3d4e5f62';

    private static ?FakeSapiServer $server = null;

    private FakeClock $clock;

    public static function setUpBeforeClass(): void
    {
        if (SapiSpec::unavailableReason() === null) {
            self::$server = FakeSapiServer::start();
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    protected function setUp(): void
    {
        $reason = SapiSpec::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $this->server()->reset([
            self::CLIENT_ID => ['secret' => self::SECRET, 'participants' => [self::ME, self::PARTNER]],
            self::OTHER_CLIENT_ID => ['secret' => self::OTHER_SECRET, 'participants' => [self::STRANGER]],
        ]);
        $this->clock = new FakeClock((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DATE_ATOM));
    }

    protected function assertPostConditions(): void
    {
        self::assertSame([], $this->server()->violations(), 'A request or response broke the SAPI-SK OpenAPI document.');
    }

    // Tokens

    public function testFetchesOneTokenAndReusesItForLaterCalls(): void
    {
        $client = $this->client();
        $client->listReceivedPage();
        $client->listReceivedPage(ReceivedDocumentStatus::Received, 5);

        self::assertSame(['getToken 200', 'listReceivedDocuments 200', 'listReceivedDocuments 200'], $this->server()->calls());
        self::assertSame(['limit' => '5', 'status' => 'RECEIVED'], self::query($this->server()->log()[2]['query']));
    }

    public function testFetchesANewTokenWhenItsOwnClockSaysTheOldOneIsAboutToExpire(): void
    {
        $client = $this->client();
        $client->listReceivedPage();
        $this->clock->advance(900 - 60);
        $client->listReceivedPage();

        $log = $this->server()->log();
        self::assertSame(['getToken 200', 'listReceivedDocuments 200', 'getToken 200', 'listReceivedDocuments 200'], $this->server()->calls());
        self::assertNotSame($log[1]['token'], $log[3]['token']);
    }

    public function testRefreshesOnceAndRetriesWhenTheProviderSaysTheTokenExpired(): void
    {
        $client = $this->client();
        $client->listReceivedPage();
        // The provider's clock runs ahead: it expires the token the client still trusts.
        $this->server()->advanceClock(901);
        $client->listReceivedPage();

        self::assertSame(
            ['getToken 200', 'listReceivedDocuments 200', 'listReceivedDocuments 401', 'getToken 200', 'listReceivedDocuments 200'],
            $this->server()->calls(),
        );
    }

    public function testATokenThatKeepsBeingRefusedEndsInAnAuthenticationFailure(): void
    {
        $this->server()->failNext('listReceivedDocuments', 401, times: 2);

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an AuthenticationFailedException.');
        } catch (AuthenticationFailedException $e) {
            self::assertSame(401, $e->httpStatus);
        }
        self::assertSame(['getToken 200', 'listReceivedDocuments 401', 'getToken 200', 'listReceivedDocuments 401'], $this->server()->calls());
    }

    public function testClientsOfOneFactoryShareTheTokenAcrossParticipants(): void
    {
        $factory = $this->factory();
        $factory->create($this->server()->baseUrl(), new ClientCredentials(self::CLIENT_ID, self::SECRET), self::ME, self::options())->listReceivedPage();
        $factory->createWithSecret($this->server()->baseUrl(), self::CLIENT_ID, self::SECRET, 'iso6523-actorid-upis::' . self::PARTNER, self::options())->listReceivedPage();

        $log = $this->server()->log();
        self::assertSame(['getToken 200', 'listReceivedDocuments 200', 'listReceivedDocuments 200'], $this->server()->calls());
        self::assertSame([self::ME, self::PARTNER], [$log[1]['participant'], $log[2]['participant']]);
    }

    public function testAWrongSecretIsAnAuthenticationFailureThatDoesNotRepeatTheSecret(): void
    {
        $wrong = 'wrong-secret-0000';
        try {
            $this->client(secret: $wrong)->listReceivedPage();
            self::fail('Expected an AuthenticationFailedException.');
        } catch (AuthenticationFailedException $e) {
            self::assertSame(401, $e->httpStatus);
            self::assertSame(ErrorCategory::Auth, $e->error?->category);
            self::assertSame('SAPI-AUTH-001', $e->error->code);
            self::assertFalse($e->isRetryable());
            self::assertStringNotContainsString($wrong, $e->getMessage());
        }
        self::assertSame(['getToken 401'], $this->server()->calls());
    }

    public function testTheAccountIsLockedAfterRepeatedWrongSecrets(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            try {
                $this->client(secret: 'wrong-secret-' . $i)->listReceivedPage();
            } catch (AuthenticationFailedException) {
            }
        }

        try {
            $this->client()->listReceivedPage();
            self::fail('Expected an AuthenticationFailedException.');
        } catch (AuthenticationFailedException $e) {
            self::assertSame(423, $e->httpStatus);
            self::assertSame(ErrorCategory::Auth, $e->error?->category);
        }
    }

    // Receiving

    public function testReceivesFetchesAndAcknowledgesEveryNewDocument(): void
    {
        $invoice = self::fixture('sk-invoice.xml');
        $this->server()->seed([
            ['documentId' => 'FV-2027-001', 'receiver' => self::ME, 'payload' => $invoice],
            ['documentId' => 'FV-2027-002', 'receiver' => self::PARTNER, 'payload' => $invoice],
            ['documentId' => 'FV-2027-003', 'receiver' => self::ME, 'payload' => \str_replace('FV-2026/000123', 'FV-2027/č.3', $invoice)],
        ]);
        $client = $this->client();

        $stored = [];
        foreach ($client->listReceived(ReceivedDocumentStatus::Received) as $summary) {
            $document = $client->fetchDocument($summary->documentId);
            $stored[$summary->documentId] = $document->payload;
            self::assertSame(self::ME, $document->metadata->receiverParticipantId);
            self::assertSame('XML', $document->payloadFormat);
            self::assertSame(SendMetadata::DOCUMENT_TYPE_INVOICE, $summary->documentTypeId);
            $acknowledgement = $client->acknowledge($summary->documentId);
            self::assertSame('ACKNOWLEDGED', $acknowledgement->status);
            self::assertNotNull($acknowledgement->acknowledgedAt);
        }

        self::assertSame(['FV-2027-001', 'FV-2027-003'], \array_keys($stored));
        self::assertSame($invoice, $stored['FV-2027-001'], 'The payload must arrive byte for byte.');
        self::assertStringContainsString('FV-2027/č.3', $stored['FV-2027-003']);
        self::assertSame('FV-2027/č.3', $client->fetchInvoice('FV-2027-003')->invoice->number);
        self::assertSame([], $client->listReceivedPage(ReceivedDocumentStatus::Received)->documents);
        self::assertCount(2, $client->listReceivedPage(ReceivedDocumentStatus::Acknowledged)->documents);
        self::assertSame(
            ['FV-2027-001@' . self::ME => 'ACKNOWLEDGED', 'FV-2027-002@' . self::PARTNER => 'RECEIVED', 'FV-2027-003@' . self::ME => 'ACKNOWLEDGED'],
            $this->server()->inboxStatuses(),
        );
    }

    public function testPagesThroughTheInboxOldestFirstWhileAcknowledging(): void
    {
        $ids = [];
        $seed = [];
        for ($i = 1; $i <= 7; ++$i) {
            $ids[] = $id = \sprintf('FV-2027-%03d', $i);
            // Seeded out of order: the provider sorts by the time it received them.
            $seed[] = ['documentId' => $id, 'receiver' => self::ME, 'payload' => '<Invoice/>', 'receivedAtOffset' => $i % 2 === 0 ? $i : $i - 10];
        }
        $this->server()->seed($seed);
        $client = $this->client();

        $seen = [];
        foreach ($client->listReceived(ReceivedDocumentStatus::Received, 3) as $summary) {
            $seen[] = $summary->documentId;
            $client->acknowledge($summary->documentId);
        }

        self::assertSame(['FV-2027-001', 'FV-2027-003', 'FV-2027-005', 'FV-2027-007', 'FV-2027-002', 'FV-2027-004', 'FV-2027-006'], $seen);
        self::assertCount(3, \array_filter($this->server()->calls(), static fn(string $call): bool => $call === 'listReceivedDocuments 200'));
    }

    public function testResumesFromASavedPageToken(): void
    {
        $this->server()->seed([
            ['documentId' => 'A', 'receiver' => self::ME, 'payload' => '<Invoice/>'],
            ['documentId' => 'B', 'receiver' => self::ME, 'payload' => '<Invoice/>'],
            ['documentId' => 'C', 'receiver' => self::ME, 'payload' => '<Invoice/>'],
        ]);
        $first = $this->client()->listReceivedPage(pageSize: 2);
        self::assertNotNull($first->nextPageToken);

        // A new process, later, with the saved cursor.
        $rest = $this->client()->listReceived(pageToken: $first->nextPageToken);

        self::assertSame(['A', 'B'], \array_map(static fn($d): string => $d->documentId, $first->documents));
        self::assertSame(['C'], \array_map(static fn($d): string => $d->documentId, \iterator_to_array($rest, false)));
    }

    public function testAcknowledgingAgainSucceedsAndKeepsTheFirstTime(): void
    {
        $this->server()->seed([['documentId' => 'FV-1', 'receiver' => self::ME, 'payload' => '<Invoice/>']]);
        $client = $this->client();

        $first = $client->acknowledge('FV-1');
        $this->server()->advanceClock(120);
        $second = $client->acknowledge('FV-1');

        self::assertEquals($first->acknowledgedAt, $second->acknowledgedAt);
        self::assertSame('FV-1', $second->documentId);
    }

    public function testDocumentIdsAreEncodedInThePath(): void
    {
        $id = 'FV 2027/001+ä?';
        $this->server()->seed([['documentId' => $id, 'receiver' => self::ME, 'payload' => '<Invoice/>']]);
        $client = $this->client();

        self::assertSame($id, $client->fetchDocument($id)->metadata->documentId);
        self::assertSame($id, $client->acknowledge($id)->documentId);
    }

    public function testAnUnknownDocumentIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        $this->client()->fetchDocument('does-not-exist');
    }

    public function testADocumentOfAnotherCompanyIsAccessDenied(): void
    {
        $this->server()->seed([['documentId' => 'THEIRS', 'receiver' => self::STRANGER, 'payload' => '<Invoice/>']]);

        $this->expectException(AccessDeniedException::class);

        $this->client()->acknowledge('THEIRS');
    }

    public function testACompanyOutsideTheProviderAccountIsAccessDenied(): void
    {
        try {
            $this->client()->forParticipant(SapiClientFactory::participant(self::STRANGER))->listReceivedPage();
            self::fail('Expected an AccessDeniedException.');
        } catch (AccessDeniedException $e) {
            self::assertSame(ErrorCategory::Auth, $e->error?->category);
        }
    }

    public function testAPageTokenTheProviderDidNotIssueIsRejected(): void
    {
        try {
            $this->client()->listReceivedPage(pageToken: 'not-a-cursor');
            self::fail('Expected a ProviderRejectedException.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(400, $e->httpStatus);
            self::assertSame(ErrorCategory::Validation, $e->error?->category);
        }
    }

    // Sending

    public function testSendsADocumentThatTheReceiverThenFetches(): void
    {
        $invoice = self::fixture('sk-invoice.xml');

        $result = $this->client()->send($invoice, self::metadata('FV-2026/000123'), self::KEY_1);

        self::assertTrue($result->isAccepted());
        self::assertSame(SendStatus::Accepted, $result->status);
        self::assertNotSame('', $result->providerDocumentId);
        self::assertNotNull($result->receivedAt);
        self::assertNotNull($result->timestamp);
        self::assertSame([['providerDocumentId' => $result->providerDocumentId, 'idempotencyKey' => self::KEY_1, 'documentId' => 'FV-2026/000123', 'payloadSha256' => \hash('sha256', $invoice)]], $this->server()->sent());

        $partner = $this->client()->forParticipant(SapiClientFactory::participant(self::PARTNER));
        $received = \iterator_to_array($partner->listReceived(ReceivedDocumentStatus::Received), false);
        self::assertCount(1, $received);
        self::assertSame(self::ME, $received[0]->senderParticipantId);
        self::assertSame($invoice, $partner->fetchDocument($received[0]->documentId)->payload);
    }

    public function testRetryingWithTheSameKeyReturnsTheOriginalAnswerAndSendsOnce(): void
    {
        $invoice = self::fixture('sk-invoice.xml');
        $metadata = self::metadata('FV-2026/000123');

        $first = $this->client()->send($invoice, $metadata, self::KEY_1);
        $again = $this->client()->send($invoice, $metadata, self::KEY_1);

        self::assertEquals($first, $again);
        self::assertCount(1, $this->server()->sent());
    }

    public function testAnAnswerLostToATimeoutIsRecoveredWithTheSameKey(): void
    {
        $invoice = self::fixture('sk-invoice.xml');
        $metadata = self::metadata('FV-2026/000123');
        $this->client()->listReceivedPage(); // a token first, so only the send is slow
        // The provider takes the document but answers too late.
        $this->server()->failNext('sendDocument', delayMs: 1500);

        try {
            $this->client(timeout: 0.4)->send($invoice, $metadata, self::KEY_1);
            self::fail('Expected a TransportException.');
        } catch (TransportException) {
        }
        $retry = $this->client()->send($invoice, $metadata, self::KEY_1);

        self::assertTrue($retry->isAccepted());
        self::assertCount(1, $this->server()->sent(), 'The retry must not send the invoice twice.');
        self::assertSame($retry->providerDocumentId, $this->server()->sent()[0]['providerDocumentId']);
    }

    public function testASendRefusedForAnExpiredTokenIsRetriedWithTheSameKey(): void
    {
        $client = $this->client();
        $client->listReceivedPage();
        $this->server()->advanceClock(901);

        self::assertTrue($client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-1'), self::KEY_1)->isAccepted());

        $sends = \array_values(\array_filter($this->server()->log(), static fn(array $entry): bool => $entry['operation'] === 'sendDocument'));
        self::assertSame([401, 202], \array_column($sends, 'status'));
        self::assertSame([self::KEY_1, self::KEY_1], \array_column($sends, 'idempotencyKey'));
        self::assertCount(1, $this->server()->sent());
    }

    public function testARetryMustRepeatTheMetadataExactly(): void
    {
        $invoice = self::fixture('sk-invoice.xml');
        $client = $this->client();
        $client->send($invoice, new SendMetadata('FV-1', self::PARTNER, new \DateTimeImmutable('2027-01-20T09:00:00Z')), self::KEY_1);

        // Same key and document, but a creation time taken anew at the retry:
        // the fake reads "same payload" as the same request body (see docs/sapi-testing.md).
        $this->expectException(ProviderRejectedException::class);
        $this->expectExceptionCode(409);

        $client->send($invoice, new SendMetadata('FV-1', self::PARTNER, new \DateTimeImmutable('2027-01-20T09:00:05Z')), self::KEY_1);
    }

    public function testReusingAKeyForAnotherDocumentIsAConflict(): void
    {
        $client = $this->client();
        $client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-1'), self::KEY_1);

        try {
            $client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-2'), self::KEY_1);
            self::fail('Expected a ProviderRejectedException.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(409, $e->httpStatus);
            self::assertSame(ErrorCategory::Processing, $e->error?->category);
            self::assertSame('SAPI-PROC-001', $e->error->code);
        }
        self::assertCount(1, $this->server()->sent());
    }

    public function testAKeyCanBeUsedAgainAfterItExpired(): void
    {
        $client = $this->client();
        $client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-1'), self::KEY_1);
        $this->server()->advanceClock(24 * 3600);

        self::assertTrue($client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-2'), self::KEY_1)->isAccepted());
        self::assertCount(2, $this->server()->sent());
    }

    public function testAPayloadThatIsNotXmlIsAValidationErrorWithDetails(): void
    {
        try {
            $this->client()->send('this is not XML', self::metadata('FV-1'), self::KEY_1);
            self::fail('Expected a ProviderRejectedException.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(400, $e->httpStatus);
            self::assertSame(ErrorCategory::Validation, $e->error?->category);
            self::assertFalse($e->isRetryable());
            self::assertSame('payload', $e->error->details[0]->field ?? null);
            self::assertNotNull($e->error->correlationId);
            self::assertStringContainsString($e->error->correlationId, $e->getMessage());
        }
        self::assertSame([], $this->server()->sent());
    }

    public function testAPayloadThatContradictsItsDocumentTypeIsUnprocessable(): void
    {
        try {
            // A credit note announced as an invoice.
            $this->client()->send(self::fixture('sk-credit-note.xml'), self::metadata('DB-1'), self::KEY_1);
            self::fail('Expected a ProviderRejectedException.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(422, $e->httpStatus);
            self::assertSame(ErrorCategory::Validation, $e->error?->category);
        }

        $metadata = new SendMetadata('DB-1', self::PARTNER, new \DateTimeImmutable('2027-01-20T09:00:00Z'), SendMetadata::DOCUMENT_TYPE_CREDIT_NOTE);
        self::assertTrue($this->client()->send(self::fixture('sk-credit-note.xml'), $metadata, self::KEY_2)->isAccepted());
    }

    public function testAProviderRejectionIsAnAnswerNotAnException(): void
    {
        $this->server()->failNext('sendDocument', reject: true);

        $result = $this->client()->send(self::fixture('sk-invoice.xml'), self::metadata('FV-1'), self::KEY_1);

        self::assertFalse($result->isAccepted());
        self::assertSame(SendStatus::Rejected, $result->status);
        self::assertNull($result->receivedAt);
        self::assertSame([], $this->server()->sent());
    }

    public function testAPayloadAboveTenMegabytesIsRefused(): void
    {
        $invoice = self::fixture('sk-invoice.xml');
        $padding = '<!-- ' . \str_repeat('x', 10_000_000) . ' -->';
        $large = \str_replace('<cbc:CustomizationID>', $padding . '<cbc:CustomizationID>', $invoice);

        try {
            $this->client()->send($large, self::metadata('FV-1'), self::KEY_1);
            self::fail('Expected a ProviderRejectedException.');
        } catch (ProviderRejectedException $e) {
            self::assertSame(413, $e->httpStatus);
            self::assertSame(ErrorCategory::Validation, $e->error?->category);
        }
    }

    // Error mapping

    /** @return iterable<string, array{string, int, ?string, class-string<SapiHttpException>, ?ErrorCategory, bool, ?int}> */
    public static function errors(): iterable
    {
        // operation, status, Retry-After, exception, category, retryable, Retry-After seconds
        yield 'token 403 (IP not allowed)' => ['getToken', 403, null, AuthenticationFailedException::class, ErrorCategory::Auth, false, null];
        yield 'token 423 (locked)' => ['getToken', 423, null, AuthenticationFailedException::class, ErrorCategory::Auth, false, null];
        yield 'token 429' => ['getToken', 429, '30', RateLimitedException::class, ErrorCategory::Temporary, true, 30];
        yield 'list 400' => ['listReceivedDocuments', 400, null, ProviderRejectedException::class, ErrorCategory::Validation, false, null];
        yield 'list 403' => ['listReceivedDocuments', 403, null, AccessDeniedException::class, ErrorCategory::Auth, false, null];
        yield 'fetch 404' => ['getReceivedDocument', 404, null, NotFoundException::class, ErrorCategory::Validation, false, null];
        yield 'acknowledge 404' => ['acknowledgeReceivedDocument', 404, null, NotFoundException::class, ErrorCategory::Validation, false, null];
        yield 'send 409' => ['sendDocument', 409, null, ProviderRejectedException::class, ErrorCategory::Processing, false, null];
        yield 'send 413' => ['sendDocument', 413, null, ProviderRejectedException::class, ErrorCategory::Validation, false, null];
        yield 'send 422' => ['sendDocument', 422, null, ProviderRejectedException::class, ErrorCategory::Validation, false, null];
        yield 'list 429 with seconds' => ['listReceivedDocuments', 429, '7', RateLimitedException::class, ErrorCategory::Temporary, true, 7];
        yield 'send 429 with a date' => ['sendDocument', 429, '+120', RateLimitedException::class, ErrorCategory::Temporary, true, 120];
        yield 'fetch 500' => ['getReceivedDocument', 500, null, ProviderServerException::class, ErrorCategory::Processing, false, null];
        yield 'send 502' => ['sendDocument', 502, null, ProviderServerException::class, ErrorCategory::Temporary, true, null];
        yield 'list 503 with seconds' => ['listReceivedDocuments', 503, '60', ProviderServerException::class, ErrorCategory::Temporary, true, 60];
        yield 'acknowledge 504' => ['acknowledgeReceivedDocument', 504, null, ProviderServerException::class, ErrorCategory::Temporary, true, null];
    }

    /** @param class-string<SapiHttpException> $exception */
    #[DataProvider('errors')]
    public function testMapsEachErrorOfTheSpecToItsException(string $operation, int $status, ?string $retryAfter, string $exception, ?ErrorCategory $category, bool $retryable, ?int $retryAfterSeconds): void
    {
        $this->server()->seed([['documentId' => 'FV-1', 'receiver' => self::ME, 'payload' => '<Invoice/>']]);
        if ($retryAfter !== null && \str_starts_with($retryAfter, '+')) {
            // An HTTP date, measured against the client's clock.
            $retryAfter = $this->clock->now()->modify($retryAfter . ' seconds')->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T');
        }
        $this->server()->failNext($operation, $status, $retryAfter);
        $client = $this->client();

        try {
            match ($operation) {
                'getToken', 'listReceivedDocuments' => $client->listReceivedPage(),
                'getReceivedDocument' => $client->fetchDocument('FV-1'),
                'acknowledgeReceivedDocument' => $client->acknowledge('FV-1'),
                default => $client->send(self::fixture('sk-invoice.xml'), self::metadata('FV-1'), self::KEY_1),
            };
            self::fail('Expected ' . $exception);
        } catch (SapiHttpException $e) {
            self::assertInstanceOf($exception, $e);
            self::assertSame($status, $e->httpStatus);
            self::assertSame($category, $e->error?->category);
            self::assertSame($retryable, $e->isRetryable());
            self::assertSame($retryAfterSeconds, $e->retryAfterSeconds);
            self::assertStringContainsString('HTTP ' . $status, $e->getMessage());
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
    }

    // Transport and limits

    public function testATimeoutIsATransportException(): void
    {
        $this->server()->failNext('listReceivedDocuments', delayMs: 1500);

        $this->expectException(TransportException::class);

        $this->client(timeout: 0.4)->listReceivedPage();
    }

    public function testARefusedConnectionIsATransportException(): void
    {
        $client = $this->client(baseUrl: 'http://127.0.0.1:' . FakeSapiServer::freePort() . '/sapi');

        try {
            $client->listReceivedPage();
            self::fail('Expected a TransportException.');
        } catch (TransportException $e) {
            self::assertStringContainsString('token request', $e->getMessage());
            self::assertStringNotContainsString(self::SECRET, $e->getMessage());
        }
    }

    public function testRefusesADocumentAboveTheDocumentLimit(): void
    {
        $this->server()->seed([['documentId' => 'BIG', 'receiver' => self::ME, 'payload' => '<Invoice>' . \str_repeat('x', 50_000) . '</Invoice>']]);
        $client = $this->client(options: new SapiOptions(maxDocumentBytes: 10_000, allowInsecureHttp: true));

        self::assertCount(1, $client->listReceivedPage()->documents);
        $this->expectException(ResponseTooLargeException::class);
        $this->expectExceptionMessage('larger than the limit of 10000 bytes');

        $client->fetchDocument('BIG');
    }

    public function testStopsReadingAResponseAboveTheResponseLimit(): void
    {
        $this->server()->seed([['documentId' => 'BIG', 'receiver' => self::ME, 'payload' => '<Invoice>' . \str_repeat('x', 50_000) . '</Invoice>']]);

        $this->expectException(ResponseTooLargeException::class);
        $this->expectExceptionMessage('response is larger than the limit of 20000 bytes');

        $this->client(options: new SapiOptions(maxResponseBytes: 20_000, allowInsecureHttp: true))->fetchDocument('BIG');
    }

    // The check itself

    public function testTheSpecCheckReportsRequestsThatBreakTheSpec(): void
    {
        $this->client()->listReceivedPage();
        $token = (string) $this->server()->log()[1]['token'];
        $factory = new Psr17Factory();
        $http = new Psr18Client(HttpClient::create(), $factory, $factory);
        $base = $this->server()->baseUrl();

        $http->sendRequest($factory->createRequest('GET', $base . '/document/receive?limit=500')
            ->withHeader('Authorization', 'Bearer ' . $token)->withHeader('X-Peppol-Participant-Id', self::ME));
        $http->sendRequest($factory->createRequest('GET', $base . '/document/receive')
            ->withHeader('Authorization', 'Bearer ' . $token));
        $http->sendRequest($factory->createRequest('POST', $base . '/auth/token')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($factory->createStream('grant_type=client_credentials&client_id=' . self::CLIENT_ID . '&client_secret=' . self::SECRET)));
        $http->sendRequest($factory->createRequest('POST', $base . '/document/send')
            ->withHeader('Authorization', 'Bearer ' . $token)->withHeader('X-Peppol-Participant-Id', self::ME)
            ->withHeader('Idempotency-Key', 'FV-2027-001')->withHeader('Content-Type', 'application/json')
            ->withBody($factory->createStream('{"payload":"<Invoice/>","payloadFormat":"XML"}')));

        $violations = $this->server()->violations();
        $this->server()->clearViolations();
        self::assertCount(4, $violations, \implode("\n", $violations));
        self::assertStringContainsString('limit', $violations[0]);
        self::assertStringContainsString('X-Peppol-Participant-Id', $violations[1]);
        self::assertStringContainsString('application/x-www-form-urlencoded', $violations[2]);
        self::assertStringContainsString('Idempotency-Key', $violations[3]);
        self::assertSame([400, 400, 400, 400], \array_column(\array_slice($this->server()->log(), 2), 'status'));
    }

    public function testTheSpecCheckReportsAStatusTheSpecDoesNotKnow(): void
    {
        $this->server()->failNext('listReceivedDocuments', 418);

        try {
            $this->client()->listReceivedPage();
        } catch (ProviderRejectedException) {
        }

        $violations = $this->server()->violations();
        $this->server()->clearViolations();
        self::assertCount(1, $violations);
        self::assertStringContainsString('response 418', $violations[0]);
    }

    public function testReadsTheStatusMappingFromTheSpec(): void
    {
        self::assertSame(
            [400 => 'VALIDATION', 401 => 'AUTH', 403 => 'AUTH', 404 => 'VALIDATION', 409 => 'PROCESSING', 422 => 'VALIDATION', 423 => 'AUTH', 429 => 'TEMPORARY', 500 => 'PROCESSING', 502 => 'TEMPORARY', 503 => 'TEMPORARY', 504 => 'TEMPORARY'],
            SpecConformance::fromDownloadedSpec()->statusMappingOfTheSpec(),
        );
    }

    // Helpers

    private function server(): FakeSapiServer
    {
        return self::$server ?? throw new \LogicException('The fake SAPI server is not running.');
    }

    private function factory(float $timeout = 5.0, ?TokenStore $store = null): SapiClientFactory
    {
        $psr17 = new Psr17Factory();

        return new SapiClientFactory(
            new Psr18Client(HttpClient::create(['timeout' => $timeout]), $psr17, $psr17),
            $psr17,
            $psr17,
            $this->clock,
            $store ?? new InMemoryTokenStore(),
            self::options(),
        );
    }

    private function client(?SapiOptions $options = null, string $secret = self::SECRET, float $timeout = 5.0, ?string $baseUrl = null): SapiClient
    {
        return $this->factory($timeout)->createWithSecret($baseUrl ?? $this->server()->baseUrl(), self::CLIENT_ID, $secret, self::ME, $options);
    }

    private static function options(): SapiOptions
    {
        return new SapiOptions(allowInsecureHttp: true);
    }

    private static function metadata(string $documentId): SendMetadata
    {
        return new SendMetadata($documentId, self::PARTNER, new \DateTimeImmutable('2027-01-20T09:00:00Z'));
    }

    private static function fixture(string $name): string
    {
        $xml = \file_get_contents(\dirname(__DIR__, 4) . '/fixtures/' . $name);
        self::assertIsString($xml);

        return $xml;
    }

    /** @return array<array-key, mixed> */
    private static function query(string $query): array
    {
        \parse_str($query, $values);

        return $values;
    }
}
