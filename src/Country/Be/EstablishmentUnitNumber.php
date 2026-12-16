<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The number of an establishment unit (vestigingseenheidsnummer / numéro
 * d'unité d'établissement): the KBO / BCE number of a place where an
 * enterprise carries on its activity. Ten digits starting with 2 to 8, the
 * last two a modulo-97 check as in the enterprise number. Written
 * "2.123.456.791".
 *
 * It is not a Peppol participant scheme and not a VAT number. An invoice can
 * carry it as a party identifier without a scheme, or as free text; it says
 * nothing about the enterprise it belongs to.
 */
final readonly class EstablishmentUnitNumber implements \Stringable
{
    private function __construct(
        /** The ten digits, e.g. "2123456791". */
        public string $digits,
    ) {}

    /** Reads "2.123.456.791", "2123 456 791" or "2123456791"; null when the format or the check digits are wrong. */
    public static function parse(string $value): ?self
    {
        $compact = Mod97::compact($value);
        if (\preg_match('/^[2-8]\d{9}$/', $compact) !== 1 || Mod97::kboCheck(\substr($compact, 0, 8)) !== \substr($compact, 8)) {
            return null;
        }

        return new self($compact);
    }

    /**
     * Like parse(), but throws.
     *
     * @throws InvalidValueException
     */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Belgian establishment unit number: expected ten digits starting with 2 to 8 with valid modulo-97 check digits, e.g. "2.123.456.791".',
            Mod97::clip($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /** "2.123.456.791", the form the KBO / BCE publishes. */
    public function formatted(): string
    {
        return \sprintf('%s.%s.%s.%s', $this->digits[0], \substr($this->digits, 1, 3), \substr($this->digits, 4, 3), \substr($this->digits, 7, 3));
    }

    public function __toString(): string
    {
        return $this->digits;
    }
}
