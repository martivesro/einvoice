<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Dns\InMemoryDnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\NaptrRecord;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\Endpoint;
use Martive\EInvoice\Peppol\Lookup\Exception\SignatureVerificationException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\InMemoryLookupCache;
use Martive\EInvoice\Peppol\Lookup\LookupCache;
use Martive\EInvoice\Peppol\Lookup\LookupOptions;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Martive\EInvoice\Peppol\Lookup\ProcessIdentifier;
use Martive\EInvoice\Peppol\Lookup\Signature\SignatureStatus;
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\FixedClock;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\NetworkFailure;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\RoutingHttpClient;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\SmpDocuments;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\TestPki;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('openssl')]
final class ParticipantLookupTest extends TestCase
{
    private const PARTICIPANT = '0245:2020123456';
    private const SMP = 'https://smp.vzorovy.example/smp';
    private const GROUP_URL = self::SMP . '/iso6523-actorid-upis%3A%3A0245%3A2020123456';
    private const INVOICE_URL = self::GROUP_URL . '/services/busdox-docid-qns%3A%3Aurn%3Aoasis%3Anames%3Aspecification%3Aubl%3Aschema%3Axsd%3AInvoice-2%3A%3AInvoice%23%23urn%3Acen.eu%3Aen16931%3A2017%23compliant%23urn%3Afdc%3Apeppol.eu%3A2017%3Apoacc%3Abilling%3A3.0%3A%3A2.1';
    private const CREDIT_NOTE_URL = self::GROUP_URL . '/services/busdox-docid-qns%3A%3Aurn%3Aoasis%3Anames%3Aspecification%3Aubl%3Aschema%3Axsd%3ACreditNote-2%3A%3ACreditNote%23%23urn%3Acen.eu%3Aen16931%3A2017%23compliant%23urn%3Afdc%3Apeppol.eu%3A2017%3Apoacc%3Abilling%3A3.0%3A%3A2.1';

