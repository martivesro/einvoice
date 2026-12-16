<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Render;

use PHPUnit\Framework\Assert;

/**
 * Checks on rendered HTML: it parses as strict XML (so every element is
 * closed and every attribute quoted), as HTML5 without a single parse error
 * where PHP has an HTML5 parser (8.4+), and contains nothing active.
 */
final class RenderedHtml
{
    private const ALLOWED_ELEMENTS = [
        'html', 'head', 'meta', 'title', 'style', 'body', 'article', 'header', 'footer', 'section',
        'h1', 'h2', 'p', 'span', 'div', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'ul', 'li', 'strong', 'code', 'bdi', 'br', 'a',
    ];

    private const ALLOWED_ATTRIBUTES = ['class', 'lang', 'href', 'rel', 'data-label', 'scope', 'charset', 'http-equiv', 'content', 'name'];

    private function __construct() {}

    public static function parse(string $html): \DOMDocument
    {
        $document = new \DOMDocument();
        $previous = \libxml_use_internal_errors(true);
        $loaded = $document->loadXML($html, \LIBXML_NONET);
        $errors = \array_map(static fn(\LibXMLError $e): string => \trim($e->message) . ' at line ' . $e->line, \libxml_get_errors());
        \libxml_clear_errors();
        \libxml_use_internal_errors($previous);
        Assert::assertTrue($loaded, 'Not well-formed: ' . \implode('; ', $errors));
        Assert::assertSame([], $errors);

        self::parseAsHtml5($html, $document);

        return $document;
    }

    /** Every element and attribute is one the renderer writes; links are http(s) or mailto only. */
    public static function assertInert(\DOMDocument $document): void
    {
        $elements = $document->getElementsByTagName('*');
        foreach ($elements as $element) {
            Assert::assertContains($element->localName, self::ALLOWED_ELEMENTS, 'Unexpected element <' . $element->localName . '>');
            foreach ($element->attributes ?? [] as $attribute) {
                Assert::assertContains($attribute->name, self::ALLOWED_ATTRIBUTES, 'Unexpected attribute ' . $attribute->name);
            }
            if ($element->localName === 'a') {
                Assert::assertMatchesRegularExpression('#^(https?://|mailto:)#i', $element->getAttribute('href'));
                if (!\str_starts_with($element->getAttribute('href'), 'mailto:')) {
                    Assert::assertSame('noopener noreferrer nofollow', $element->getAttribute('rel'));
                }
            }
            if ($element->localName === 'meta' && $element->getAttribute('http-equiv') !== '') {
                Assert::assertSame('Content-Security-Policy', $element->getAttribute('http-equiv'));
            }
        }
    }

    private static function parseAsHtml5(string $html, \DOMDocument $xml): void
    {
        $class = 'Dom\HTMLDocument';
        if (!\class_exists($class)) {
            return;
        }
        $messages = [];
        \set_error_handler(static function (int $level, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        });

        try {
            $document = \str_contains($html, '<!DOCTYPE html>')
                ? $class::createFromString($html)
                : $class::createFromString('<!DOCTYPE html><html><head><title>t</title></head><body>' . $html . '</body></html>');
        } finally {
            \restore_error_handler();
        }
        Assert::assertSame([], $messages, 'HTML5 parse errors');
        \assert(\is_object($document) && \method_exists($document, 'getElementsByTagName'));
        foreach (['td', 'tr', 'section', 'a', 'bdi'] as $tag) {
            $list = $document->getElementsByTagName($tag);
            \assert($list instanceof \Countable);
            Assert::assertCount($xml->getElementsByTagName($tag)->length, $list, 'HTML5 and XML parsers disagree on <' . $tag . '>');
        }
    }
}
