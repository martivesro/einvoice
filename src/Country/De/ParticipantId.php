<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Identifier;

/**
 * A Peppol participant identifier in one of the German schemes (Peppol code
 * lists 9.8, November 2026):
 *
 * - 0204 Leitweg-ID: public buyers, the address of XRechnung to the public
 *   sector;
 * - 9930 DE:VAT: the USt-IdNr.;
 * - 0246 DE:GEBA, German Electronic Business Address: the
 *   Wirtschafts-Identifikationsnummer (W-IdNr., "DE" and nine digits, which
 *   for a VAT payer equals its USt-IdNr.) with an optional five-digit
 *   distinguishing number and an optional suffix of up to eight letters or
 *   digits after a dot.
 *
 * The value is checked: Leitweg-ID and USt-IdNr. with their check digits,
 * the W-IdNr. with the USt-IdNr. check digit and Peppol's pattern.
 */
final readonly class ParticipantId implements \Stringable
{
    /** ISO 6523 ICD of the German Electronic Business Address. */
    public const GEBA = '0246';

    private function __construct(
        public string $scheme,
        public string $value,
    ) {}

    public static function fromLeitwegId(LeitwegId|string $leitwegId): ?self
    {
        $parsed = $leitwegId instanceof LeitwegId ? $leitwegId : LeitwegId::parse($leitwegId);

        return $parsed === null ? null : new self(LeitwegId::SCHEME, $parsed->value);
    }

    public static function fromUstIdNr(UstIdNr|string $vatId): ?self
    {
        $parsed = $vatId instanceof UstIdNr ? $vatId : UstIdNr::parse($vatId);

        return $parsed === null ? null : new self(UstIdNr::SCHEME, $parsed->value);
    }

    /**
     * Accepts "0204:991-33333TEST-33", "9930:DE123456788", "0246:DE123456788-00001"
     * and the full form with "iso6523-actorid-upis::" in front. Null for another
     * scheme or a value that does not pass the scheme's check.
     */
    public static function parse(string $value): ?self
    {
        $value = \trim($value);
        $marker = \strrpos($value, '::');
        if ($marker !== false) {
            $value = \substr($value, $marker + 2);
        }
        $parts = \explode(':', $value, 2);
        if (\count($parts) !== 2) {
            return null;
        }

        return match ($parts[0]) {
            LeitwegId::SCHEME => self::fromLeitwegId($parts[1]),
            UstIdNr::SCHEME => self::fromUstIdNr($parts[1]),
            self::GEBA => self::geba($parts[1]),
            default => null,
        };
    }

    /** @throws InvalidValueException the value is not a German participant identifier, or its value fails the scheme's check */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a German Peppol participant: expected "0204:<Leitweg-ID>", "9930:<USt-IdNr.>" or "0246:<W-IdNr.>", optionally after "iso6523-actorid-upis::", with a valid value.',
            Clip::of($value),
        ));
    }

    /** The electronic address (BT-34 / BT-49) for an invoice party. */
    public function toIdentifier(): Identifier
    {
        return new Identifier($this->value, $this->scheme);
    }

    public function __toString(): string
    {
        return $this->scheme . ':' . $this->value;
    }

    private static function geba(string $value): ?self
    {
        $value = \strtoupper(\trim($value));
        if (\preg_match('/^(DE[0-9]{9})(-[0-9]{5})?(\.[0-9A-Z]{1,8})?$/', $value, $m) !== 1 || UstIdNr::parse($m[1]) === null) {
            return null;
        }

        return new self(self::GEBA, $value);
    }
}
