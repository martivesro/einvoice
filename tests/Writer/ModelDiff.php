<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Attachment;

/**
 * Strict, recursive comparison of two model graphs, listing every difference
 * by path, e.g. "$->lines[1]->netAmount: 10.50 (scale 2) != 10.5 (scale 1)".
 *
 * Stricter than PHPUnit's assertEquals() where a writer can go wrong:
 * amounts must be numerically equal AND have the same scale, because the
 * writer claims to write them exactly as held; dates must be the same instant
 * in the same timezone; lists must have the same length and order; every
 * property is compared, private ones included.
 *
 * One deliberate exception: the base64 text of an embedded attachment is
 * compared without whitespace. xsd:base64Binary ignores whitespace, senders
 * wrap lines at different widths, and the decoded bytes are the same.
 */
final class ModelDiff
{
    private function __construct() {}

    /** @return list<string> */
    public static function between(mixed $expected, mixed $actual, string $path = '$'): array
    {
        if ($expected instanceof BigDecimal || $actual instanceof BigDecimal) {
            return self::decimals($expected, $actual, $path);
        }
        if ($expected instanceof \DateTimeInterface || $actual instanceof \DateTimeInterface) {
            return self::dates($expected, $actual, $path);
        }
        if (\is_array($expected) && \is_array($actual)) {
            return self::arrays($expected, $actual, $path);
        }
        if (\is_object($expected) && \is_object($actual)) {
            return self::objects($expected, $actual, $path);
        }

        return $expected === $actual ? [] : [\sprintf('%s: %s != %s', $path, self::show($expected), self::show($actual))];
    }

    /** @return list<string> */
    private static function decimals(mixed $expected, mixed $actual, string $path): array
    {
        if (!$expected instanceof BigDecimal || !$actual instanceof BigDecimal) {
            return [\sprintf('%s: %s != %s', $path, self::show($expected), self::show($actual))];
        }
        if ($expected->isEqualTo($actual) && $expected->getScale() === $actual->getScale()) {
            return [];
        }

        return [\sprintf(
            '%s: %s (scale %d) != %s (scale %d)',
            $path,
            $expected,
            $expected->getScale(),
            $actual,
            $actual->getScale(),
        )];
    }

    /** @return list<string> */
    private static function dates(mixed $expected, mixed $actual, string $path): array
    {
        $format = static fn(mixed $date): string => $date instanceof \DateTimeInterface
            ? $date->format('Y-m-d H:i:s.u e')
            : self::show($date);

        return $format($expected) === $format($actual) ? [] : [\sprintf('%s: %s != %s', $path, $format($expected), $format($actual))];
    }

    /**
     * @param array<mixed> $expected
     * @param array<mixed> $actual
     *
     * @return list<string>
     */
    private static function arrays(array $expected, array $actual, string $path): array
    {
        if (\array_keys($expected) !== \array_keys($actual)) {
            return [\sprintf('%s: keys [%s] != [%s]', $path, \implode(', ', \array_keys($expected)), \implode(', ', \array_keys($actual)))];
        }
        $differences = [];
        foreach ($expected as $key => $value) {
            \array_push($differences, ...self::between($value, $actual[$key], \sprintf('%s[%s]', $path, $key)));
        }

        return $differences;
    }

    /** @return list<string> */
    private static function objects(object $expected, object $actual, string $path): array
    {
        if ($expected::class !== $actual::class) {
            return [\sprintf('%s: %s != %s', $path, $expected::class, $actual::class)];
        }
        $differences = [];
        foreach ((new \ReflectionClass($expected))->getProperties() as $property) {
            if ($property->isStatic()) {
                continue;
            }
            $name = $property->getName();
            $left = $property->getValue($expected);
            $right = $property->getValue($actual);
            if ($expected instanceof Attachment && $actual instanceof Attachment && $name === 'base64') {
                $left = $expected->encodedContent();
                $right = $actual->encodedContent();
            }
            \array_push($differences, ...self::between($left, $right, $path . '->' . $name));
        }

        return $differences;
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            \is_bool($value) => $value ? 'true' : 'false',
            \is_string($value) => '"' . $value . '"',
            \is_int($value), \is_float($value) => (string) $value,
            \is_object($value) => $value::class,
            default => \get_debug_type($value),
        };
    }
}
