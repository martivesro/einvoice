<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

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

    public function __toString(): string
    {
        return Dic::SCHEME . ':' . $this->dic;
    }
}
