<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Internal\Base32;

/**
 * A Peppol participant identifier: an ICD from the Peppol participant
 * identifier scheme code list and the value it issues, e.g. "0245:2020798351".
 *
 * The value is case-insensitive (Policy for use of Identifiers 4.4.0,
 * POLICY 2) and kept as given; equals() and the DNS name ignore its case.
 */
final readonly class ParticipantIdentifier implements \Stringable
{
    /** The only participant identifier scheme in Peppol (POLICY 5). */
    public const SCHEME = 'iso6523-actorid-upis';

    private function __construct(
        /** The numeric scheme code, e.g. "0245". */
        public string $icd,
        /** The identifier issued under that scheme, e.g. "2020798351". */
        public string $value,
    ) {}

    /**
     * Reads "0245:2020798351" or "iso6523-actorid-upis::0245:2020798351", or
     * takes a Slovak ParticipantId.
     *
     * The ICD must be in the Peppol code list (ParticipantSchemes) and not
     * removed; lenient: true accepts any four-digit code, for codes newer than
     * the list this library carries. The value must follow POLICY 1: 1 to 130
     * characters out of A-Z, a-z, 0-9, "-", ".", "_" and "~".
     *
     * @throws InvalidValueException
     */
    public static function from(self|ParticipantId|string $participant, bool $lenient = false): self
    {
        if ($participant instanceof self) {
            return $participant;
        }
        $text = \trim((string) $participant);
        $prefix = self::SCHEME . '::';
        if (\str_starts_with(\strtolower($text), $prefix)) {
            if (!\str_starts_with($text, $prefix)) {
                // The scheme is case-sensitive (POLICY 5).
                throw new InvalidValueException(\sprintf('"%s" is not a Peppol participant identifier: the scheme must be "%s".', self::clip($text), self::SCHEME));
            }
            $text = \substr($text, \strlen($prefix));
        }
        $parts = \explode(':', $text, 2);
        if (\count($parts) !== 2) {
            throw new InvalidValueException(\sprintf('"%s" is not a Peppol participant identifier: expected "<scheme code>:<value>", e.g. "0245:2020798351".', self::clip($text)));
        }

        return self::of($parts[0], $parts[1], $lenient);
    }

    /**
     * @throws InvalidValueException
     */
    public static function of(string $icd, string $value, bool $lenient = false): self
    {
        if (\preg_match('/^\d{4}$/', $icd) !== 1) {
            throw new InvalidValueException(\sprintf('"%s" is not a Peppol participant identifier scheme code: expected four digits.', self::clip($icd)));
        }
        $scheme = ParticipantSchemes::find($icd);
        if (!$lenient) {
            if ($scheme === null) {
                throw new InvalidValueException(\sprintf('"%s" is not in the Peppol participant identifier scheme code list %s.', $icd, ParticipantSchemes::VERSION));
            }
            if ($scheme->state === ParticipantSchemeState::Removed) {
                throw new InvalidValueException(\sprintf('The participant identifier scheme %s (%s) was removed from the Peppol code list and must not be used.', $icd, $scheme->schemeId));
            }
        }
        if (\preg_match('/^[A-Za-z0-9._~-]{1,130}$/D', $value) !== 1) {
            throw new InvalidValueException(\sprintf(
                '"%s" is not a valid Peppol participant identifier value: 1 to 130 characters out of A-Z, a-z, 0-9, "-", ".", "_" and "~" are allowed.',
                self::clip($value),
            ));
        }

        return new self($icd, $value);
    }

    /** The code list row of the scheme, or null for a code the bundled list does not know. */
    public function scheme(): ?ParticipantScheme
    {
        return ParticipantSchemes::find($this->icd);
    }

    /** "iso6523-actorid-upis::0245:2020798351", the form used in SMP URLs. */
    public function uri(): string
    {
        return self::SCHEME . '::' . $this;
    }

    /**
     * The DNS name under which the SML publishes the participant's SMP
     * (POLICY 7): Base32 of the SHA-256 of the lower-cased "icd:value",
     * without padding, then the scheme and the SML zone.
     */
    public function dnsName(string $smlZone): string
    {
        $hash = \hash('sha256', \strtolower((string) $this), true);

        return \rtrim(Base32::encode($hash), '=') . '.' . self::SCHEME . '.' . \rtrim($smlZone, '.');
    }

    /** Equal when the ICD matches and the value matches ignoring case (POLICY 2). */
    public function equals(self $other): bool
    {
        return $this->icd === $other->icd && \strtolower($this->value) === \strtolower($other->value);
    }

    public function __toString(): string
    {
        return $this->icd . ':' . $this->value;
    }

    private static function clip(string $value): string
    {
        return \strlen($value) <= 64 ? $value : \substr($value, 0, 64) . '...';
    }
}