    private RoutingHttpClient $http;
    private InMemoryDnsResolver $dns;
    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->http = new RoutingHttpClient();
        $this->clock = new FixedClock('2027-01-20T08:00:00Z');
        $this->dns = (new InMemoryDnsResolver())->add(
            ParticipantIdentifier::from(self::PARTICIPANT)->dnsName(PeppolNetwork::Production->smlZone()),
            new NaptrRecord(100, 10, 'U', 'Meta:SMP', '!.*!' . self::SMP . '/!'),
        );
    }

    public function testFindsTheEndpointOfARegisteredParticipant(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $endpoint = $this->lookup(trusted: true)->endpoint(self::PARTICIPANT);

        self::assertNotNull($endpoint);
        self::assertSame(Endpoint::TRANSPORT_AS4_V2, $endpoint->transportProfile);
        self::assertSame('https://ap.vzorovy-bod.example/as4', $endpoint->address);
        self::assertSame('CN=PSK000100, OU=INVENTED TEST AP, O=Vzorový prístupový bod s.r.o., C=SK', $endpoint->certificate?->subject);
        self::assertSame('podpora@vzorovy-bod.example', $endpoint->technicalContactUrl);
        self::assertSame('https://vzorovy-bod.example/peppol', $endpoint->technicalInformationUrl);
        self::assertSame('Vzorová služba', $endpoint->serviceDescription);
        self::assertFalse($endpoint->requireBusinessLevelSignature);
        self::assertEquals(new \DateTimeImmutable('2026-01-01T00:00:00Z'), $endpoint->serviceActivationDate);
        self::assertEquals(new \DateTimeImmutable('2028-12-31T22:59:59Z'), $endpoint->serviceExpirationDate);
        self::assertSame([self::INVOICE_URL], $this->http->requested);
    }

    public function testReportsATrustedSignatureAndItsSigner(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $metadata = $this->lookup(trusted: true)->serviceMetadata(self::PARTICIPANT);

        self::assertNotNull($metadata);
        self::assertSame(SignatureStatus::Trusted, $metadata->signature->status);
        self::assertSame('CN=PSK000001, OU=INVENTED TEST SMP, O=Vzorový SMP s.r.o., C=SK', $metadata->signature->signer?->subject);
        self::assertSame(self::INVOICE_URL, $metadata->sourceUrl);
        self::assertNull($metadata->redirectedFrom);
    }

    public function testSaysWhenTheSignerWasNotChecked(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $metadata = $this->lookup()->serviceMetadata(self::PARTICIPANT);

        self::assertSame(SignatureStatus::SignerNotChecked, $metadata?->signature->status);
        self::assertFalse($metadata->signature->isTrusted());
        self::assertTrue($this->lookup()->canReceive(self::PARTICIPANT));
    }

    public function testRefusesAnUncheckedSignerWhenATrustedOneIsRequired(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('a trusted signature is required');
        $this->lookup(options: new LookupOptions(requireTrustedSignature: true))->canReceive(self::PARTICIPANT);
    }

    public function testAcceptsTheSlovakParticipantIdAndTheFullUriForm(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));
        $lookup = $this->lookup();

        self::assertTrue($lookup->canReceive(ParticipantId::fromString('2020123456')));
        self::assertTrue($lookup->canReceive('iso6523-actorid-upis::0245:2020123456'));
    }

    public function testFindsTheCreditNoteUnderItsOwnDocumentType(): void
    {
        $this->http->on(self::CREDIT_NOTE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, SmpDocuments::CREDIT_NOTE)));
        $lookup = $this->lookup();

        self::assertTrue($lookup->canReceive(self::PARTICIPANT, DocumentTypeIdentifier::peppolBisBillingCreditNote()));
        self::assertFalse($lookup->canReceive(self::PARTICIPANT)); // the invoice answers 404
    }

    public function testAnswersNoWithoutAskingAnSmpWhenTheParticipantIsNotRegistered(): void
    {
        $lookup = $this->lookup();

        self::assertFalse($lookup->isRegistered('0245:2020999999'));
        self::assertNull($lookup->capabilities('0245:2020999999'));
        self::assertNull($lookup->endpoint('0245:2020999999'));
        self::assertFalse($lookup->canReceive('0245:2020999999'));
        self::assertSame([], $this->http->requested);
        self::assertTrue($lookup->isRegistered(self::PARTICIPANT));
        self::assertSame(self::SMP, $lookup->smpUrl(self::PARTICIPANT));
    }

    public function testListsTheDocumentTypesOfTheServiceGroup(): void
    {
        $this->http->on(self::GROUP_URL, SmpDocuments::serviceGroup(self::PARTICIPANT, [
            self::INVOICE_URL,
            self::CREDIT_NOTE_URL,
            'https://smp.vzorovy.example/smp/iso6523-actorid-upis%3A%3A0245%3A2020123456/services/garbage',
        ]));

        $group = $this->lookup()->capabilities(self::PARTICIPANT);

        self::assertNotNull($group);
        self::assertSame(self::SMP, $group->smpUrl);
        self::assertEquals([DocumentTypeIdentifier::peppolBisBillingInvoice(), DocumentTypeIdentifier::peppolBisBillingCreditNote()], $group->documentTypes);
        self::assertTrue($group->supports(DocumentTypeIdentifier::peppolBisBillingCreditNote()));
        self::assertCount(1, $group->unreadableReferences);
    }

    public function testAnswersNullWhenTheSmpDoesNotKnowTheParticipant(): void
    {
        self::assertNull($this->lookup()->capabilities(self::PARTICIPANT));
        self::assertSame([self::GROUP_URL], $this->http->requested);
    }

    /** @return iterable<string, array{array<string, string|null>, string}> */
    public static function inactiveEndpoints(): iterable
    {
        yield 'not yet active' => [['activation' => '2027-02-01T00:00:00Z'], 'activation in the future'];
        yield 'expired' => [['expiration' => '2027-01-20T07:59:59Z'], 'expiration in the past'];
        yield 'expired, local time without zone read as UTC' => [['expiration' => '2027-01-20T07:00:00'], 'no zone'];
        yield 'another transport' => [['transport' => 'busdox-transport-as2-ver2p0'], 'AS2 was removed'];
    }

    /** @param array<string, string|null> $endpoint */
    #[DataProvider('inactiveEndpoints')]
    public function testIgnoresEndpointsThatAreNotActiveOrUseAnotherTransport(array $endpoint, string $why): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, endpoint: $endpoint)));
        $lookup = $this->lookup();

        self::assertFalse($lookup->canReceive(self::PARTICIPANT), $why);
        self::assertNull($lookup->endpoint(self::PARTICIPANT), $why);
    }

    public function testTreatsMissingDatesAsAlwaysValid(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, endpoint: ['activation' => null, 'expiration' => null, 'information' => null])));

        $endpoint = $this->lookup()->endpoint(self::PARTICIPANT);

        self::assertNotNull($endpoint);
        self::assertNull($endpoint->serviceActivationDate);
        self::assertNull($endpoint->technicalInformationUrl);
    }

    public function testMatchesTheProcess(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, process: 'urn:fdc:peppol.eu:2017:poacc:selfbilling:01:1.0')));
        $lookup = $this->lookup();

        self::assertNull($lookup->endpoint(self::PARTICIPANT)); // default: the BIS Billing process
        self::assertTrue($lookup->canReceive(self::PARTICIPANT)); // default: any process
        self::assertNotNull($lookup->endpoint(self::PARTICIPANT, process: new ProcessIdentifier('cenbii-procid-ubl', 'urn:fdc:peppol.eu:2017:poacc:selfbilling:01:1.0')));
    }

    public function testKeepsAnEndpointWhoseCertificateCannotBeRead(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, endpoint: ['certificate' => 'not a certificate'])));

        $endpoint = $this->lookup()->endpoint(self::PARTICIPANT);

        self::assertNotNull($endpoint);
        self::assertNull($endpoint->certificate);
    }

    public function testRefusesContentChangedAfterSigning(): void
    {
        $signed = self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT));
        $this->http->on(self::INVOICE_URL, \str_replace('https://ap.vzorovy-bod.example/as4', 'https://ap.attacker.example/as4', $signed));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('does not match the signed digest');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesASignatureValueThatDoesNotMatch(): void
    {
        // Signed by one key, but carrying another certificate.
        $pki = TestPki::get();
        $this->http->on(self::INVOICE_URL, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->rogueKey, $pki->smpPem));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('the signature value does not match');
        $this->lookup(trusted: true)->endpoint(self::PARTICIPANT);
    }

    public function testRefusesASignerOutsideTheTrustAnchors(): void
    {
        $pki = TestPki::get();
        $this->http->on(self::INVOICE_URL, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->rogueKey, $pki->roguePem));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('does not chain to the given trust anchors');
        $this->lookup(trusted: true)->endpoint(self::PARTICIPANT);
    }

    public function testRefusesATrustAnchorSetWithoutTheIntermediate(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $this->expectException(SignatureVerificationException::class);
        $this->lookup(options: new LookupOptions(trustAnchors: TrustAnchors::fromPem(TestPki::get()->rootPem)))->endpoint(self::PARTICIPANT);
    }

    /** @return iterable<string, array{array{signatureMethod?: string, digestMethod?: string, referenceUri?: string, transforms?: list<string>, c14n?: string, keyInfo?: bool}, string}> */
    public static function signatureShapes(): iterable
    {
        yield 'SHA-1 signature' => [['signatureMethod' => 'http://www.w3.org/2000/09/xmldsig#rsa-sha1'], 'signature method'];
        yield 'SHA-1 digest' => [['digestMethod' => 'http://www.w3.org/2000/09/xmldsig#sha1'], 'digest method'];
        yield 'reference by ID' => [['referenceUri' => '#metadata'], 'Reference URI'];
        yield 'no transform' => [['transforms' => []], 'transforms'];
        yield 'XPath transform' => [['transforms' => ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', 'http://www.w3.org/TR/1999/REC-xpath-19991116']], 'transforms'];
        yield 'C14N with comments' => [['c14n' => 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315#WithComments'], 'canonicalization'];
        yield 'no certificate' => [['keyInfo' => false], 'X509Certificate'];
    }

    /** @param array{signatureMethod?: string, digestMethod?: string, referenceUri?: string, transforms?: list<string>, c14n?: string, keyInfo?: bool} $options */
    #[DataProvider('signatureShapes')]
    public function testRefusesSignaturesOutsideTheSmpSpecification(array $options, string $message): void
    {
        $pki = TestPki::get();
        $this->http->on(self::INVOICE_URL, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->smpKey, $pki->smpPem, $options));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage($message);
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testAcceptsStrongerHashesAndExclusiveCanonicalization(): void
    {
        $pki = TestPki::get();
        $this->http->on(self::INVOICE_URL, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->smpKey, $pki->smpPem, [
            'signatureMethod' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512',
            'digestMethod' => 'http://www.w3.org/2001/04/xmlenc#sha512',
            'c14n' => 'http://www.w3.org/2001/10/xml-exc-c14n#',
            'transforms' => ['http://www.w3.org/2000/09/xmldsig#enveloped-signature', 'http://www.w3.org/2001/10/xml-exc-c14n#'],
        ]));

        self::assertSame(SignatureStatus::Trusted, $this->lookup(trusted: true)->serviceMetadata(self::PARTICIPANT)?->signature->status);
    }

    public function testRefusesAnUnsignedAnswer(): void
    {
        $this->http->on(self::INVOICE_URL, SmpDocuments::serviceMetadata(self::PARTICIPANT));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('not signed');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesASecondSignature(): void
    {
        $pki = TestPki::get();
        $once = SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->smpKey, $pki->smpPem);
        $this->http->on(self::INVOICE_URL, SmpDocuments::sign($once, $pki->smpKey, $pki->smpPem));

        $this->expectException(SignatureVerificationException::class);
        $this->expectExceptionMessage('more than one signature');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesAnswersForAnotherParticipant(): void
    {
        // A valid, signed answer of another participant replayed for this one.
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata('0245:2020999999')));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('another participant');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testComparesTheParticipantWithoutCase(): void
    {
        $this->dns->add(ParticipantIdentifier::from('9915:abc')->dnsName(PeppolNetwork::Production->smlZone()), new NaptrRecord(1, 1, 'U', 'Meta:SMP', '!.*!' . self::SMP . '!'));
        $this->http->on(self::SMP . '/iso6523-actorid-upis%3A%3A9915%3AABC/services/' . \rawurlencode('busdox-docid-qns::' . SmpDocuments::INVOICE), self::signed(SmpDocuments::serviceMetadata('9915:abc')));

        self::assertTrue($this->lookup()->canReceive('9915:ABC'));
    }

    public function testRefusesAnswersForAnotherDocumentTypeEvenIfOnlyTheCaseDiffers(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, \strtoupper(SmpDocuments::INVOICE))));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('another document type');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testFollowsOneSmpRedirectToTheCertificateItNames(): void
    {
        $target = 'https://smp.iny.example/iso6523-actorid-upis%3A%3A0245%3A2020123456/services/' . \rawurlencode('busdox-docid-qns::' . SmpDocuments::INVOICE);
        $pki = TestPki::get();
        $this->http
            ->on(self::INVOICE_URL, self::signed(SmpDocuments::redirect($target, 'CN=PSK000002,OU=INVENTED TEST SMP,O=Iný SMP a.s.,C=SK')))
            ->on($target, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->otherSmpKey, $pki->otherSmpPem));

        $metadata = $this->lookup(trusted: true)->serviceMetadata(self::PARTICIPANT);

        self::assertNotNull($metadata);
        self::assertSame($target, $metadata->sourceUrl);
        self::assertSame(self::INVOICE_URL, $metadata->redirectedFrom);
        self::assertSame('PSK000002', $metadata->signature->signer?->subjectAttributes['CN'] ?? null);
        self::assertSame([self::INVOICE_URL, $target], $this->http->requested);
    }

    public function testAcceptsTheCommonNameAsCertificateUid(): void
    {
        $target = 'https://smp.iny.example/x/services/y';
        $pki = TestPki::get();
        $this->http
            ->on(self::INVOICE_URL, self::signed(SmpDocuments::redirect($target, 'PSK000002')))
            ->on($target, SmpDocuments::sign(SmpDocuments::serviceMetadata(self::PARTICIPANT), $pki->otherSmpKey, $pki->otherSmpPem));

        self::assertTrue($this->lookup(trusted: true)->canReceive(self::PARTICIPANT));
    }

    public function testRefusesARedirectTargetSignedByAnotherCertificate(): void
    {
        $target = 'https://smp.iny.example/x/services/y';
        $this->http
            ->on(self::INVOICE_URL, self::signed(SmpDocuments::redirect($target, 'CN=PSK000002,OU=INVENTED TEST SMP,O=Iný SMP a.s.,C=SK')))
            ->on($target, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('the redirect named the certificate');
        $this->lookup(trusted: true)->endpoint(self::PARTICIPANT);
    }

    public function testRefusesASecondRedirect(): void
    {
        $target = 'https://smp.iny.example/x/services/y';
        $this->http
            ->on(self::INVOICE_URL, self::signed(SmpDocuments::redirect($target, 'PSK000001')))
            ->on($target, self::signed(SmpDocuments::redirect('https://smp.tretie.example/z/services/y', 'PSK000001')));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('only one is allowed');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesARedirectToPlainHttp(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::redirect('http://smp.iny.example/x/services/y', 'PSK000001')));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('does not use https');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    /** @return iterable<string, array{Response|string, string}> */
    public static function badAnswers(): iterable
    {
        yield 'HTTP redirect' => [new Response(301, ['Location' => 'https://elsewhere.example/']), 'HTTP redirect'];
        yield 'server error' => [new Response(500), 'HTTP 500'];
        yield 'not XML' => ['<html>oops', 'not well-formed'];
        yield 'DOCTYPE' => ['<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><x/>', 'DOCTYPE'];
        yield 'wrong document' => ['<?xml version="1.0"?><ServiceGroup xmlns="http://busdox.org/serviceMetadata/publishing/1.0/"/>', 'expected an SMP SignedServiceMetadata'];
        yield 'too large' => [\str_repeat(' ', 2048) . '<x/>', 'larger than the limit'];
    }

    #[DataProvider('badAnswers')]
    public function testRefusesAnswersTheSpecificationDoesNotAllow(Response|string $answer, string $message): void
    {
        $this->http->on(self::INVOICE_URL, $answer);

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage($message);
        $this->lookup(options: new LookupOptions(maxResponseBytes: 1024))->endpoint(self::PARTICIPANT);
    }

    public function testRefusesAMetadataAnswerWithNeitherInformationNorRedirect(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed('<SignedServiceMetadata xmlns="http://busdox.org/serviceMetadata/publishing/1.0/"><ServiceMetadata/></SignedServiceMetadata>'));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('neither ServiceInformation nor Redirect');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesAnUnreadableDate(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT, endpoint: ['activation' => '1. 1. 2026'])));

        $this->expectException(SmpResponseException::class);
        $this->expectExceptionMessage('not an xs:dateTime');
        $this->lookup()->endpoint(self::PARTICIPANT);
    }

    public function testRefusesAServiceGroupOfAnotherParticipant(): void
    {
        $this->http->on(self::GROUP_URL, SmpDocuments::serviceGroup('0245:2020999999', []));

        $this->expectException(SmpResponseException::class);
        $this->lookup()->capabilities(self::PARTICIPANT);
    }

    public function testWrapsNetworkFailures(): void
    {
        $this->http->on(self::INVOICE_URL, new NetworkFailure('Connection timed out', new Request('GET', self::INVOICE_URL)));

        $this->expectException(SmpTransportException::class);
        $this->expectExceptionMessage('Connection timed out');
        $this->lookup()->canReceive(self::PARTICIPANT);
    }

    public function testRefusesAnInvalidParticipantBeforeAnyQuery(): void
    {
        try {
            $this->lookup()->canReceive('0000:abc');
            self::fail('No exception.');
        } catch (InvalidValueException) {
            self::assertSame([], $this->dns->queries);
        }
    }

    public function testServesRepeatedLookupsFromTheCacheAndChecksTheSignatureAgain(): void
    {
        $this->http->on(self::INVOICE_URL, self::signed(SmpDocuments::serviceMetadata(self::PARTICIPANT)));
        $cache = new InMemoryLookupCache($this->clock);
        $lookup = $this->lookup(cache: $cache);

        self::assertTrue($lookup->canReceive(self::PARTICIPANT));
        self::assertTrue($lookup->canReceive(self::PARTICIPANT));
        self::assertCount(1, $this->dns->queries);
        self::assertCount(1, $this->http->requested);

        // A cache that hands back altered bytes does not get past the signature.
        $tampering = new class ($cache) implements LookupCache {
            public function __construct(private readonly LookupCache $inner) {}

            public function get(string $key): ?string
            {
                $value = $this->inner->get($key);

                return $value === null ? null : \str_replace('ap.vzorovy-bod.example', 'ap.attacker.example', $value);
            }

            public function set(string $key, string $value, int $ttlSeconds): void
            {
                $this->inner->set($key, $value, $ttlSeconds);
            }
        };
        $this->expectException(SignatureVerificationException::class);
        $this->lookup(cache: $tampering)->endpoint(self::PARTICIPANT);
    }

    public function testCacheEntriesExpire(): void
    {
        $cache = new InMemoryLookupCache($this->clock);
        $cache->set('k', 'v', 60);
        $cache->set('never', 'v', 0);

        self::assertSame('v', $cache->get('k'));
        self::assertNull($cache->get('never'));
        $this->clock->now = $this->clock->now->modify('+61 seconds');
        self::assertNull($cache->get('k'));
    }

    public function testUsesAZoneOfYourOwn(): void
    {
        $dns = (new InMemoryDnsResolver())->add(
            ParticipantIdentifier::from(self::PARTICIPANT)->dnsName('sml.vlastne.example'),
            new NaptrRecord(1, 1, 'U', 'Meta:SMP', '!.*!https://smp.vlastne.example!'),
        );
        $lookup = new ParticipantLookup($this->http, new Psr17Factory(), dns: $dns, options: new LookupOptions(smlZone: 'sml.vlastne.example'));

        self::assertSame('https://smp.vlastne.example', $lookup->smpUrl(self::PARTICIPANT));
    }

    public function testLooksUpTheTestNetworkInItsOwnZone(): void
    {
        $lookup = new ParticipantLookup($this->http, new Psr17Factory(), PeppolNetwork::Test, $this->dns);

        self::assertFalse($lookup->isRegistered(self::PARTICIPANT));
        self::assertStringEndsWith('.participant.sml.test.tech.peppol.org', $this->dns->queries[0]);
    }

    private function lookup(bool $trusted = false, ?LookupOptions $options = null, ?LookupCache $cache = null): ParticipantLookup
    {
        $pki = TestPki::get();
        $options ??= new LookupOptions(trustAnchors: $trusted ? TrustAnchors::fromPem($pki->rootPem, $pki->smpCaPem) : null);

        return new ParticipantLookup($this->http, new Psr17Factory(), PeppolNetwork::Production, $this->dns, $options, $cache, $this->clock);
    }

    private static function signed(string $xml): string
    {
        $pki = TestPki::get();

        return SmpDocuments::sign($xml, $pki->smpKey, $pki->smpPem);
    }
}
