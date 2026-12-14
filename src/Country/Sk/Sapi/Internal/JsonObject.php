<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi\Internal;

use Martive\EInvoice\Country\Sk\Sapi\Exception\UnexpectedResponseException;

/**
 * Typed, lenient access to one decoded JSON object from a provider.
 *
 * Providers add fields and occasionally omit optional ones, so unknown keys
 * are ignored and a missing or wrongly typed optional field reads as null.
 * Only a field the client cannot work without throws.
 *
 * @internal
 */
final readonly class JsonObject
{
    /** @param array<mixed> $data */
    private function __construct(
        private array $data,
    ) {}

    /** @throws UnexpectedResponseException */
    public static function decode(string $json, string $context): self
    {
        try {
            $data = \json_decode($json, true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new UnexpectedResponseException(\sprintf('%s: the response is not valid JSON (%s).', $context, $e->getMessage()), 0, $e);
        }
        $object = self::fromValue($data);
        if ($object === null) {
            throw new UnexpectedResponseException(\sprintf('%s: the response is not a JSON object.', $context));
        }

        return $object;
    }

    public static function fromValue(mixed $value): ?self
    {
        // An empty array may be "{}" or "[]"; both read as an object without fields.
        return \is_array($value) && ($value === [] || !\array_is_list($value)) ? new self($value) : null;
    }

    public function string(string $key): ?string
    {
        $value = $this->data[$key] ?? null;

        return \is_string($value) ? $value : null;
    }

    /** @throws UnexpectedResponseException */
    public function requiredString(string $key, string $context): string
    {
        $value = $this->string($key);
        if ($value === null || $value === '') {
            throw new UnexpectedResponseException(\sprintf('%s: the response has no "%s".', $context, $key));
        }

        return $value;
    }

    public function int(string $key): ?int
    {
        $value = $this->data[$key] ?? null;
        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && \preg_match('/^\d{1,9}$/', $value) === 1 ? (int) $value : null;
    }

    public function bool(string $key): ?bool
    {
        $value = $this->data[$key] ?? null;

        return \is_bool($value) ? $value : null;
    }

    /** An ISO 8601 date-time; anything else reads as null. */
    public function dateTime(string $key): ?\DateTimeImmutable
    {
        $value = $this->string($key);
        if ($value === null || \preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}:?\d{2})$/i', $value) !== 1) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    public function object(string $key): ?self
    {
        return self::fromValue($this->data[$key] ?? null);
    }

    /**
     * Objects of an array field; entries that are not objects are skipped.
     *
     * @return list<self>
     */
    public function objects(string $key): array
    {
        $value = $this->data[$key] ?? null;
        if (!\is_array($value)) {
            return [];
        }
        $objects = [];
        foreach ($value as $item) {
            $object = self::fromValue($item);
            if ($object !== null) {
                $objects[] = $object;
            }
        }

        return $objects;
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->data);
    }
}
