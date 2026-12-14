<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/**
 * Seller (BG-4), buyer (BG-7) or payee (BG-10).
 *
 * Business-term numbers below are seller / buyer.
 */
final readonly class Party
{
    /** @param list<Identifier> $identifiers BT-29 / BT-46 */
    public function __construct(
        /** BT-27 / BT-44: the registered legal name. */
        public ?string $name = null,
        /** BT-28 / BT-45 */
        public ?string $tradingName = null,
        /** BT-34 / BT-49: the electronic address invoices are routed by. */
        public ?Identifier $endpoint = null,
        public array $identifiers = [],
        /** BT-30 / BT-47: legal registration identifier. */
        public ?Identifier $legalId = null,
        /** BT-31 / BT-48: VAT identifier, with its country prefix. */
        public ?string $vatId = null,
        /** BT-32: a tax registration that is not a VAT identifier. */
        public ?string $taxRegistrationId = null,
        /** BT-33 */
        public ?string $legalForm = null,
        public ?Address $address = null,
        public ?Contact $contact = null,
    ) {}

    /** The name to show a person: the legal name, else the trading name. */
    public function displayName(): ?string
    {
        return $this->name ?? $this->tradingName;
    }

    /** First identifier of the scheme among the legal id, the endpoint and BT-29 / BT-46. */
    public function identifierOfScheme(string $scheme): ?Identifier
    {
        foreach ([$this->legalId, $this->endpoint, ...$this->identifiers] as $identifier) {
            if ($identifier !== null && $identifier->hasScheme($scheme)) {
                return $identifier;
            }
        }

        return null;
    }
}
