<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Identifier;

/**
 * The Peppol participant identifier of a Danish business or public
 * authority, in one of the schemes used in Denmark:
 *
 * - 0184, the CVR number: 8 digits, the format of the Peppol code list
 *   (PEPPOL-COMMON-R042 also accepts "DK" + 8 digits inside an invoice;
 *   parse() reads both and keeps the 8 digits);
 * - 0088, a GLN / EAN location number (13 digits), the usual address of a
 *   public authority's receiving unit;
 * - 0198, an SE number, "DK" + 8 digits;
 * - 0096, a P number, 10 digits.
 */
final readonly class ParticipantId implements \Stringable
{
    /** The schemes accepted here, ICD => what it is. */
    public const SCHEMES = [
        Cvr::SCHEME => 'CVR number',
        Gln::SCHEME => 'GLN (EAN location number)',
        SeNumber::SCHEME => 'SE number',
        PNumber::SCHEME => 'P number',
    ];

    private function __construct(
        /** The ISO 6523 ICD: 0184, 0088, 0198 or 0096. */
        public string $scheme,
        /** The identifier as it goes into the participant identifier and the electronic address. */
        public string $value,
    ) {}

    /** "0184:" + the CVR number; null when it is not 8 digits (see Cvr for why the check digit is not required). */
    public static function fromCvr(string $cvr): ?self
    {
        $normalized = Cvr::normalize($cvr);

        return $normalized === null ? null : new self(Cvr::SCHEME, $normalized);
    }

    /** "0088:" + the GLN; null when it is not 13 digits with a valid GS1 check digit. */
    public static function fromGln(string $gln): ?self
    {
        $normalized = Gln::isValid($gln) ? Gln::normalize($gln) : null;

        return $normalized === null ? null : new self(Gln::SCHEME, $normalized);
    }

    /** "0198:DK" + the SE number; null when it is not 8 digits. */
    public static function fromSeNumber(string $se): ?self
    {
        $value = SeNumber::isValid($se) ? SeNumber::toSchemeValue($se) : null;

        return $value === null ? null : new self(SeNumber::SCHEME, $value);
    }

    /** "0096:" + the P number; null when it is not 10 digits. */
    public static function fromPNumber(string $pNumber): ?self
    {
        $normalized = PNumber::normalize($pNumber);

        return $normalized === null ? null : new self(PNumber::SCHEME, $normalized);
    }

    /**
     * Accepts "<scheme>:<value>" and the full "iso6523-actorid-upis::<scheme>:<value>"
     * for the four schemes above (the CVR number with or without "DK").
     * Null for any other scheme or a value that is not valid in its scheme.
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
            Cvr::SCHEME => self::fromCvr($parts[1]),
            Gln::SCHEME => self::fromGln($parts[1]),
            SeNumber::SCHEME => self::fromSeNumber($parts[1]),
            PNumber::SCHEME => self::fromPNumber($parts[1]),
            default => null,
        };
    }

    /**
     * Reads what parse() reads, or a bare CVR number ("12345674", "DK12345674")
     * or GLN (13 digits), and throws instead of returning null. For
     * configuration values, where a typo should stop the program.
     *
     * @throws InvalidValueException the value is none of those forms
     */
    public static function fromString(string $value): self
    {
        $participant = \str_contains($value, ':')
            ? self::parse($value)
            : (Gln::normalize($value) !== null ? self::fromGln($value) : self::fromCvr($value));
        if ($participant === null) {
            throw new InvalidValueException(\sprintf(
                '"%s" is not a Danish Peppol participant: expected "0184:<CVR>", "0088:<GLN>", "0198:DK<SE>", "0096:<P number>" '
                . '(optionally after "iso6523-actorid-upis::"), a CVR number or a GLN with a valid check digit.',
                self::clip($value),
            ));
        }

        return $participant;
    }

    /** The electronic address (BT-34 / BT-49) for this participant. */
    public function toIdentifier(): Identifier
    {
        return new Identifier($this->value, $this->scheme);
    }

    /** The CVR number, for a participant in scheme 0184; null otherwise. */
    public function cvr(): ?string
    {
        return $this->scheme === Cvr::SCHEME ? Cvr::normalize($this->value) : null;
    }

    public function __toString(): string
    {
        return $this->scheme . ':' . $this->value;
    }

    /** Keeps an unexpected, possibly long value out of a log line. */
    private static function clip(string $value): string
    {
        if (\strlen($value) <= 64) {
            return $value;
        }

        return (\preg_match('/^.{0,64}/su', $value, $match) === 1 ? $match[0] : \substr($value, 0, 64)) . '…';
    }
}
