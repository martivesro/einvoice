<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Xml;

use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SafeXmlTest extends TestCase
{
    public function testLoadsPlainXml(): void
    {
        $document = SafeXml::load('<?xml version="1.0"?><a><b>1</b></a>');

        self::assertSame('a', $document->documentElement?->localName);
    }

    /** @return iterable<string, array{string}> */
    public static function hostileDocuments(): iterable
    {
        yield 'external entity reading a file' => [
            '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>',
        ];
        yield 'external entity over the network' => [
            '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "http://127.0.0.1:9/x">]><a>&x;</a>',
        ];
        yield 'entity expansion (billion laughs)' => [
            '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY a "aaaaaaaaaa"><!ENTITY b "&a;&a;&a;&a;&a;&a;&a;&a;">'
            . '<!ENTITY c "&b;&b;&b;&b;&b;&b;&b;&b;">]><a>&c;</a>',
        ];
        yield 'external DTD' => ['<?xml version="1.0"?><!DOCTYPE a SYSTEM "http://127.0.0.1:9/a.dtd"><a/>'];
        yield 'lower-case doctype' => ['<?xml version="1.0"?><!doctype a><a/>'];
    }

    #[DataProvider('hostileDocuments')]
    public function testRefusesAnyDoctype(string $xml): void
    {
        $this->expectException(UnsafeXmlException::class);

        SafeXml::load($xml);
    }

    public function testRefusesDoctypeInUtf16WhereTheBytePatternCannotMatch(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE a [<!ENTITY x "y">]><a>&x;</a>';
        $utf16 = "\xFF\xFE" . \mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        $this->expectException(UnsafeXmlException::class);

        SafeXml::load($utf16);
    }

    public function testRefusesOversizedInput(): void
    {
        $this->expectException(UnsafeXmlException::class);

        SafeXml::load('<a>' . \str_repeat('x', 100) . '</a>', 50);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedDocuments(): iterable
    {
        yield 'empty' => [''];
        yield 'truncated' => ['<a><b>'];
        yield 'not xml at all' => ['%PDF-1.7 binary'];
        yield 'html error page' => ['<html><body><p>Not found<br></body></html>'];
        yield 'nested deeper than libxml allows' => [\str_repeat('<a>', 5000) . \str_repeat('</a>', 5000)];
    }

    #[DataProvider('malformedDocuments')]
    public function testReportsMalformedXml(string $xml): void
    {
        $this->expectException(MalformedXmlException::class);

        SafeXml::load($xml);
    }

    public function testLeavesLibxmlErrorHandlingAsItFoundIt(): void
    {
        $before = \libxml_use_internal_errors(false);

        try {
            SafeXml::load('<a><b>');
            self::fail('Expected a MalformedXmlException.');
        } catch (MalformedXmlException) {
            self::assertFalse(\libxml_use_internal_errors($before));
            self::assertSame([], \libxml_get_errors());
        }
    }
}
