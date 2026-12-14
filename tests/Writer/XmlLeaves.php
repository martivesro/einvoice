<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Xml\SafeXml;

/**
 * Every leaf element of a document as "path [attributes] value", sorted: two
 * documents with the same list carry the same data, whatever their
 * formatting, prefixes or the order of repeated siblings.
 *
 * Values are trimmed, as the reader trims them; base64 content loses its
 * whitespace, which xsd:base64Binary ignores.
 */
final class XmlLeaves
{
    private function __construct() {}

    /** @return list<string> */
    public static function of(string $xml): array
    {
        $root = SafeXml::load($xml)->documentElement;
        if ($root === null) {
            return [];
        }
        $leaves = [];
        self::collect($root, '', $leaves);
        \sort($leaves);

        return $leaves;
    }

    /** @param list<string> $leaves */
    private static function collect(\DOMElement $element, string $path, array &$leaves): void
    {
        $path .= '/' . $element->localName;
        $children = false;
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $children = true;
                self::collect($child, $path, $leaves);
            }
        }
        if ($children) {
            return;
        }
        $attributes = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $attributes[] = $attribute->name . '=' . $attribute->value;
        }
        \sort($attributes);
        $value = \trim($element->textContent);
        if ($element->localName === 'EmbeddedDocumentBinaryObject') {
            $value = \preg_replace('/\s+/', '', $value) ?? $value;
        }
        $leaves[] = \sprintf('%s [%s] %s', $path, \implode(' ', $attributes), $value);
    }
}
