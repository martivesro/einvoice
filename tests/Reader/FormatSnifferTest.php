<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader;

use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\FormatSniffer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatSnifferTest extends TestCase
{
    /** @return iterable<string, array{string, ?Format}> */
    public static function heads(): iterable
    {
        $fixtures = __DIR__ . '/../fixtures';
        $invoice = (string) \file_get_contents($fixtures . '/sk-invoice.xml');

        yield 'invoice' => [$invoice, Format::UblInvoice];
        yield 'credit note' => [(string) \file_get_contents($fixtures . '/sk-credit-note.xml'), Format::UblCreditNote];
        yield 'invoice in UTF-16' => [
            "\xFF\xFE" . \mb_convert_encoding(\substr($invoice, 0, 600), 'UTF-16LE', 'UTF-8'),
            Format::UblInvoice,
        ];
        yield 'invoice inside an envelope' => [
            '<StandardBusinessDocument xmlns="http://www.unece.org/cefact/namespaces/StandardBusinessDocumentHeader">'
            . '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2">',
            Format::UblInvoice,
        ];
        yield 'another UBL document' => ['<Order xmlns="urn:oasis:names:specification:ubl:schema:xsd:Order-2"/>', null];
        yield 'a PDF' => ['%PDF-1.7', null];
        yield 'plain text naming the namespace' => ['urn:oasis:names:specification:ubl:schema:xsd:Invoice-2', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('heads')]
    public function testSniffsTheFormatFromTheFirstBytes(string $head, ?Format $expected): void
    {
        self::assertSame($expected, FormatSniffer::sniff($head));
    }
}
