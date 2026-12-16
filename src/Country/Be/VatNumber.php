<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The Belgian VAT number (btw-identificatienummer / numéro de TVA): "BE"
 * followed by the ten digits of the enterprise number, e.g. "BE0123456749".
 *
 * This is the form for the VAT identifier (BT-31 / BT-48), and the form
 * PEPPOL-COMMON-R062 checks. Only a VAT-registered company has one; the same
 * digits without "BE" are its enterprise number.
 */
final readonly class VatNumber implements \Stringable
{
    private function __construct(
        public EnterpriseNumber $enterpriseNumber,
    ) {}

    /**
     * Reads "BE0123456749", "BE 0123.456.749", "be0123456749" or the older
     * nine-digit form "BE123456749" (a leading 0 is added). The "BE" is
     * required; null when it is missing or the number is not valid.
     */
    public static function parse(string $value): ?self
    {
        $compact = \strtoupper(Mod97::compact($value));
        if (!\str_starts_with($compact, 'BE')) {
            return null;
        }
        $number = EnterpriseNumber::parse(\substr($compact, 2));

        return $number === null ? null : new self($number);
    }

    /**
     * Like parse(), but throws.
     *
     * @throws InvalidValueException
     */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Belgian VAT number: expected "BE" and a valid ten-digit enterprise number, e.g. "BE0123456749".',
            Mod97::clip($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    public static function fromEnterpriseNumber(EnterpriseNumber $number): self
    {
        return new self($number);
    }

    /** "BE 0123.456.749", the form often printed on invoices; the identifier itself is __toString(). */
    public function formatted(): string
    {
        return 'BE ' . $this->enterpriseNumber->formatted();
    }

    public function __toString(): string
    {
        return 'BE' . $this->enterpriseNumber->digits;
    }
}
