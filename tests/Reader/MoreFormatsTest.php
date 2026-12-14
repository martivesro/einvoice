<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader;

use Martive\EInvoice\Exception\UnsupportedDocumentException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Reader\Container;
use Martive\EInvoice\Reader\FormatSniffer;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Reader\Pdf\PdfBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Sniffing and dispatch for the syntaxes and containers beyond UBL. */
final class MoreFormatsTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    /** @return iterable<string, array{string, ?Format}> */
    public static function heads(): iterable
    {
        yield 'CII' => [self::fixture('sk-invoice-cii.xml'), Format::Cii];
        yield 'CII with a default namespace' => [
            '<CrossIndustryInvoice xmlns="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100">',
            Format::Cii,
        ];
        yield 'ZUGFeRD 1.0, which is not D16B' => [
            '<rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0">',
            null,
        ];
        yield 'ISDOC' => [self::fixture('sk-invoice.isdoc'), Format::Isdoc];
        yield 'ISDOC in single quotes' => ["<Invoice xmlns='http://isdoc.cz/namespace/2013' version='6.0.2'>", Format::Isdoc];
        yield 'an ISDOCX manifest' => [
            '<manifest xmlns="http://isdoc.cz/namespace/2013/manifest"><maindocument filename="a.isdoc"/></manifest>',
            null,
        ];
        yield 'ISDOC 5' => ['<Invoice xmlns="http://isdoc.cz/namespace/invoice">', null];
        yield 'UBL still wins over everything' => [self::fixture('sk-invoice.xml'), Format::UblInvoice];
    }

    #[DataProvider('heads')]
    public function testSniffsTheNewSyntaxes(string $head, ?Format $expected): void
    {
        self::assertSame($expected, FormatSniffer::sniff($head));
    }

    /** @return iterable<string, array{string, ?Container}> */
    public static function containers(): iterable
    {
        yield 'a PDF' => ['%PDF-1.7', Container::Pdf];
        yield 'a PDF after junk bytes' => [\str_repeat(' ', 1000) . '%PDF-1.4', Container::Pdf];
        yield 'a PDF header too far in' => [\str_repeat(' ', 1020) . '%PDF-1.4', null];
        yield 'XML whose comment mentions a PDF' => ['<?xml version="1.0"?><!-- made from %PDF-1.7 --><a/>', null];
        yield 'a ZIP' => ["PK\x03\x04\x14\x00", Container::Isdocx];
        yield 'XML' => [self::fixture('sk-invoice.xml'), null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('containers')]
    public function testTellsAContainerThatMayHoldAnInvoice(string $head, ?Container $expected): void
    {
        self::assertSame($expected, FormatSniffer::container($head));
        if ($expected !== null) {
            self::assertNull(FormatSniffer::sniff($head), 'sniff() keeps returning null for containers.');
        }
    }

    /** @return iterable<string, array{string, Format, ?Container}> */
    public static function documents(): iterable
    {
        yield 'UBL' => [self::fixture('sk-invoice.xml'), Format::UblInvoice, null];
        yield 'CII' => [self::fixture('sk-invoice-cii.xml'), Format::Cii, null];
        yield 'ISDOC' => [self::fixture('sk-invoice.isdoc'), Format::Isdoc, null];
        yield 'Factur-X PDF' => [
            (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'))->build(),
            Format::Cii,
            Container::Pdf,
        ];
        yield 'ISDOC.PDF' => [
            (new PdfBuilder())->embed('invoice.isdoc', self::fixture('sk-invoice.isdoc'))->build(true),
            Format::Isdoc,
            Container::Pdf,
        ];
    }

    #[DataProvider('documents')]
    public function testDispatchesEveryFormatToItsReader(string $bytes, Format $format, ?Container $container): void
    {
        $result = (new InvoiceReader())->read($bytes);

        self::assertSame($format, $result->format);
        self::assertSame($container, $result->container);
        self::assertSame('FV-2026/000123', $result->invoice->number);
        self::assertSame('2027-01-15', $result->invoice->issueDate?->format('Y-m-d'));
    }

    public function testExplainsThatZugferdOneIsNotRead(): void
    {
        $this->expectException(UnsupportedDocumentException::class);
        $this->expectExceptionMessage('CrossIndustryDocument');

        (new InvoiceReader())->read('<rsm:CrossIndustryDocument xmlns:rsm="urn:ferd:CrossIndustryDocument:invoice:1p0"/>');
    }

    public function testRefusesAContainerOverTheContainerLimit(): void
    {
        $pdf = (new PdfBuilder())->embed('factur-x.xml', self::fixture('sk-invoice-cii.xml'))->build();

        $this->expectExceptionMessage('larger than the limit of 1000 bytes');

        (new InvoiceReader(maxContainerBytes: 1000))->read($pdf);
    }

    private static function fixture(string $name): string
    {
        return (string) \file_get_contents(self::FIXTURES . '/' . $name);
    }
}
