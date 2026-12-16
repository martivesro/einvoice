<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The Peppol participant identifier of a Slovak company: "0245:<DIČ>".
 *
 * Slovakia routes by DIČ only. An identifier in another scheme (such as
 * 9950, the IČ DPH) may appear inside an invoice, but is not an address.
 */
final readonly class ParticipantId implements \Stringable
{
    private function __construct(
        public string $dic,
    ) {}

    public static function fromDic(string $dic): ?self
    {
        $normalized = Dic::normalize($dic);

        return $normalized === null ? null : new self($normalized);
    }

    /** Accepts "0245:2020123456" and the full "iso6523-actorid-upis::0245:2020123456". */
    public static function parse(string $value): ?self
    {
        $value = \trim($value);
        $marker = \strrpos($value, '::');
        if ($marker !== false) {
            $value = \substr($value, $marker + 2);
        }
        $parts = \explode(':', $value, 2);
        if (\count($parts) !== 2 || $parts[0] !== Dic::SCHEME) {
            return null;
        }

        return self::fromDic($parts[1]);
    }

    /**
     * Reads "0245:<DIČ>", the full "iso6523-actorid-upis::0245:<DIČ>" or a
     * bare DIČ, and throws instead of returning null. For configuration
     * values, where a typo should stop the program with a clear message.
     *
     * @throws InvalidValueException the value is none of those forms, or another scheme
     */
    public static function fromString(string $value): self
    {
        $participant = \str_contains($value, ':') ? self::parse($value) : self::fromDic($value);
        if ($participant === null) {
            throw new InvalidValueException(\sprintf(
                '"%s" is not a Slovak Peppol participant: expected "0245:<DIČ>", "iso6523-actorid-upis::0245:<DIČ>" or a 10-digit DIČ.',
                self::clip($value),
            ));
        }

        return $participant;
    }

    public function __toString(): string
    {
        return Dic::SCHEME . ':' . $this->dic;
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
