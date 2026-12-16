<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Dns\InMemoryDnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\NaptrRecord;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\InMemoryLookupCache;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Peppol\Lookup\SmlLocator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SmlLocatorTest extends TestCase
{
    private const ZONE = 'participant.sml.test.tech.peppol.org';

    public function testQueriesTheHashedNameInTheNetworkZone(): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->add(
            $participant->dnsName(self::ZONE),
            new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!https://smp.vzorovy.example/!'),
        );

        self::assertSame('https://smp.vzorovy.example', (new SmlLocator($dns, PeppolNetwork::Test->smlZone()))->smpUrl($participant));
        self::assertSame([$participant->dnsName(self::ZONE)], $dns->queries);
        self::assertStringEndsWith('.iso6523-actorid-upis.participant.sml.test.tech.peppol.org', $dns->queries[0]);
    }

    public function testAnswersNullForAParticipantWithoutRecord(): void
    {
        self::assertNull((new SmlLocator(new InMemoryDnsResolver(), self::ZONE))->smpUrl(ParticipantIdentifier::from('0245:2020123456')));
    }

    public function testIgnoresRecordsForOtherServicesAndNonTerminalFlags(): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->add(
            $participant->dnsName(self::ZONE),
            new NaptrRecord(10, 10, 'U', 'oasis-bdxr-smp-2', '!.*!https://smp2.vzorovy.example!'),
            new NaptrRecord(10, 10, 'S', 'Meta:SMP', '', 'other.example.'),
        );

        self::assertNull((new SmlLocator($dns, self::ZONE))->smpUrl($participant));
    }

    public function testTakesTheRecordWithTheLowestOrderThenPreference(): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->add(
            $participant->dnsName(self::ZONE),
            new NaptrRecord(200, 1, 'U', 'Meta:SMP', '!.*!https://third.example!'),
            new NaptrRecord(100, 20, 'u', 'meta:smp', '!.*!https://second.example!'),
            new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!https://first.example/smp/!'),
        );

        self::assertSame('https://first.example/smp', (new SmlLocator($dns, self::ZONE))->smpUrl($participant));
    }

    /** @return iterable<string, array{string, string, string|null}> */
    public static function expressions(): iterable
    {
        yield 'match anything' => ['!.*!https://smp.example/!', 'abc.example', 'https://smp.example/'];
        yield 'anchored' => ['!^.*$!https://smp.example!', 'abc.example', 'https://smp.example'];
        yield 'back-reference' => ['!^([a-z]+)\.example$!https://\1.smp.example!', 'abc.example', 'https://abc.smp.example'];
        yield 'case-insensitive flag' => ['!^ABC.*$!https://smp.example!i', 'abc.example', 'https://smp.example'];
        yield 'other delimiter' => ['#.*#https://smp.example#', 'abc.example', 'https://smp.example'];
        yield 'escaped delimiter' => ['!.*!https://smp.example/a\!b!', 'abc.example', 'https://smp.example/a!b'];
        yield 'no match' => ['!^xyz$!https://smp.example!', 'abc.example', null];
        yield 'missing part' => ['!.*!https://smp.example', 'abc.example', null];
        yield 'unknown flag' => ['!.*!https://smp.example!x', 'abc.example', null];
        yield 'alphanumeric delimiter' => ['a.*ahttps://smp.examplea', 'abc.example', null];
        yield 'broken pattern' => ['!(!https://smp.example!', 'abc.example', null];
    }

    #[DataProvider('expressions')]
    public function testAppliesTheNaptrSubstitutionExpression(string $expression, string $subject, ?string $expected): void
    {
        self::assertSame($expected, SmlLocator::applyRegexp($expression, $subject));
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenUrls(): iterable
    {
        yield 'http' => ['!.*!http://smp.example!'];
        yield 'user information' => ['!.*!https://user:pw@smp.example!'];
        yield 'query' => ['!.*!https://smp.example/smp?x=1!'];
        yield 'fragment' => ['!.*!https://smp.example/smp#top!'];
        yield 'not a URL' => ['!.*!smp.example!'];
        yield 'regexp that does not match' => ['!^nothing$!https://smp.example!'];
    }

    #[DataProvider('forbiddenUrls')]
    public function testRefusesSmpAddressesSml130Forbids(string $expression): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->add($participant->dnsName(self::ZONE), new NaptrRecord(100, 10, 'U', 'Meta:SMP', $expression));

        $this->expectException(SmpResponseException::class);
        (new SmlLocator($dns, self::ZONE))->smpUrl($participant);
    }

    public function testAcceptsHttpOnlyWhenAllowed(): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->add($participant->dnsName(self::ZONE), new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!http://smp.example!'));

        self::assertSame('http://smp.example', (new SmlLocator($dns, self::ZONE, allowHttp: true))->smpUrl($participant));
    }

    public function testPassesDnsFailuresOn(): void
    {
        $participant = ParticipantIdentifier::from('0245:2020123456');
        $dns = (new InMemoryDnsResolver())->fail($participant->dnsName(self::ZONE));

        $this->expectException(DnsLookupException::class);
        (new SmlLocator($dns, self::ZONE))->smpUrl($participant);
    }

    public function testCachesAnswersAndAbsences(): void
    {
        $registered = ParticipantIdentifier::from('0245:2020123456');
        $unknown = ParticipantIdentifier::from('0245:2020999999');
        $dns = (new InMemoryDnsResolver())->add($registered->dnsName(self::ZONE), new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!https://smp.example!'));
        $locator = new SmlLocator($dns, self::ZONE, cache: new InMemoryLookupCache());

        foreach ([1, 2] as $round) {
            self::assertSame('https://smp.example', $locator->smpUrl($registered), 'round ' . $round);
            self::assertNull($locator->smpUrl($unknown), 'round ' . $round);
        }
        self::assertCount(2, $dns->queries);
    }
}
