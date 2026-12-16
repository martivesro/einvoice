<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * USt-IdNr. (Umsatzsteuer-Identifikationsnummer): the German VAT identifier,
 * "DE" and nine digits, the last a check digit (ISO 7064 MOD 11,10, as the
 * Federal Central Tax Office computes it).
 *
 * It goes into the VAT identifier (BT-31 / BT-48). As a Peppol participant
 * identifier it is scheme 9930.
 */
final readonly class UstIdNr implements \Stringable
{
    /** ISO 6523 ICD / EAS code of the German VAT number in Peppol identifiers. */
    public const SCHEME = '9930';

    private function __construct(
        /** Upper case, without spaces: "DE123456788". */
        public string $value,
    ) {}

    /** "DE" and nine digits with a valid check digit; spaces, dots and a lower-case prefix are accepted. Null otherwise. */
    public static function parse(string $value): ?self
    {
        $compact = \strtoupper(\preg_replace('/[\s.\-\/]+/', '', $value) ?? '');
        if (\preg_match('/^DE[1-9]\d{8}$/', $compact) !== 1) {
            return null;
        }

        return self::checkDigit(\substr($compact, 2, 8)) === (int) $compact[10] ? new self($compact) : null;
    }

    /** @throws InvalidValueException the value is not a German VAT identifier with a valid check digit */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a German VAT identifier (USt-IdNr.): expected "DE" and nine digits with a valid check digit.',
            Clip::of($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /** The nine digits without the prefix. */
    public function digits(): string
    {
        return \substr($this->value, 2);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** ISO 7064 MOD 11,10 over the first eight digits. */
    private static function checkDigit(string $digits): int
    {
        $product = 10;
        foreach (\str_split($digits) as $digit) {
            $sum = ((int) $digit + $product) % 10;
            if ($sum === 0) {
                $sum = 10;
            }
            $product = (2 * $sum) % 11;
        }
        $check = 11 - $product;

        return $check === 10 ? 0 : $check;
    }
}
