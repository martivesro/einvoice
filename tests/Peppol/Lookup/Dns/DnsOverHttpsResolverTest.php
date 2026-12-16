<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Dns;

use Martive\EInvoice\Peppol\Lookup\Dns\DnsOverHttpsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\NaptrRecord;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\NetworkFailure;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\RoutingHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DnsOverHttpsResolverTest extends TestCase
{
    private const NAME = 'ABC.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org';
    private const URL = 'https://doh.example/dns-query?name=ABC.iso6523-actorid-upis.participant.sml.prod.tech.peppol.org&type=NAPTR';

    /** @return iterable<string, array{string}> */
    public static function presentations(): iterable
    {
        yield 'quoted, as Cloudflare writes it' => ['100 10 "U" "Meta:SMP" "!.*!https://smp.example/!" .'];
        yield 'bare, as Google writes it' => ['100 10 U Meta:SMP !.*!https://smp.example/! .'];
    }

    #[DataProvider('presentations')]
    public function testReadsBothPresentationStyles(string $data): void
    {
        self::assertEquals(new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!https://smp.example/!', ''), DnsOverHttpsResolver::parse($data));
    }

    public function testReadsEscapedQuotesAndEmptyStrings(): void
    {
        self::assertEquals(new NaptrRecord(1, 2, '', 'a"b', '', 'next.example.'), DnsOverHttpsResolver::parse('1 2 "" "a\"b" "" next.example.'));
    }

    public function testRefusesSomethingElse(): void
    {
        self::assertNull(DnsOverHttpsResolver::parse('10 "U" "Meta:SMP"'));
    }

    public function testAsksForNaptrAndReturnsTheRecords(): void
    {
        $http = (new RoutingHttpClient())->on(self::URL, self::json(['Status' => 0, 'AD' => true, 'Answer' => [
            ['name' => self::NAME, 'type' => 5, 'data' => 'alias.example.'],
            ['name' => self::NAME, 'type' => 35, 'data' => '100 10 "U" "Meta:SMP" "!.*!https://smp.example/!" .'],
        ]]));

        $records = (new DnsOverHttpsResolver($http, new Psr17Factory(), 'https://doh.example/dns-query', requireDnssec: true))->naptr(self::NAME);

        self::assertCount(1, $records);
        self::assertSame('!.*!https://smp.example/!', $records[0]->regexp);
        self::assertSame([self::URL], $http->requested);
    }

    public function testTreatsNxdomainAsNoRecord(): void
    {
        $http = (new RoutingHttpClient())->on(self::URL, self::json(['Status' => 3]));

        self::assertSame([], (new DnsOverHttpsResolver($http, new Psr17Factory(), 'https://doh.example/dns-query'))->naptr(self::NAME));
    }

    /** @return iterable<string, array{Response|NetworkFailure, bool}> */
    public static function failures(): iterable
    {
        yield 'SERVFAIL' => [self::json(['Status' => 2]), false];
        yield 'HTTP error' => [new Response(503), false];
        yield 'not JSON' => [new Response(200, [], 'nope'), false];
        yield 'no status' => [self::json(['Answer' => []]), false];
        yield 'unreadable record' => [self::json(['Status' => 0, 'Answer' => [['type' => 35, 'data' => 'garbage']]]), false];
        yield 'not authenticated when DNSSEC is required' => [self::json(['Status' => 0, 'AD' => false, 'Answer' => []]), true];
        yield 'network failure' => [new NetworkFailure('timeout', new Request('GET', self::URL)), false];
    }

    #[DataProvider('failures')]
    public function testTurnsFailuresIntoDnsLookupException(Response|NetworkFailure $answer, bool $requireDnssec): void
    {
        $http = (new RoutingHttpClient())->on(self::URL, $answer);

        $this->expectException(DnsLookupException::class);
        (new DnsOverHttpsResolver($http, new Psr17Factory(), 'https://doh.example/dns-query', $requireDnssec))->naptr(self::NAME);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): Response
    {
        return new Response(200, ['Content-Type' => 'application/dns-json'], \json_encode($data, \JSON_THROW_ON_ERROR));
    }
}
