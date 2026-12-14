<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader\Pdf;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\Container;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmbeddedXmlExtractorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    /** @return iterable<string, array{bool, bool}> */
    public static function layouts(): iterable
    {
        yield 'uncompressed stream, xref table' => [false, false];
        yield 'compressed stream, xref table' => [true, false];
        yield 'compressed stream, object stream and xref stream' => [true, true];
    }

    #[DataProvider('layouts')]
    public function testFindsTheEmbeddedInvoice(bool $compress, bool $objectStreams): void
    {
        $xml = self::fixture('sk-invoice-cii.xml');
        $pdf = (new PdfBuilder())->embed('factur-x.xml', $xml, $compress)->build($objectStreams);

        $file = (new EmbeddedXmlExtractor())->extract($pdf);

        self::assertSame('factur-x.xml', $file->filename);
        self::assertSame($xml, $file->content);
    }

    public function testInvoiceReaderReadsAHybridPdfDirectly(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'))->build(true);

        $result = (new InvoiceReader())->read($pdf);

        self::assertSame(Format::Cii, $result->format);
        self::assertSame(Container::Pdf, $result->container);
        self::assertSame('factur-x.xml', $result->containerEntry);
        self::assertSame('FV-2026/000123', $result->invoice->number);
    }

    public function testReadsUblAndIsdocOutOfAPdfToo(): void
    {
        $reader = new InvoiceReader();
        $xrechnung = $reader->read((new PdfBuilder())->embed('xrechnung.xml', self::fixture('sk-invoice.xml'))->build());
        $isdoc = $reader->read((new PdfBuilder())->embed('invoice.isdoc', self::fixture('sk-invoice.isdoc'))->build());

        self::assertSame(Format::UblInvoice, $xrechnung->format);
        self::assertSame(Container::Pdf, $xrechnung->container);
        self::assertSame(Format::Isdoc, $isdoc->format);
        self::assertSame('invoice.isdoc', $isdoc->containerEntry);
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function attachmentSets(): iterable
    {
        yield 'Factur-X beside an XRechnung copy' => [['xrechnung.xml', 'factur-x.xml'], 'factur-x.xml'];
        yield 'ZUGFeRD 2.0 name in upper case' => [['notes.txt', 'ZUGFeRD-invoice.xml'], 'ZUGFeRD-invoice.xml'];
        yield 'an ISDOC under another name' => [['readme.txt', 'FV-2026-000123.isdoc'], 'FV-2026-000123.isdoc'];
    }

    /** @param list<string> $names */
    #[DataProvider('attachmentSets')]
    public function testPrefersTheNameTheStandardsPrescribe(array $names, string $expected): void
    {
        $builder = new PdfBuilder();
        foreach ($names as $name) {
            $builder->embed($name, '<x>' . $name . '</x>');
        }

        self::assertSame($expected, (new EmbeddedXmlExtractor())->extract($builder->build())->filename);
    }

    public function testDecodesAUtf16FileNameAndAnIndirectLength(): void
    {
        $utf16 = '<FEFF' . \strtoupper(\bin2hex((string) \iconv('UTF-8', 'UTF-16BE', 'factur-x.xml'))) . '>';
        $pdf = (new PdfBuilder())->embed('factur-x.xml', '<a/>', nameLiteral: $utf16, indirectLength: true)->build();

        $file = (new EmbeddedXmlExtractor())->extract($pdf);

        self::assertSame('factur-x.xml', $file->filename);
        self::assertSame('<a/>', $file->content);
    }

    public function testToleratesBytesBeforeTheHeader(): void
    {
        $pdf = \str_repeat("\0", 500) . (new PdfBuilder())->embed('factur-x.xml', '<a/>')->build();

        self::assertSame('<a/>', (new EmbeddedXmlExtractor())->extract($pdf)->content);
    }

    /** @return iterable<string, array{string, string}> */
    public static function pdfsWithoutAnInvoice(): iterable
    {
        yield 'a plain PDF' => [(new PdfBuilder())->build(), 'no embedded files'];
        yield 'a PDF with only other attachments' => [
            (new PdfBuilder())->embed('terms.txt', 'Terms')->embed('photo.xml', '<p/>')->build(),
            '"terms.txt", "photo.xml"',
        ];
        yield 'an encrypted PDF (classic trailer)' => [
            (new PdfBuilder())->embed('factur-x.xml', '<a/>')->trailerExtra(' /Encrypt 9 0 R')->build(),
            'encrypted',
        ];
        yield 'an encrypted PDF (xref stream)' => [
            (new PdfBuilder())->embed('factur-x.xml', '<a/>')->trailerExtra(' /Encrypt 9 0 R')->build(true),
            'encrypted',
        ];
        yield 'garbage after the header' => ["%PDF-1.7\n" . \str_repeat("\x8F\x00garbage(<<[", 500), 'No PDF objects'];
        yield 'only a header' => ['%PDF-1.4', 'No PDF objects'];
        yield 'nesting deeper than the limit' => ["%PDF-1.7\n1 0 obj\n" . \str_repeat('[', 10_000) . "\nendobj\n", 'No PDF objects'];
        yield 'an embedded file behind an unsupported filter' => [
            (new PdfBuilder())->object(9, "<< /Type /EmbeddedFile /Length 4 /Filter /ASCIIHexDecode >>\nstream\n3C2F>\nendstream")
                ->object(10, '<< /Type /Filespec /F (factur-x.xml) /EF << /F 9 0 R >> >>')->build(),
            'FlateDecode',
        ];
    }

    #[DataProvider('pdfsWithoutAnInvoice')]
    public function testFailsClosedWhenThereIsNoReadableInvoice(string $pdf, string $message): void
    {
        $this->expectException(UnsupportedDocumentException::class);
        $this->expectExceptionMessage($message);

        (new EmbeddedXmlExtractor())->extract($pdf);
    }

    public function testATruncatedPdfDoesNotYieldHalfAnInvoice(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'), compress: false)->build();
        $cut = \substr($pdf, 0, (int) \strpos($pdf, 'Konzultačné'));

        $this->expectException(UnsupportedDocumentException::class);

        (new EmbeddedXmlExtractor())->extract($cut);
    }

    public function testRefusesAnEmbeddedFileOverTheLimit(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', \str_repeat('<a/>', 1000), compress: false)->build();

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('larger than the limit of 1000 bytes');

        (new EmbeddedXmlExtractor(maxEmbeddedBytes: 1000))->extract($pdf);
    }

    /** 64 MB of zeros compress to about 64 KB; inflating must stop at the limit, not at 64 MB. */
    public function testStopsADecompressionBombAtTheLimit(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', \str_repeat("\0", 64 * 1024 * 1024))->build();
        \gc_collect_cycles();
        \memory_reset_peak_usage();
        $before = \memory_get_usage();

        try {
            (new EmbeddedXmlExtractor(maxEmbeddedBytes: 1024 * 1024))->extract($pdf);
            self::fail('The bomb was inflated.');
        } catch (UnsafeXmlException $e) {
            self::assertStringContainsString('once decompressed', $e->getMessage());
        }
        self::assertLessThan(24 * 1024 * 1024, \memory_get_peak_usage() - $before);
    }

    public function testRefusesAPdfOverTheSizeLimit(): void
    {
        $this->expectException(UnsafeXmlException::class);

        (new EmbeddedXmlExtractor(maxPdfBytes: 100))->extract((new PdfBuilder())->build());
    }

    public function testRefusesAPdfWithTooManyObjects(): void
    {
        $pdf = "%PDF-1.7\n" . \str_repeat("1 0 obj\nnull\nendobj\n", 1000);

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('more than 100 objects');

        (new EmbeddedXmlExtractor(maxObjects: 100))->extract($pdf);
    }

    /** Values cost more memory than their bytes, so their number is capped on its own. */
    public function testRefusesAPdfWithTooManyValues(): void
    {
        $pdf = "%PDF-1.7\n1 0 obj\n[" . \str_repeat('/a ', 5000) . "]\nendobj\n";

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('more values');

        (new EmbeddedXmlExtractor(maxValues: 1000))->extract($pdf);
    }

    /**
     * Thousands of objects that each open a string and never close it: a
     * scanner that re-read the rest of the file for each one would take
     * quadratic time. This one must finish at once.
     */
    public function testStaysLinearOnObjectsThatNeverEnd(): void
    {
        $pdf = "%PDF-1.7\n" . \str_repeat('1 0 obj (' . \str_repeat('x', 100) . ' <</A [', 50_000);
        $start = \hrtime(true);

        try {
            (new EmbeddedXmlExtractor())->extract($pdf);
            self::fail('Expected the PDF to be refused.');
        } catch (UnsupportedDocumentException) {
        }
        self::assertLessThan(2.0, (\hrtime(true) - $start) / 1e9);
    }

    public function testHostileXmlInsideAPdfIsStillRefused(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file:///etc/passwd">]><a>&x;</a>';
        $pdf = (new PdfBuilder())->embed('factur-x.xml', $xml)->build();

        $this->expectException(UnsafeXmlException::class);
        $this->expectExceptionMessage('DOCTYPE');

        (new InvoiceReader())->read($pdf);
    }

    public function testTheXmlSizeLimitOfTheReaderAppliesToTheEmbeddedFile(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'))->build();

        $this->expectException(UnsafeXmlException::class);

        (new InvoiceReader(maxBytes: 1000))->read($pdf);
    }

    /** @return iterable<string, array{string}> */
    public static function officialSamples(): iterable
    {
        $files = \glob(self::FIXTURES . '/official/pdf/*.pdf');
        if ($files === false || $files === []) {
            yield 'not fetched' => [''];
        }
        foreach (['pdf', 'pdf-objstm'] as $directory) {
            $files = \glob(self::FIXTURES . '/official/' . $directory . '/*.pdf');
            foreach ($files === false ? [] : $files as $file) {
                yield $directory . '/' . \basename($file) => [$file];
            }
        }
    }

    /**
     * Factur-X / ZUGFeRD 2 samples from the community corpus, plus variants
     * rewritten with object streams, linearised and encrypted by qpdf
     * (bin/fetch-format-fixtures). Encrypted files must be refused.
     */
    #[DataProvider('officialSamples')]
    public function testReadsTheOfficialSamples(string $file): void
    {
        if ($file === '') {
            self::markTestSkipped('The Factur-X / ZUGFeRD samples are not downloaded; run bin/fetch-format-fixtures.');
        }
        $bytes = (string) \file_get_contents($file);
        if (\str_contains($file, '-encrypted')) {
            $this->expectException(UnsupportedDocumentException::class);
            $this->expectExceptionMessage('encrypted');
        }

        $result = (new InvoiceReader())->read($bytes);

        self::assertSame(Container::Pdf, $result->container);
        self::assertSame(Format::Cii, $result->format);
        self::assertNotNull($result->invoice->number);
        self::assertNotNull($result->invoice->totals->payable);
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }
}
