<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\BelgianLookup;
use Martive\EInvoice\Country\Be\ParticipantId;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;
use Martive\EInvoice\Peppol\Lookup\PeppolNetwork;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * Looks a long-lived Belgian public body up in the real Peppol production
 * network. Skipped unless EINVOICE_PEPPOL_LIVE=1 is set:
 *
 *     EINVOICE_PEPPOL_LIVE=1 vendor/bin/phpunit --group peppol-live
 *
 * The signature is checked for integrity only here; the trusted-signature
 * path is covered by Tests\Peppol\Lookup\LivePeppolLookupTest. If the
 * participant changes provider or registration, adjust the expectation.
 */
#[Group('peppol-live')]
final class LiveBelgianLookupTest extends TestCase
{
    /** FPS Finance (FOD Financiën / SPF Finances), the example of the official Belgian Peppol FAQ. */
    private const PUBLIC_BODY = '0308.357.159';

    protected function setUp(): void
    {
        if (\getenv('EINVOICE_PEPPOL_LIVE') !== '1') {
            self::markTestSkipped('Live Peppol lookups run only with EINVOICE_PEPPOL_LIVE=1.');
        }
    }

    public function testABelgianPublicBodyCanReceiveUnderItsEnterpriseNumber(): void
    {
        $lookup = new BelgianLookup(new ParticipantLookup(
            new Psr18Client(HttpClient::create(['timeout' => 20, 'max_redirects' => 0])),
            new Psr17Factory(),
            PeppolNetwork::Production,
        ));

        $receiver = $lookup->receiver(self::PUBLIC_BODY);

        self::assertNotNull($receiver);
        self::assertSame(ParticipantId::SCHEME_ENTERPRISE_NUMBER, $receiver->scheme);
        self::assertTrue($lookup->canReceive(self::PUBLIC_BODY));
    }
}
