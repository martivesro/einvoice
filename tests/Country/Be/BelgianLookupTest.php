<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\BelgianLookup;
use Martive\EInvoice\Country\Be\EnterpriseNumber;
use Martive\EInvoice\Country\Be\VatNumber;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Dns\InMemoryDnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\NaptrRecord;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\LookupOptions;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\FixedClock;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\RoutingHttpClient;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\SmpDocuments;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\TestPki;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('openssl')]
final class BelgianLookupTest extends TestCase
{
    private const SMP = 'https://smp.voorbeeld.example';
    private const BY_NUMBER = '0208:0123456749';
    private const BY_VAT = '9925:BE0123456749';

    private RoutingHttpClient $http;
    private InMemoryDnsResolver $dns;

    protected function setUp(): void
    {
        $this->http = new RoutingHttpClient();
        $this->dns = new InMemoryDnsResolver();
    }

    public function testFindsACompanyUnderItsEnterpriseNumber(): void
    {
        $this->register(self::BY_NUMBER);

        $lookup = $this->lookup();

        self::assertSame(self::BY_NUMBER, (string) $lookup->receiver('0123.456.749'));
        self::assertTrue($lookup->canReceive(EnterpriseNumber::fromString('0123456749')));
        self::assertTrue($lookup->canReceive(VatNumber::fromString('BE0123456749')));
        self::assertSame([self::url(self::BY_NUMBER), self::url(self::BY_NUMBER), self::url(self::BY_NUMBER)], $this->http->requested, 'The VAT number is not asked when 0208 answers.');
    }

    public function testFallsBackToTheVatNumber(): void
    {
        $this->register(self::BY_VAT);

        self::assertSame(self::BY_VAT, (string) $this->lookup()->receiver('BE0123456749'));
    }

    public function testPrefersTheEnterpriseNumberWhenBothAreRegistered(): void
    {
        $this->register(self::BY_NUMBER);
        $this->register(self::BY_VAT);

        self::assertSame(self::BY_NUMBER, (string) $this->lookup()->receiver('0123456749'));
    }

    public function testTriesTheVatNumberWhenTheEnterpriseNumberCannotReceiveTheDocumentType(): void
    {
        $this->register(self::BY_NUMBER, SmpDocuments::CREDIT_NOTE);
        $this->register(self::BY_VAT);

        self::assertSame(self::BY_VAT, (string) $this->lookup()->receiver('0123456749'));
        self::assertSame(self::BY_NUMBER, (string) $this->lookup()->receiver('0123456749', DocumentTypeIdentifier::peppolBisBillingCreditNote()));
    }

    public function testAnswersNoForACompanyThatIsNotRegistered(): void
    {
        $lookup = $this->lookup();

        self::assertNull($lookup->receiver('0123456749'));
        self::assertFalse($lookup->canReceive('0123456749'));
        self::assertSame([], $this->http->requested);
    }

    public function testRefusesAnInvalidNumberBeforeAnyQuery(): void
    {
        try {
            $this->lookup()->canReceive('0123456748');
            self::fail('Expected an exception.');
        } catch (InvalidValueException) {
            self::assertSame([], $this->dns->queries);
        }
    }

    private function register(string $participant, string $documentType = SmpDocuments::INVOICE): void
    {
        $this->dns->add(
            ParticipantIdentifier::from($participant)->dnsName(PeppolNetwork::Production->smlZone()),
            new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!' . self::SMP . '/!'),
        );
        $pki = TestPki::get();
        $this->http->on(
            self::url($participant, $documentType),
            SmpDocuments::sign(SmpDocuments::serviceMetadata($participant, $documentType), $pki->smpKey, $pki->smpPem),
        );
    }

    private static function url(string $participant, string $documentType = SmpDocuments::INVOICE): string
    {
        return self::SMP . '/' . \rawurlencode('iso6523-actorid-upis::' . $participant) . '/services/' . \rawurlencode('busdox-docid-qns::' . $documentType);
    }

    private function lookup(): BelgianLookup
    {
        $pki = TestPki::get();

        return new BelgianLookup(new ParticipantLookup(
            $this->http,
            new Psr17Factory(),
            PeppolNetwork::Production,
            $this->dns,
            new LookupOptions(trustAnchors: TrustAnchors::fromPem($pki->rootPem, $pki->smpCaPem), requireTrustedSignature: true),
            clock: new FixedClock(),
        ));
    }
}
