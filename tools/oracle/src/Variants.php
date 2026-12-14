<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/**
 * Our own test documents: small edits to one of our own sample invoices,
 * listed in a PHP file (tools/oracle/corpus/variants.php). They reach rules
 * and boundaries the official test files never fire, such as BR-DEC, BR-B or
 * the one-unit VAT tolerance, and they are ours (MIT), so they live in the
 * repository.
 *
 * An edit is a list: [operation, XPath, ...arguments]. The XPath may use the
 * prefixes ubl, cn, cac and cbc and must match at least one node, so a typo
 * cannot turn a variant into a silent copy of the sample.
 * - ['set', path, text]: replace the text of every match
 * - ['attr', path, name, value]: set an attribute on every match
 * - ['remove', path]: remove every match
 * - ['append', path, xml]: append the fragment to every match
 * - ['before', path, xml]: insert the fragment before every match
 * Fragments use the prefixes cac and cbc.
 */
final class Variants
{
    private const NAMESPACES = [
        'ubl' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2',
        'cn' => 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2',
        'cac' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2',
        'cbc' => 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2',
    ];

    private function __construct() {}

    /** @return array<string, list<list<string>>> variant name => edits */
    public static function load(string $path): array
    {
        $variants = require $path;
        if (!\is_array($variants)) {
            throw new OracleException(\sprintf('%s must return an array.', $path));
        }
        $result = [];
        foreach ($variants as $name => $edits) {
            if (!\is_string($name) || \preg_match('/^[a-z0-9-]+$/', $name) !== 1) {
                throw new OracleException(\sprintf('%s: variant names are lower-case words with dashes, not "%s".', $path, $name));
            }
            if (!\is_array($edits)) {
                throw new OracleException(\sprintf('%s: variant "%s" must be a list of edits.', $path, $name));
            }
            $list = [];
            foreach ($edits as $edit) {
                if (!\is_array($edit) || !\array_is_list($edit) || $edit === []) {
                    throw new OracleException(\sprintf('%s: variant "%s" holds an edit that is not a list.', $path, $name));
                }
                $list[] = \array_map(static fn(mixed $part): string => \is_string($part)
                    ? $part
                    : throw new OracleException(\sprintf('%s: variant "%s" holds a non-string argument.', $path, $name)), $edit);
            }
            $result[$name] = $list;
        }

        return $result;
    }

    /** @param list<list<string>> $edits */
    public static function apply(string $xml, array $edits, string $what): string
    {
        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = true;
        if (!@$dom->loadXML($xml, \LIBXML_NONET)) {
            throw new OracleException(\sprintf('%s: the base document is not well-formed.', $what));
        }
        $xpath = new \DOMXPath($dom);
        foreach (self::NAMESPACES as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }
        foreach ($edits as $edit) {
            $operation = $edit[0];
            $path = $edit[1] ?? '';
            $nodes = @$xpath->query($path);
            if ($nodes === false || $nodes->length === 0) {
                throw new OracleException(\sprintf('%s: "%s" matches nothing.', $what, $path));
            }
            foreach (\iterator_to_array($nodes) as $node) {
                if (!$node instanceof \DOMNode) {
                    throw new OracleException(\sprintf('%s: "%s" selects a namespace node.', $what, $path));
                }
                match ($operation) {
                    'set' => $node->textContent = self::argument($edit, 2, $what),
                    'attr' => $node instanceof \DOMElement
                        ? $node->setAttribute(self::argument($edit, 2, $what), self::argument($edit, 3, $what))
                        : throw new OracleException(\sprintf('%s: "%s" is not an element.', $what, $path)),
                    'remove' => $node->parentNode?->removeChild($node),
                    'append' => $node->appendChild(self::fragment($dom, self::argument($edit, 2, $what), $what)),
                    'before' => $node->parentNode?->insertBefore(self::fragment($dom, self::argument($edit, 2, $what), $what), $node),
                    default => throw new OracleException(\sprintf('%s: unknown edit "%s".', $what, $operation)),
                };
            }
        }

        return (string) $dom->saveXML();
    }

    /** @param list<string> $edit */
    private static function argument(array $edit, int $index, string $what): string
    {
        return $edit[$index] ?? throw new OracleException(\sprintf('%s: edit "%s" lacks an argument.', $what, $edit[0]));
    }

    private static function fragment(\DOMDocument $dom, string $xml, string $what): \DOMNode
    {
        $wrapper = new \DOMDocument();
        $declarations = \sprintf('xmlns:cac="%s" xmlns:cbc="%s"', self::NAMESPACES['cac'], self::NAMESPACES['cbc']);
        if (!@$wrapper->loadXML('<w ' . $declarations . '>' . $xml . '</w>', \LIBXML_NONET) || $wrapper->documentElement === null) {
            throw new OracleException(\sprintf('%s: a fragment is not well-formed.', $what));
        }
        $fragment = $dom->createDocumentFragment();
        foreach (\iterator_to_array($wrapper->documentElement->childNodes) as $child) {
            $fragment->appendChild($dom->importNode($child, true));
        }

        return $fragment;
    }
}
