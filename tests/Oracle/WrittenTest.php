<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Tools\Oracle\Document;
use Martive\EInvoice\Tools\Oracle\Written;
use PHPUnit\Framework\TestCase;

final class WrittenTest extends TestCase
{
    public function testWritesEveryBuilderScenarioAsUbl(): void
    {
        $built = Written::built();

        self::assertNotSame([], $built);
        foreach ($built as $slug => $written) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
            self::assertNull($written['error'], $slug);
            self::assertNotNull($written['xml'], $slug);
            self::assertSame(Document::UBL, Document::syntaxOf($written['xml']), $slug);
        }
    }

    public function testWritesEveryBuilderScenarioAsCiiWhenAsked(): void
    {
        foreach (Written::built(Document::CII) as $slug => $written) {
            self::assertNull($written['error'], $slug);
            self::assertNotNull($written['xml'], $slug);
            self::assertSame(Document::CII, Document::syntaxOf($written['xml']), $slug);
        }
    }

    public function testRewritesAsCii(): void
    {
        $bytes = \file_get_contents(\dirname(__DIR__) . '/fixtures/sk-invoice.xml');
        self::assertIsString($bytes);
        $written = Written::rewrite($bytes, Document::CII);

        self::assertNotNull($written);
        self::assertNotNull($written['xml']);
        self::assertSame(Document::CII, Document::syntaxOf($written['xml']));
    }

    public function testRewritesWhatTheReaderReadsAndSkipsWhatItRefuses(): void
    {
        $fixtures = \dirname(__DIR__) . '/fixtures/';
        foreach (['sk-invoice.xml', 'sk-credit-note.xml', 'sk-invoice-cii.xml', 'sk-invoice.isdoc'] as $fixture) {
            $bytes = \file_get_contents($fixtures . $fixture);
            self::assertIsString($bytes);
            $written = Written::rewrite($bytes);

            self::assertNotNull($written, $fixture);
            self::assertNull($written['error'], $fixture);
            self::assertNotNull($written['xml'], $fixture);
            self::assertSame(Document::UBL, Document::syntaxOf($written['xml']), $fixture);
        }

        self::assertNull(Written::rewrite('<Order xmlns="urn:example"/>'));
    }

    public function testTellsTheSyntaxByTheRootElement(): void
    {
        self::assertSame(Document::UBL, Document::syntaxOf('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>'));
        self::assertSame(Document::UBL, Document::syntaxOf('<CreditNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2"/>'));
        self::assertSame(Document::UBL, Document::syntaxOf('<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>'));
        self::assertSame(Document::CII, Document::syntaxOf('<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"/>'));
        self::assertSame(Document::OTHER, Document::syntaxOf('<Invoice xmlns="http://isdoc.cz/namespace/2013"/>'));
        self::assertSame(Document::OTHER, Document::syntaxOf('not xml'));
    }
}
