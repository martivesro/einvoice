<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * Leitweg-ID: the routing identifier of a German public buyer, which an
 * XRechnung to that buyer carries as the buyer reference (BT-10) and, in
 * Peppol, as the buyer's electronic address (BT-49) in scheme 0204.
 *
 * Format (KoSIT, "Formatspezifikation Leitweg-ID" 2.0.2): a coarse address of
 * 2 to 12 digits, an optional fine address of up to 30 letters and digits,
 * and two check digits, joined by hyphens: "04011000-1234512345-06",
 * "991-33333TEST-33". The check digits are ISO/IEC 7064 MOD 97-10 over the
 * other characters without hyphens, letters counting A = 10 to Z = 35, as in
 * an IBAN: the whole number is 1 modulo 97.
 *
 * The check proves the identifier was not mistyped, not that a buyer uses
 * it: only the buyer (or its address directory) can say that.
 */
final readonly class LeitwegId implements \Stringable
{
    /** ISO 6523 ICD of the Leitweg-ID in Peppol identifiers. */
    public const SCHEME = '0204';

    private function __construct(
        /** As written, trimmed, letters upper-cased: "991-33333TEST-33". */
        public string $value,
        /** The coarse address (Grobadressierung), 2 to 12 digits. */
        public string $coarse,
        /** The fine address (Feinadressierung), or null when the identifier has none. */
        public ?string $fine,
        /** The two check digits. */
        public string $checkDigits,
    ) {}

    /** The identifier when its format and check digits are right, else null. */
    public static function parse(string $value): ?self
    {
        $value = \strtoupper(\trim($value));
        if (\preg_match('/^(\d{2,12})(?:-([A-Z0-9]{1,30}))?-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }
        $fine = $m[2] === '' ? null : $m[2];
        if (self::mod97($m[1] . ($fine ?? '') . $m[3]) !== 1) {
            return null;
        }

        return new self($value, $m[1], $fine, $m[3]);
    }

    /** @throws InvalidValueException the value is not a Leitweg-ID or its check digits are wrong */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Leitweg-ID: expected 2 to 12 digits, an optional fine address of up to 30 letters and digits, and two check digits, joined by hyphens, with valid check digits.',
            Clip::of($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * A complete Leitweg-ID from its coarse and fine address, with the check
     * digits computed. Null when the parts do not have the format.
     */
    public static function withCheckDigits(string $coarse, ?string $fine = null): ?self
    {
        $coarse = \trim($coarse);
        $fine = $fine === null || \trim($fine) === '' ? null : \strtoupper(\trim($fine));
        if (\preg_match('/^\d{2,12}$/', $coarse) !== 1 || ($fine !== null && \preg_match('/^[A-Z0-9]{1,30}$/', $fine) !== 1)) {
            return null;
        }
        $check = \sprintf('%02d', 98 - self::mod97($coarse . ($fine ?? '') . '00'));

        return self::parse($coarse . ($fine === null ? '' : '-' . $fine) . '-' . $check);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** The remainder modulo 97 of the characters as a number, letters as A = 10 to Z = 35. */
    private static function mod97(string $characters): int
    {
        $remainder = 0;
        foreach (\str_split($characters) as $character) {
            $digits = \ctype_digit($character) ? $character : (string) (\ord($character) - 55);
            foreach (\str_split($digits) as $digit) {
                $remainder = ($remainder * 10 + (int) $digit) % 97;
            }
        }

        return $remainder;
    }
}
