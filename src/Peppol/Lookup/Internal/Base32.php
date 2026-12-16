<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Internal;

/**
 * Base32 encoding of RFC 4648 (upper-case alphabet, with "=" padding).
 *
 * @internal
 */
final class Base32
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private function __construct() {}

    public static function encode(string $bytes): string
    {
        $out = '';
        $buffer = 0;
        $bits = 0;
        $length = \strlen($bytes);
        for ($i = 0; $i < $length; ++$i) {
            $buffer = ($buffer << 8) | \ord($bytes[$i]);
            $bits += 8;
            while ($bits >= 5) {
                $bits -= 5;
                $out .= self::ALPHABET[($buffer >> $bits) & 31];
            }
            $buffer &= (1 << $bits) - 1;
        }
        if ($bits > 0) {
            $out .= self::ALPHABET[($buffer << (5 - $bits)) & 31];
        }
        $padding = (8 - \strlen($out) % 8) % 8;

        return $out . \str_repeat('=', $padding);
    }
}
