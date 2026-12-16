<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\DocumentTypeIdentifier;
use Martive\EInvoice\Peppol\Lookup\Exception\DnsLookupException;
use Martive\EInvoice\Peppol\Lookup\Exception\SignatureVerificationException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\ParticipantLookup;

/**
 * "Can this Belgian company receive my invoice over Peppol, and under which
 * identifier?", from its enterprise number.
 *
 * A Belgian company is looked up under 0208 (its enterprise number) first:
 * Belgian Peppol service providers must register every Belgian participant
 * under it, and the official FAQ tells senders to deliver to the enterprise
 * number. Only when it cannot receive the document type there is 9925 (its
 * VAT number, an optional extra registration) tried. That second lookup is
 * this library's convenience, not an official rule. See docs/countries/be.md.
 *
 * This is ParticipantLookup with the two Belgian identifiers filled in; the
 * signature and trust settings are the ones the lookup was built with.
 */
final readonly class BelgianLookup
{
    public function __construct(
        private ParticipantLookup $lookup,
    ) {}

    /**
     * The identifier under which the company can receive the document type
     * (default: BIS Billing 3.0 invoice) now: 0208 if it can there, else 9925,
     * else null.
     *
     * @param EnterpriseNumber|VatNumber|string $company an enterprise or VAT number in any form EnterpriseNumber::parse() reads
     *
     * @throws InvalidValueException the company is not a valid enterprise or VAT number
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function receiver(EnterpriseNumber|VatNumber|string $company, ?DocumentTypeIdentifier $documentType = null): ?ParticipantId
    {
        $byNumber = ParticipantId::fromEnterpriseNumber(self::enterpriseNumber($company));
        foreach ([$byNumber, $byNumber->forScheme(ParticipantId::SCHEME_VAT)] as $participant) {
            if ($this->lookup->canReceive((string) $participant, $documentType)) {
                return $participant;
            }
        }

        return null;
    }

    /**
     * Whether the company can receive the document type (default: BIS Billing
     * 3.0 invoice) under either Belgian identifier.
     *
     * @param EnterpriseNumber|VatNumber|string $company an enterprise or VAT number in any form EnterpriseNumber::parse() reads
     *
     * @throws InvalidValueException the company is not a valid enterprise or VAT number
     * @throws DnsLookupException
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function canReceive(EnterpriseNumber|VatNumber|string $company, ?DocumentTypeIdentifier $documentType = null): bool
    {
        return $this->receiver($company, $documentType) !== null;
    }

    /** @throws InvalidValueException */
    private static function enterpriseNumber(EnterpriseNumber|VatNumber|string $company): EnterpriseNumber
    {
        if ($company instanceof EnterpriseNumber) {
            return $company;
        }
        if ($company instanceof VatNumber) {
            return $company->enterpriseNumber;
        }

        return EnterpriseNumber::fromString($company);
    }
}
