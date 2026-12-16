<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol;

/**
 * A Peppol document type identifier: a scheme ("busdox-docid-qns") and a
 * value. Both are case-sensitive (Policy for use of Identifiers, POLICY 2),
 * so equals() compares them exactly.
 */
final readonly class DocumentTypeIdentifier implements \Stringable
{
    /** The exact-match scheme used by Peppol BIS Billing 3.0. */
    public const SCHEME_QNS = 'busdox-docid-qns';

    /** The scheme of Peppol PINT, which may carry a wildcard. */
    public const SCHEME_WILDCARD = 'peppol-doctype-wildcard';

    public function __construct(
        public string $scheme,
        public string $value,
    ) {}

    /** Peppol BIS Billing 3.0 UBL Invoice. */
    public static function peppolBisBillingInvoice(): self
    {
        return new self(self::SCHEME_QNS, 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##' . Peppol::CUSTOMIZATION_ID . '::2.1');
    }

    /** Peppol BIS Billing 3.0 UBL CreditNote. */
    public static function peppolBisBillingCreditNote(): self
    {
        return new self(self::SCHEME_QNS, 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2::CreditNote##' . Peppol::CUSTOMIZATION_ID . '::2.1');
    }

    /**
     * Reads "<scheme>::<value>", as in "busdox-docid-qns::urn:oasis:...::2.1".
     *
     * @throws InvalidValueException
     */
    public static function fromUri(string $uri): self
    {
        $parts = \explode('::', $uri, 2);
        if (\count($parts) !== 2 || \preg_match('/^[a-z0-9-]{1,25}$/D', $parts[0]) !== 1 || $parts[1] === '') {
            throw new InvalidValueException(\sprintf('"%s" is not a Peppol document type identifier: expected "<scheme>::<value>".', \substr($uri, 0, 200)));
        }

        return new self($parts[0], $parts[1]);
    }

    /** "<scheme>::<value>", the form used in SMP URLs. */
    public function uri(): string
    {
        return $this->scheme . '::' . $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->scheme === $other->scheme && $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->uri();
    }
}
