<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

use Martive\EInvoice\Exception\UnsupportedPdfException;
use Martive\EInvoice\Reader\Pdf\PdfDict;
use Martive\EInvoice\Reader\Pdf\PdfName;
use Martive\EInvoice\Reader\Pdf\PdfRef;

/**
 * Writes PDF values (as PdfLexer reads them) back as PDF syntax.
 *
 * Strings are written as hex strings, so no byte needs escaping; names
 * escape every byte outside the regular characters with "#xx"; references
 * get generation 0, the only one FacturXWriter accepts in its input.
 *
 * @internal
 */
final class PdfSerializer
{
    private const MAX_DEPTH = 32;

    private function __construct() {}

    public static function value(mixed $value, int $depth = 0): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new UnsupportedPdfException('A PDF value is nested too deeply to be written again.');
        }

        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            \is_int($value) => (string) $value,
            \is_float($value) => self::real($value),
            \is_string($value) => '<' . \bin2hex($value) . '>',
            $value instanceof PdfName => self::name($value->value),
            $value instanceof PdfRef => $value->number . ' 0 R',
            $value instanceof PdfDict => self::dict($value->entries, $depth),
            \is_array($value) => '[' . \implode(' ', \array_map(static fn(mixed $item): string => self::value($item, $depth + 1), $value)) . ']',
            default => throw new UnsupportedPdfException('A PDF value of an unknown kind cannot be written again.'),
        };
    }

    /** @param array<array-key, mixed> $entries keys are names; PHP turns numeric ones into integers */
    public static function dict(array $entries, int $depth = 0): string
    {
        $out = '<<';
        foreach ($entries as $key => $item) {
            $out .= ' ' . self::name((string) $key) . ' ' . self::value($item, $depth + 1);
        }

        return $out . ' >>';
    }

    public static function name(string $name): string
    {
        $out = '/';
        $length = \strlen($name);
        for ($i = 0; $i < $length; ++$i) {
            $byte = \ord($name[$i]);
            $regular = $byte > 0x20 && $byte < 0x7F && !\str_contains('()<>[]{}/%#', $name[$i]);
            $out .= $regular ? $name[$i] : \sprintf('#%02X', $byte);
        }

        return $out;
    }

    /** A PDF literal string for text in PDFDocEncoding's ASCII range, as used for file names. */
    public static function literal(string $text): string
    {
        return '(' . \strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r', "\n" => '\\n']) . ')';
    }

    /** A real number without exponent: PDF has no exponent syntax. */
    private static function real(float $value): string
    {
        if (!\is_finite($value)) {
            throw new UnsupportedPdfException('A PDF number is not finite.');
        }
        $text = \rtrim(\rtrim(\sprintf('%.10F', $value), '0'), '.');

        return $text === '-0' || $text === '' ? '0' : $text;
    }
}
