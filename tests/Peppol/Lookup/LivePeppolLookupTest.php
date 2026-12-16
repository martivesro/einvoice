<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup;

use Martive\EInvoice\Peppol\Lookup\Directory\PeppolDirectoryClient;
use Martive\EInvoice\Peppol\Lookup\Dns\DnsOverHttpsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\SystemDnsResolver;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\Endpoint;
use Martive\EInvoice\Peppol\Lookup\LookupOptions;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Peppol\Lookup\Signature\SignatureStatus;
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * Looks real, long-lived public participants up in the real Peppol networks.
 * Needs DNS and HTTPS to the internet, so it is skipped unless
 * EINVOICE_PEPPOL_LIVE=1 is set:
 *
 *     EINVOICE_PEPPOL_LIVE=1 vendor/bin/phpunit --group peppol-live
 *
 * The Peppol G3 CA certificates are fetched from the addresses in the
 * certificates' own "CA Issuers" extension into build/peppol-pki/ (never
 * committed) and pinned by the SHA-256 of their DER bytes, as downloaded on
 * 16 December 2026. The participants are public bodies listed in the Peppol
 * Directory; if one of them changes provider, adjust the expectations.
 */
#[Group('peppol-live')]
#[RequiresPhpExtension('openssl')]
final class LivePeppolLookupTest extends TestCase
{
    /** URL => SHA-256 of the DER certificate. */
    private const PRODUCTION_ANCHORS = [
        'http://cacerts.one.nl.digicert.com/PEPPOLRootCA-G3.crt' => 'b6075b9f8655e756777f182d1407c0049442d3a2f57dff9781523828f331f211',
        'http://cacerts.one.nl.digicert.com/PEPPOLSERVICEMETADATAPUBLISHERCA-G3.crt' => 'd9e17467c69e51fc4f5c5263542fc68d2abba5dfaae62e87fbd6829f1de621c4',
    ];

    private const TEST_ANCHORS = [
        'http://cacerts.one.nl.digicert.com/PEPPOLRootTESTCA-G3.crt' => '8b4e0e5dc7c8208cba88edebfad31e064740d896ab6e18de0b03386fd24be734',
        'http://cacerts.one.nl.digicert.com/PEPPOLSERVICEMETADATAPUBLISHERTESTCA-G3.crt' => 'eb78dabb622bbc701592f085bc27ab817fe1c0d4753ae829682e8127b3b00ce7',
    ];

    protected function setUp(): void
    {
        if (\getenv('EINVOICE_PEPPOL_LIVE') !== '1') {
            self::markTestSkipped('Live Peppol lookups run only with EINVOICE_PEPPOL_LIVE=1.');
        }
    }

    /** @return iterable<string, array{PeppolNetwork, string, string}> */
    public static function participants(): iterable
    {
        yield 'Slovak Ministry of Finance, production' => [PeppolNetwork::Production, '0245:2020798351', 'Ministerstvo financií'];
        yield 'Norwegian Tax Administration, production' => [PeppolNetwork::Production, '0192:974761076', 'SKATTEETATEN'];
        yield 'Norwegian Digitalisation Agency, production' => [PeppolNetwork::Production, '0192:991825827', 'DIGITALISERINGSDIREKTORATET'];
        yield 'Austrian federal e-invoicing test participant, test network' => [PeppolNetwork::Test, '9915:test', ''];
    }

    #[DataProvider('participants')]
    public function testFindsTheSmpThroughNaptrWithDnsGetRecord(PeppolNetwork $network, string $participant, string $name): void
    {
        $records = (new SystemDnsResolver())->naptr(ParticipantIdentifier::from($participant)->dnsName($network->smlZone()));

        self::assertNotSame([], $records, 'dns_get_record() returned no NAPTR record');
        self::assertSame('Meta:SMP', $records[0]->services);
        self::assertStringContainsString('!https://', $records[0]->regexp);
    }

