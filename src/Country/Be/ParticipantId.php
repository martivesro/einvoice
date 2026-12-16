<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The Peppol participant identifier of a Belgian company.
 *
 * - "0208:<enterprise number>" (BE:EN), ten digits without dots: the
 *   identifier every Belgian company is registered and looked up under;
 * - "9925:<VAT number>" (BE:VAT), "BE" and the same ten digits: an older,
 *   additional registration some companies still have.
 *
 * Both carry the same enterprise number, so one converts into the other
 * (forScheme()). Whether a company is registered under either is a question
 * for the SML (BelgianLookup), not for this class.
 */
final readonly class ParticipantId implements \Stringable
{
    /** BE:EN, the enterprise number. */
    public const SCHEME_ENTERPRISE_NUMBER = EnterpriseNumber::SCHEME;

    /** BE:VAT, the VAT number. */
    public const SCHEME_VAT = '9925';

    private function __construct(
        public string $scheme,
        public EnterpriseNumber $enterpriseNumber,
    ) {}

    /** "0208:<ten digits>". */
    public static function fromEnterpriseNumber(EnterpriseNumber $number): self
    {
        return new self(self::SCHEME_ENTERPRISE_NUMBER, $number);
    }

    /** "9925:BE<ten digits>". */
    public static function fromVatNumber(VatNumber $number): self
    {
        return new self(self::SCHEME_VAT, $number->enterpriseNumber);
    }

    /**
     * Reads "0208:0123456749", "9925:BE0123456749" (the value in any case) and
     * the full forms with "iso6523-actorid-upis::" in front. Null for another
     * scheme or a number with wrong check digits.
     */
    public static function parse(string $value): ?self
    {
        $value = \trim($value);
        $marker = \strrpos($value, '::');
        if ($marker !== false) {
            if (\substr($value, 0, $marker) !== 'iso6523-actorid-upis') {
                return null;
            }
            $value = \substr($value, $marker + 2);
        }
        $parts = \explode(':', $value, 2);
        if (\count($parts) !== 2) {
            return null;
        }
        [$scheme, $id] = $parts;
        if ($scheme === self::SCHEME_ENTERPRISE_NUMBER) {
            $number = \preg_match('/^\d{10}$/', $id) === 1 ? EnterpriseNumber::parse($id) : null;

            return $number === null ? null : self::fromEnterpriseNumber($number);
        }
        if ($scheme === self::SCHEME_VAT) {
            $number = \preg_match('/^BE\d{10}$/i', $id) === 1 ? VatNumber::parse($id) : null;

            return $number === null ? null : self::fromVatNumber($number);
        }

        return null;
    }

    /**
     * Reads what parse() reads, or a bare enterprise number ("0123.456.749")
     * or VAT number ("BE0123456749"), which become their own scheme, and
     * throws instead of returning null.
     *
     * @throws InvalidValueException
     */
    public static function fromString(string $value): self
    {
        $participant = \str_contains($value, ':') ? self::parse($value) : self::fromNumber($value);

        return $participant ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Belgian Peppol participant: expected "0208:<enterprise number>", "9925:BE<enterprise number>", the same with "iso6523-actorid-upis::" in front, or an enterprise or VAT number.',
            Mod97::clip($value),
        ));
    }

    /** The same company under the other scheme (or this one). */
    public function forScheme(string $scheme): self
    {
        return match ($scheme) {
            self::SCHEME_ENTERPRISE_NUMBER, self::SCHEME_VAT => new self($scheme, $this->enterpriseNumber),
            default => throw new InvalidValueException(\sprintf('"%s" is not a Belgian Peppol participant identifier scheme: expected 0208 or 9925.', Mod97::clip($scheme))),
        };
    }

    /** The value after the scheme: ten digits for 0208, "BE" and ten digits for 9925. */
    public function value(): string
    {
        return $this->scheme === self::SCHEME_VAT ? 'BE' . $this->enterpriseNumber->digits : $this->enterpriseNumber->digits;
    }

    /** "iso6523-actorid-upis::0208:0123456749". */
    public function uri(): string
    {
        return 'iso6523-actorid-upis::' . $this;
    }

    public function __toString(): string
    {
        return $this->scheme . ':' . $this->value();
    }

    private static function fromNumber(string $value): ?self
    {
        $vat = VatNumber::parse($value);
        if ($vat !== null) {
            return self::fromVatNumber($vat);
        }
        $number = EnterpriseNumber::parse($value);

        return $number === null ? null : self::fromEnterpriseNumber($number);
    }
}
