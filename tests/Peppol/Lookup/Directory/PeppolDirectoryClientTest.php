<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Directory;

use Martive\EInvoice\Peppol\Lookup\Directory\PeppolDirectoryClient;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\NetworkFailure;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\RoutingHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PeppolDirectoryClientTest extends TestCase
{
    private const CARD = [
        'version' => '1.0',
        'total-result-count' => 1,
        'matches' => [[
            'participantID' => ['scheme' => 'iso6523-actorid-upis', 'value' => '0245:2020123456'],
            'docTypes' => [
                ['scheme' => 'busdox-docid-qns', 'value' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1'],
                ['scheme' => 'busdox-docid-qns'],
            ],
            'entities' => [[
                'name' => [['name' => 'Vzorový odberateľ a.s.'], ['name' => 'Vzorovy odberatel', 'language' => 'en']],
                'countryCode' => 'SK',
                'geoInfo' => 'Košice',
                'identifiers' => [['scheme' => '0158', 'value' => '36000124'], ['scheme' => 'broken']],
                'websites' => ['https://odberatel.example', 42],
                'regDate' => '2026-11-02',
            ]],
        ], ['no participant' => true]],
    ];

    public function testSearchesByTextAndCountry(): void
    {
        $http = (new RoutingHttpClient())->on('https://directory.peppol.eu/search/1.0/json?q=Vzorov%C3%BD%20odberate%C4%BE&country=SK&rpc=20&rpi=0', self::json(self::CARD));

        $result = (new PeppolDirectoryClient($http, new Psr17Factory()))->search('Vzorový odberateľ', 'sk');

        self::assertSame(1, $result->totalCount);
        self::assertCount(1, $result->matches);
        $match = $result->matches[0];
        self::assertSame('0245:2020123456', $match->participant);
        self::assertSame('Vzorový odberateľ a.s.', $match->name());
        self::assertEquals([DocumentTypeIdentifier::peppolBisBillingInvoice()], $match->documentTypes);
        $entity = $match->entities[0];
        self::assertSame(['Vzorový odberateľ a.s.', 'Vzorovy odberatel'], $entity->names);
        self::assertSame('SK', $entity->countryCode);
        self::assertSame('2026-11-02', $entity->registrationDate);
        self::assertSame([['0158', '36000124']], $entity->identifiers);
        self::assertSame('Košice', $entity->geographicalInformation);
        self::assertSame(['https://odberatel.example'], $entity->websites);
    }

    public function testFetchesTheCardOfOneParticipantFromTheTestDirectory(): void
    {
        $http = (new RoutingHttpClient())
            ->on('https://test-directory.peppol.eu/search/1.0/json?participant=iso6523-actorid-upis%3A%3A0245%3A2020123456&rpc=1&rpi=0', self::json(self::CARD))
            ->on('https://test-directory.peppol.eu/search/1.0/json?participant=iso6523-actorid-upis%3A%3A0245%3A2020999999&rpc=1&rpi=0', self::json(['total-result-count' => 0, 'matches' => []]));
        $client = new PeppolDirectoryClient($http, new Psr17Factory(), PeppolNetwork::Test);

        self::assertSame('0245:2020123456', $client->participant('0245:2020123456')?->participant);
        self::assertNull($client->participant('0245:2020999999'));
    }

    /** @return iterable<string, array{Response|NetworkFailure, class-string<\Throwable>}> */
    public static function failures(): iterable
    {
        yield 'HTTP error' => [new Response(500), SmpResponseException::class];
        yield 'not JSON' => [new Response(200, [], '<html>'), SmpResponseException::class];
        yield 'no count' => [self::json(['matches' => []]), SmpResponseException::class];
        yield 'network' => [new NetworkFailure('timeout', new Request('GET', 'https://directory.peppol.eu/')), SmpTransportException::class];
    }

    /** @param class-string<\Throwable> $exception */
    #[DataProvider('failures')]
    public function testReportsFailures(Response|NetworkFailure $answer, string $exception): void
    {
        $http = (new RoutingHttpClient())->on('https://directory.example/search/1.0/json?q=x&rpc=100&rpi=2', $answer);

        $this->expectException($exception);
        (new PeppolDirectoryClient($http, new Psr17Factory(), 'https://directory.example/'))->search('x', resultsPerPage: 500, page: 2);
    }

    /** @param array<mixed> $data */
    private static function json(array $data): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], \json_encode($data, \JSON_THROW_ON_ERROR));
    }
}
