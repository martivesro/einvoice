<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\ClientCredentials;
use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Country\Sk\Sapi\Exception\SapiException;
use Martive\EInvoice\Country\Sk\Sapi\InMemoryTokenStore;
use Martive\EInvoice\Country\Sk\Sapi\SapiClientFactory;
use Martive\EInvoice\Country\Sk\Sapi\SapiOptions;
use Martive\EInvoice\Exception\InvalidValueException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SapiClientFactoryTest extends TestCase
{
    private const BASE_URL = 'https://ap.example/sapi';
    private const SECRET = 'cs_test_factory_51Kq';

    private FakeHttpClient $http;

    protected function setUp(): void
    {
        $this->http = new FakeHttpClient();
    }

    /** @return iterable<string, array{ParticipantId|string}> */
    public static function participants(): iterable
    {
        yield 'ParticipantId' => [ParticipantId::fromString('2021234567')];
        yield 'scheme and DIČ' => ['0245:2021234567'];
        yield 'full Peppol form' => ['iso6523-actorid-upis::0245:2021234567'];
        yield 'bare DIČ' => ['2021234567'];
    }

    #[DataProvider('participants')]
    public function testBuildsAClientForEveryParticipantForm(ParticipantId|string $participant): void
    {
        $client = $this->factory()->create(self::BASE_URL, new ClientCredentials('erp', self::SECRET), $participant);

        self::assertSame('0245:2021234567', (string) $client->participantId());
    }

    public function testRefusesAnInvalidParticipantWithTheSapiException(): void
    {
        try {
            $this->factory()->createWithSecret(self::BASE_URL, 'erp', self::SECRET, '9950:SK2021234567');
            self::fail('Expected an exception.');
        } catch (SapiException $e) {
            self::assertInstanceOf(InvalidArgumentException::class, $e);
            self::assertInstanceOf(InvalidValueException::class, $e->getPrevious());
            self::assertStringContainsString('9950:SK2021234567', $e->getMessage());
        }
    }

    public function testClientsOfOneFactoryShareOneToken(): void
    {
        $this->http->queue(self::token(), self::emptyList(), self::emptyList());
        $factory = $this->factory();

        $factory->createWithSecret(self::BASE_URL, 'erp', self::SECRET, '2021234567')->listReceivedPage();
        $factory->createWithSecret(self::BASE_URL, 'erp', self::SECRET, '2029876541')->listReceivedPage();

        self::assertCount(3, $this->http->requests);
        self::assertSame('0245:2029876541', $this->http->requests[2]->getHeaderLine('X-Peppol-Participant-Id'));
        self::assertInstanceOf(InMemoryTokenStore::class, $factory->tokenStore());
    }

    public function testUsesItsDefaultOptionsUnlessACallBringsItsOwn(): void
    {
        $this->http->queue(self::token(), self::emptyList(), self::token(), self::emptyList());
        $factory = $this->factory(new SapiOptions(tokenEndpoint: 'https://login.ap.example/token'));

        $factory->createWithSecret(self::BASE_URL, 'erp', self::SECRET, '2021234567')->listReceivedPage();
        $factory->createWithSecret(self::BASE_URL, 'other', self::SECRET, '2021234567', new SapiOptions())->listReceivedPage();

        self::assertSame('https://login.ap.example/token', (string) $this->http->requests[0]->getUri());
        self::assertSame(self::BASE_URL . '/auth/token', (string) $this->http->requests[2]->getUri());
    }

    public function testRefusesAPlainHttpBaseUrlUnlessAllowed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->factory()->createWithSecret('http://ap.example/sapi', 'erp', self::SECRET, '2021234567');
    }

    public function testADumpShowsNoSecret(): void
    {
        $factory = $this->factory();
        $factory->createWithSecret(self::BASE_URL, 'erp', self::SECRET, '2021234567');

        self::assertStringNotContainsString(self::SECRET, \print_r($factory, true));
    }

    public function testTheDefaultDocumentLimitIsPublic(): void
    {
        self::assertSame(SapiOptions::DEFAULT_MAX_DOCUMENT_BYTES, (new SapiOptions())->maxDocumentBytes);
    }

    private function factory(SapiOptions $defaults = new SapiOptions()): SapiClientFactory
    {
        $psr17 = new Psr17Factory();

        return new SapiClientFactory($this->http, $psr17, $psr17, new FakeClock(), null, $defaults);
    }

    private static function token(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"eyJ.factory.sig","token_type":"Bearer","expires_in":900}');
    }

    private static function emptyList(): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], '{"documents":[]}');
    }
}