    #[DataProvider('participants')]
    public function testDnsOverHttpsAgreesWithTheSystemResolver(PeppolNetwork $network, string $participant, string $name): void
    {
        $factory = new Psr17Factory();
        $viaDoh = new ParticipantLookup(self::http(), $factory, $network, new DnsOverHttpsResolver(self::http(), $factory, requireDnssec: true));
        $viaSystem = new ParticipantLookup(self::http(), $factory, $network);

        self::assertSame($viaSystem->smpUrl($participant), $viaDoh->smpUrl($participant));
    }

    #[DataProvider('participants')]
    public function testCanReceiveBisBillingWithATrustedSignature(PeppolNetwork $network, string $participant, string $name): void
    {
        $lookup = new ParticipantLookup(self::http(), new Psr17Factory(), $network, options: new LookupOptions(
            trustAnchors: self::anchors($network === PeppolNetwork::Production ? self::PRODUCTION_ANCHORS : self::TEST_ANCHORS),
            requireTrustedSignature: true,
        ));

        self::assertTrue($lookup->isRegistered($participant));
        $group = $lookup->capabilities($participant);
        self::assertNotNull($group);
        self::assertTrue($group->supports(DocumentTypeIdentifier::peppolBisBillingInvoice()));

        foreach ([DocumentTypeIdentifier::peppolBisBillingInvoice(), DocumentTypeIdentifier::peppolBisBillingCreditNote()] as $documentType) {
            $metadata = $lookup->serviceMetadata($participant, $documentType);
            self::assertNotNull($metadata);
            self::assertSame(SignatureStatus::Trusted, $metadata->signature->status);
            self::assertTrue($lookup->canReceive($participant, $documentType));
            $endpoint = $lookup->endpoint($participant, $documentType);
            self::assertNotNull($endpoint);
            self::assertSame(Endpoint::TRANSPORT_AS4_V2, $endpoint->transportProfile);
            self::assertStringStartsWith('https://', $endpoint->address);
            self::assertNotNull($endpoint->certificate);
            self::assertStringContainsString($network === PeppolNetwork::Production ? 'PEPPOL PRODUCTION AP' : 'PEPPOL TEST AP', (string) $endpoint->certificate->subject);
        }
    }

    public function testAnswersNoForAnUnregisteredParticipant(): void
    {
        $lookup = new ParticipantLookup(self::http(), new Psr17Factory());

        self::assertFalse($lookup->isRegistered('9915:martive-einvoice-unregistered'));
        self::assertFalse($lookup->canReceive('9915:martive-einvoice-unregistered'));
    }

    /** @return iterable<string, array{PeppolNetwork, string, string}> the participants that publish a business card */
    public static function businessCards(): iterable
    {
        foreach (self::participants() as $case => $data) {
            if ($data[2] !== '') {
                yield $case => $data;
            }
        }
    }

    #[DataProvider('businessCards')]
    public function testFindsTheBusinessCardInTheDirectory(PeppolNetwork $network, string $participant, string $name): void
    {
        $match = (new PeppolDirectoryClient(self::http(), new Psr17Factory(), $network))->participant($participant);

        self::assertNotNull($match);
        self::assertStringContainsString($name, (string) $match->name());
    }

    private static function http(): Psr18Client
    {
        return new Psr18Client(HttpClient::create(['timeout' => 20, 'max_redirects' => 0]));
    }

    /** @param array<string, string> $pins */
    private static function anchors(array $pins): TrustAnchors
    {
        $directory = \dirname(__DIR__, 3) . '/build/peppol-pki';
        if (!\is_dir($directory) && !\mkdir($directory, 0o777, true) && !\is_dir($directory)) {
            self::fail('Cannot create ' . $directory);
        }
        $files = [];
        foreach ($pins as $url => $sha256) {
            $file = $directory . '/' . \basename($url);
            if (!\is_file($file) || \hash_file('sha256', $file) !== $sha256) {
                $der = \file_get_contents($url);
                self::assertIsString($der, 'Cannot download ' . $url);
                self::assertSame($sha256, \hash('sha256', $der), 'The certificate at ' . $url . ' is not the pinned one.');
                \file_put_contents($file, $der);
            }
            $files[] = $file;
        }

        return TrustAnchors::fromFiles(...$files);
    }
}
