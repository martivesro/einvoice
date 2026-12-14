<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Typed access to decoded JSON, so a malformed manifest or result file fails
 * with a message instead of a type error somewhere later.
 */
final class Json
{
    private function __construct() {}

    /** @return array<mixed> */
    public static function readFile(string $path): array
    {
        $bytes = @\file_get_contents($path);
        if ($bytes === false) {
            throw new OracleException(\sprintf('Cannot read %s.', $path));
        }

        return self::decode($bytes, $path);
    }

    /** @return array<mixed> */
    public static function decode(string $json, string $what): array
    {
        try {
            $data = \json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new OracleException(\sprintf('%s is not valid JSON: %s', $what, $e->getMessage()), 0, $e);
        }
        if (!\is_array($data)) {
            throw new OracleException(\sprintf('%s must hold a JSON object.', $what));
        }

        return $data;
    }

    /** @param array<mixed> $data */
    public static function writeFile(string $path, array $data): void
    {
        $json = \json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        if (@\file_put_contents($path, $json . "\n") === false) {
            throw new OracleException(\sprintf('Cannot write %s.', $path));
        }
    }

    /** @param array<mixed> $data */
    public static function string(array $data, string $key, string $what): string
    {
        $value = $data[$key] ?? null;
        if (!\is_string($value)) {
            throw new OracleException(\sprintf('%s: "%s" must be a string.', $what, $key));
        }

        return $value;
    }

    /** @param array<mixed> $data */
    public static function optionalString(array $data, string $key, string $what): ?string
    {
        return ($data[$key] ?? null) === null ? null : self::string($data, $key, $what);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    public static function object(array $data, string $key, string $what): array
    {
        $value = $data[$key] ?? null;
        if (!\is_array($value)) {
            throw new OracleException(\sprintf('%s: "%s" must be an object or a list.', $what, $key));
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>
     */
    public static function strings(array $data, string $key, string $what): array
    {
        $result = [];
        foreach (self::object($data, $key, $what) as $value) {
            if (!\is_string($value)) {
                throw new OracleException(\sprintf('%s: "%s" must be a list of strings.', $what, $key));
            }
            $result[] = $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, string>
     */
    public static function stringMap(array $data, string $key, string $what): array
    {
        $result = [];
        foreach (self::object($data, $key, $what) as $name => $value) {
            if (!\is_string($value)) {
                throw new OracleException(\sprintf('%s: "%s" must map names to strings.', $what, $key));
            }
            $result[(string) $name] = $value;
        }

        return $result;
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, list<string>>
     */
    public static function stringListMap(array $data, string $key, string $what): array
    {
        $result = [];
        foreach (self::object($data, $key, $what) as $name => $value) {
            if (!\is_array($value)) {
                throw new OracleException(\sprintf('%s: "%s" must map names to lists of strings.', $what, $key));
            }
            $result[(string) $name] = self::strings([$key => $value], $key, $what);
        }

        return $result;
    }
}
