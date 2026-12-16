<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * The unit tests of the KoSIT XRechnung Schematron: complete documents with
 * XML Mutate processing instructions (https://projekte.kosit.org/kosit/xml-mutate)
 * in front of the element they change, e.g.
 *
 *     <?xmute mutator="remove" schematron-invalid="xrubl:BR-DE-15" id="…"?>
 *     <cbc:BuyerReference>…</cbc:BuyerReference>
 *
 * Each instruction becomes one document per value: the original with every
 * instruction removed and only this one mutation applied. The mutators:
 * - identity: the document as it is;
 * - remove: the next element, or its attribute "attribute", is removed;
 * - empty: its content, or the attribute's value, is emptied;
 * - code: its text, or the attribute, is set to each of "values" (split at
 *   "separator", a comma by default, and trimmed), one document per value;
 * - whitespace: spaces and line breaks are put around its text.
 *
 * "schematron-valid" and "schematron-invalid" name the rules the official
 * stylesheets must pass or fire, as "<set>:<rule>" (xrubl, xrcii, cenubl,
 * cencii), several separated by spaces or commas. They become the
 * document's expectations, which the report checks against the official side
 * only. The documents are compared like complete documents, on every rule.
 */
final class Mutations
{
    private const PI = 'xmute';

    private function __construct() {}

    /**
     * @return list<array{string, string, array<string, string>}> the name of each mutation (its id, or
     *                                                            the instruction's position), the document,
     *                                                            and rule => "success" | "fired"
     */
    public static function expand(string $bytes, string $what): array
    {
        $dom = self::load($bytes, $what);
        $count = self::instructions($dom)->length;
        $documents = [];
        for ($index = 0; $index < $count; ++$index) {
            $instruction = self::instructions($dom)->item($index);
            if (!$instruction instanceof \DOMProcessingInstruction) {
                continue;
            }
            $attributes = self::attributes($instruction->data);
            $expected = [];
            foreach (['schematron-valid' => 'success', 'schematron-invalid' => 'fired'] as $attribute => $outcome) {
                $rules = \preg_split('/[\s,]+/', $attributes[$attribute] ?? '', -1, \PREG_SPLIT_NO_EMPTY);
                foreach ($rules === false ? [] : $rules as $rule) {
                    $expected[\str_contains($rule, ':') ? \explode(':', $rule, 2)[1] : $rule] = $outcome;
                }
            }
            $name = $attributes['id'] ?? \sprintf('pi-%d', $index + 1);
            $mutator = $attributes['mutator'] ?? 'identity';
            $values = $mutator === 'code' ? self::values($attributes) : [''];
            foreach ($values as $position => $value) {
                $copy = self::load($bytes, $what);
                $target = self::instructions($copy)->item($index);
                if (!$target instanceof \DOMProcessingInstruction) {
                    throw new OracleException(\sprintf('%s: instruction %d is missing in the copy.', $what, $index + 1));
                }
                self::mutate($target, $mutator, $attributes['attribute'] ?? null, $value, $what);
                self::strip($copy);
                $suffix = \count($values) > 1 ? '.' . ($position + 1) : '';
                $documents[] = [$name . $suffix, (string) $copy->saveXML(), $expected];
            }
        }

        return $documents;
    }

    private static function load(string $bytes, string $what): \DOMDocument
    {
        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = true;
        if (\str_contains($bytes, '<!DOCTYPE') || !@$dom->loadXML($bytes, \LIBXML_NONET)) {
            throw new OracleException(\sprintf('%s is not a well-formed document.', $what));
        }

        return $dom;
    }

    /** @return \DOMNodeList<\DOMNameSpaceNode|\DOMNode> */
    private static function instructions(\DOMDocument $dom): \DOMNodeList
    {
        $nodes = (new \DOMXPath($dom))->query('//processing-instruction("' . self::PI . '")');
        if ($nodes === false) {
            throw new OracleException('Cannot search the processing instructions.');
        }

        return $nodes;
    }

    /** @return array<string, string> */
    private static function attributes(string $data): array
    {
        \preg_match_all('/([a-z][a-z-]*)\s*=\s*"([^"]*)"/', $data, $matches, \PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as [, $name, $value]) {
            $attributes[$name] = \html_entity_decode($value, \ENT_QUOTES | \ENT_XML1, 'UTF-8');
        }

        return $attributes;
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return list<string>
     */
    private static function values(array $attributes): array
    {
        $separator = ($attributes['separator'] ?? '') === '' ? ',' : $attributes['separator'];
        $values = [];
        foreach (\explode($separator, $attributes['values'] ?? '') as $value) {
            $values[] = \trim($value);
        }

        return $values;
    }

    private static function mutate(\DOMProcessingInstruction $instruction, string $mutator, ?string $attribute, string $value, string $what): void
    {
        if ($mutator === 'identity') {
            return;
        }
        $target = $instruction->nextSibling;
        while ($target !== null && !$target instanceof \DOMElement) {
            $target = $target->nextSibling;
        }
        if (!$target instanceof \DOMElement) {
            throw new OracleException(\sprintf('%s: a "%s" instruction is not followed by an element.', $what, $mutator));
        }
        if ($attribute !== null && $attribute !== '') {
            match ($mutator) {
                'remove' => $target->removeAttribute($attribute),
                'empty' => $target->setAttribute($attribute, ''),
                'code' => $target->setAttribute($attribute, $value),
                default => throw new OracleException(\sprintf('%s: mutator "%s" on an attribute is not supported.', $what, $mutator)),
            };

            return;
        }
        match ($mutator) {
            'remove' => $target->parentNode?->removeChild($target),
            'empty' => $target->textContent = '',
            'code' => $target->textContent = $value,
            'whitespace' => $target->textContent = "  \n " . $target->textContent . " \n  ",
            default => throw new OracleException(\sprintf('%s: unknown mutator "%s".', $what, $mutator)),
        };
    }

    private static function strip(\DOMDocument $dom): void
    {
        foreach (\iterator_to_array(self::instructions($dom)) as $node) {
            if ($node instanceof \DOMProcessingInstruction) {
                $node->parentNode?->removeChild($node);
            }
        }
    }
}
