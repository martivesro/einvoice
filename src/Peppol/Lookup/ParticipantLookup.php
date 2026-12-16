<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Dns\DnsResolver;
use Martive\EInvoice\Peppol\Lookup\Dns\SystemDnsResolver;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Peppol\Lookup\Exception\SignatureVerificationException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\Internal\SystemClock;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;

/**
 * Answers "can this participant receive this document type over Peppol, and
 * through which access point?" the way a sending access point finds out:
 * SML (DNS U-NAPTR) to find the participant's SMP, then the SMP over HTTPS.
 *
 * Participants are given as "0245:2020798351", as
 * "iso6523-actorid-upis::0245:2020798351", as a Slovak ParticipantId or as a
 * ParticipantIdentifier. Document types default to Peppol BIS Billing 3.0.
 *
 * Every method throws InvalidValueException for an identifier that cannot be
 * a Peppol participant, DnsLookupException when DNS fails,
 * SmpTransportException when the SMP cannot be reached, SmpResponseException
 * for an answer the specification does not allow, and
 * SignatureVerificationException for a signature that does not hold. "Not
 * registered" is not an exception: it is null or false.
 */
final readonly class ParticipantLookup
{
    private SmlLocator $sml;
    private SmpClient $smp;
    private ClockInterface $clock;

    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        PeppolNetwork $network = PeppolNetwork::Production,
        ?DnsResolver $dns = null,
        LookupOptions $options = new LookupOptions(),
        ?LookupCache $cache = null,
        ?ClockInterface $clock = null,
    ) {
        $this->sml = new SmlLocator(
            $dns ?? new SystemDnsResolver(),
            $options->smlZone ?? $network->smlZone(),
            $options->allowHttpSmp,
            $cache,
            $options->cacheTtlSeconds,
        );
        $this->smp = new SmpClient($httpClient, $requestFactory, $options, $cache);
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * The SMP base URL the SML gives for the participant, or null when the
     * participant is not registered in this network.
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpResponseException
     */
    public function smpUrl(ParticipantIdentifier|ParticipantId|string $participant): ?string
    {
        return $this->sml->smpUrl(ParticipantIdentifier::from($participant));
    }

    /**
     * Whether the SML has a record for the participant. DNS only: it says the
     * participant is registered in the network, not what it can receive.
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpResponseException
     */
    public function isRegistered(ParticipantIdentifier|ParticipantId|string $participant): bool
    {
        return $this->smpUrl($participant) !== null;
    }

    /**
     * The document types the participant's SMP lists, or null when the
     * participant is not registered (no SML record, or the SMP does not know
     * it). The list is not signed; check one entry with serviceMetadata().
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    public function capabilities(ParticipantIdentifier|ParticipantId|string $participant): ?ServiceGroup
    {
        $participant = ParticipantIdentifier::from($participant);
        $smpUrl = $this->sml->smpUrl($participant);

        return $smpUrl === null ? null : $this->smp->serviceGroup($smpUrl, $participant);
    }

    /**
     * The signed SMP metadata for one document type, or null when the
     * participant is not registered or has no metadata for it.
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function serviceMetadata(
        ParticipantIdentifier|ParticipantId|string $participant,
        ?DocumentTypeIdentifier $documentType = null,
    ): ?ServiceMetadata {
        $participant = ParticipantIdentifier::from($participant);
        $smpUrl = $this->sml->smpUrl($participant);
        if ($smpUrl === null) {
            return null;
        }

        return $this->smp->serviceMetadata($smpUrl, $participant, $documentType ?? DocumentTypeIdentifier::peppolBisBillingInvoice());
    }

    /**
     * Whether the participant has an endpoint, active now, for the document
     * type (default: BIS Billing 3.0 invoice) in the process (default: any)
     * over the transport (default: Peppol AS4).
     *
     * Look at serviceMetadata()->signature if it matters who said so: this
     * returns true for metadata with SignatureStatus::SignerNotChecked unless
     * LookupOptions::$requireTrustedSignature is set.
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function canReceive(
        ParticipantIdentifier|ParticipantId|string $participant,
        ?DocumentTypeIdentifier $documentType = null,
        ?ProcessIdentifier $process = null,
        string $transportProfile = Endpoint::TRANSPORT_AS4_V2,
    ): bool {
        $metadata = $this->serviceMetadata($participant, $documentType);

        return $metadata !== null && $metadata->endpoints($process, $transportProfile, $this->clock->now()) !== [];
    }

    /**
     * The endpoint to send to: active now, for the document type (default:
     * BIS Billing 3.0 invoice), the process (default: BIS Billing 3.0) and
     * the transport (default: Peppol AS4); null when there is none.
     *
     * @throws InvalidValueException
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function endpoint(
        ParticipantIdentifier|ParticipantId|string $participant,
        ?DocumentTypeIdentifier $documentType = null,
        ?ProcessIdentifier $process = null,
        string $transportProfile = Endpoint::TRANSPORT_AS4_V2,
    ): ?Endpoint {
        $metadata = $this->serviceMetadata($participant, $documentType);
        if ($metadata === null) {
            return null;
        }

        return $metadata->endpoints($process ?? ProcessIdentifier::peppolBisBilling(), $transportProfile, $this->clock->now())[0] ?? null;
    }
}
