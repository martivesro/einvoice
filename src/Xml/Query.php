<?php

declare(strict_types=1);

namespace Martive\EInvoice\Xml;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Martive\EInvoice\Exception\InvalidValueException;

/**
 * Typed XPath 1.0 lookups relative to a context node.
 *
 * A missing element and an element with only whitespace both read as null:
 * the readers never invent a value, and never hand back an empty string.
 */
final readonly class Query
{
    private \DOMXPath $xpath;

    /** @param array<string, string> $namespaces prefix => namespace URI */
    public function __construct(\DOMDocument $document, array $namespaces)
    {
        $this->xpath = new \DOMXPath($document);
        foreach ($namespaces as $prefix => $uri) {
            $this->xpath->registerNamespace($prefix, $uri);
        }
    }

    /** @return list<\DOMElement> */
    public function elements(\DOMNode $context, string $path): array
    {
        $nodes = $this->xpath->query($path, $context);
        if ($nodes === false) {
            throw new \LogicException(\sprintf('Invalid XPath expression "%s".', $path));
        }

        $elements = [];
        foreach ($nodes as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    public function element(\DOMNode $context, string $path): ?\DOMElement
    {
        return $this->elements($context, $path)[0] ?? null;
    }

    public function string(\DOMNode $context, string $path): ?string
    {
        $element = $this->element($context, $path);
        if ($element === null) {
            return null;
        }
        $value = \trim($element->textContent);

        return $value === '' ? null : $value;
    }

    /**
     * Like string(), but a line break after the last text is kept, as one "\n".
     * For free text whose line structure is data: the Skonto lines of
     * XRechnung's payment terms (BT-20) must each end with a line break.
     */
    public function lines(\DOMNode $context, string $path): ?string
    {
        $element = $this->element($context, $path);
        if ($element === null) {
            return null;
        }
        $text = $element->textContent;
        $value = \trim($text);
        if ($value === '') {
            return null;
        }

        return \str_contains(\substr($text, \strlen(\rtrim($text))), "\n") ? $value . "\n" : $value;
    }

    /** @return list<string> every non-empty value, in document order */
    public function strings(\DOMNode $context, string $path): array
    {
        $values = [];
        foreach ($this->elements($context, $path) as $element) {
            $value = \trim($element->textContent);
            if ($value !== '') {
                $values[] = $value;
            }
        }

        return $values;
    }

    public function attribute(\DOMNode $context, string $path, string $attribute): ?string
    {
        $element = $this->element($context, $path);
        if ($element === null || !$element->hasAttribute($attribute)) {
            return null;
        }
        $value = \trim($element->getAttribute($attribute));

        return $value === '' ? null : $value;
    }

    /** @throws InvalidValueException */
    public function decimal(\DOMNode $context, string $path): ?BigDecimal
    {
        $value = $this->string($context, $path);
        if ($value === null) {
            return null;
        }

        try {
            return BigDecimal::of($value);
        } catch (MathException) {
            throw new InvalidValueException(\sprintf('"%s" in %s is not a decimal number.', $value, $path));
        }
    }

    /**
     * An xsd:date, with or without a timezone suffix. Only the calendar date
     * is kept: an invoice date is a day, not an instant.
     *
     * @throws InvalidValueException
     */
    public function date(\DOMNode $context, string $path): ?\DateTimeImmutable
    {
        $value = $this->string($context, $path);
        if ($value === null) {
            return null;
        }
        if (
            \preg_match('/^(\d{4})-(\d{2})-(\d{2})(Z|[+-]\d{2}:\d{2})?$/', $value, $m) !== 1
            || !\checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        ) {
            throw new InvalidValueException(\sprintf('"%s" in %s is not a date.', $value, $path));
        }

        return new \DateTimeImmutable(\sprintf('%s-%s-%s 00:00:00', $m[1], $m[2], $m[3]), new \DateTimeZone('UTC'));
    }

    public function bool(\DOMNode $context, string $path): ?bool
    {
        return match ($this->string($context, $path)) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };
    }
}
