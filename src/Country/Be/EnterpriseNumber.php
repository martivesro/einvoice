<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The Belgian enterprise number (ondernemingsnummer / numéro d'entreprise /
 * Unternehmensnummer): ten digits issued by the Crossroads Bank for
 * Enterprises (KBO / BCE), starting with 0 or 1, the last two a modulo-97
 * check. Written "0123.456.749".
 *
 * Its Peppol scheme is 0208 (BE:EN); with "BE" in front it is the company's
 * VAT number (VatNumber).
 */
final readonly class EnterpriseNumber implements \Stringable
{
    /** ISO 6523 ICD of the enterprise number, in Peppol identifiers and in BT-29 / BT-30 / BT-46 / BT-47. */
    public const SCHEME = '0208';

    private function __construct(
        /** The ten digits, e.g. "0123456749". */
        public string $digits,
    ) {}

    /**
     * Reads "0123.456.749", "0123 456 749", "0123456749" or the older
     * nine-digit form "123.456.749" (a leading 0 is added). A "BE" in front,
     * as in the VAT number, is accepted too. Null when the format or the
     * check digits are wrong.
     */
    public static function parse(string $value): ?self
    {
        $compact = \strtoupper(Mod97::compact($value));
        if (\str_starts_with($compact, 'BE')) {
            $compact = \substr($compact, 2);
        }
        if (\preg_match('/^\d{9}$/', $compact) === 1) {
            $compact = '0' . $compact;
        }
        if (\preg_match('/^[01]\d{9}$/', $compact) !== 1 || Mod97::kboCheck(\substr($compact, 0, 8)) !== \substr($compact, 8)) {
            return null;
        }

        return new self($compact);
    }

    /**
     * Like parse(), but throws: for configuration values, where a typo should
     * stop the program with a clear message.
     *
     * @throws InvalidValueException
     */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Belgian enterprise number: expected ten digits starting with 0 or 1 with valid modulo-97 check digits, e.g. "0123.456.749".',
            Mod97::clip($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * The valid enterprise number that starts with these eight digits: the
     * check digits are computed. For test data and for numbers read without
     * their check digits.
     *
     * @throws InvalidValueException the value is not eight digits starting with 0 or 1
     */
    public static function withCheckDigits(string $eightDigits): self
    {
        if (\preg_match('/^[01]\d{7}$/', $eightDigits) !== 1) {
            throw new InvalidValueException(\sprintf('"%s" is not the start of a Belgian enterprise number: expected eight digits starting with 0 or 1.', Mod97::clip($eightDigits)));
        }

        return new self($eightDigits . Mod97::kboCheck($eightDigits));
    }

    /** "0123.456.749", the form the KBO / BCE publishes. */
    public function formatted(): string
    {
        return \sprintf('%s.%s.%s', \substr($this->digits, 0, 4), \substr($this->digits, 4, 3), \substr($this->digits, 7, 3));
    }

    /** The VAT number with the same digits, "BE0123456749". Whether the company is registered for VAT is not known here. */
    public function vatNumber(): VatNumber
    {
        return VatNumber::fromEnterpriseNumber($this);
    }

    /** The Peppol participant identifier "0208:0123456749". */
    public function participantId(): ParticipantId
    {
        return ParticipantId::fromEnterpriseNumber($this);
    }

    public function equals(self $other): bool
    {
        return $this->digits === $other->digits;
    }

    public function __toString(): string
    {
        return $this->digits;
    }
}
