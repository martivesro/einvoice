<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Model\Party;

/**
 * The three numbers a Slovak company is known by, as found on an invoice party.
 *
 * Each one is null when the party does not carry it in a recognisable form;
 * nothing is checked beyond the format. Use Ico / IcDph ::isValid() for checksums.
 */
final readonly class TaxIds
{
    public function __construct(
        public ?string $ico = null,
        public ?string $dic = null,
        public ?string $icDph = null,
    ) {}

    public static function fromParty(Party $party): self
    {
        $icDph = $party->vatId === null ? null : IcDph::normalize($party->vatId);

        return new self(self::ico($party), self::dic($party, $icDph), $icDph);
    }

    public function isEmpty(): bool
    {
        return $this->ico === null && $this->dic === null && $this->icDph === null;
    }

    /** True when the two sets share at least one identifier: the same company. */
    public function matches(self $other): bool
    {
        return ($this->ico !== null && $this->ico === $other->ico)
            || ($this->dic !== null && $this->dic === $other->dic)
            || ($this->icDph !== null && $this->icDph === $other->icDph);
    }

    private static function ico(Party $party): ?string
    {
        $scoped = $party->identifierOfScheme(Ico::SCHEME);
        if ($scoped !== null) {
            return Ico::normalize($scoped->value);
        }
        // Without a scheme, only the legal registration id is trusted to be an IČO.
        if ($party->legalId !== null && $party->legalId->scheme === null) {
            return \preg_match('/^\d{8}$/', $party->legalId->value) === 1 ? $party->legalId->value : null;
        }

        return null;
    }

    private static function dic(Party $party, ?string $icDph): ?string
    {
        $scoped = $party->identifierOfScheme(Dic::SCHEME);
        if ($scoped !== null && Dic::normalize($scoped->value) !== null) {
            return Dic::normalize($scoped->value);
        }
        if ($party->taxRegistrationId !== null && Dic::normalize($party->taxRegistrationId) !== null) {
            return Dic::normalize($party->taxRegistrationId);
        }

        return $icDph === null ? null : IcDph::toDic($icDph);
    }
}
