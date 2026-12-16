<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

/**
 * Keeps an unexpected, possibly long value out of an exception message.
 *
 * @internal
 */
final class Clip
{
    private function __construct() {}

    public static function of(string $value): string
    {
        if (\strlen($value) <= 64) {
            return $value;
        }

        return (\preg_match('/^.{0,64}/su', $value, $match) === 1 ? $match[0] : \substr($value, 0, 64)) . '…';
    }
}
