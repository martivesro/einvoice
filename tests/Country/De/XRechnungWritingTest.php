<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Martive\EInvoice\Country\De\XRechnung;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Reader\Pdf\EmbeddedXmlExtractor;
use Martive\EInvoice\Tests\Writer\ModelDiff;
use Martive\EInvoice\Tests\Writer\Pdf\PdfAInput;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Writer\Pdf\FacturXProfile;
use Martive\EInvoice\Writer\Pdf\FacturXWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** XRechnung read, validated and written in both syntaxes, and as a ZUGFeRD / Factur-X hybrid of profile XRECHNUNG. */
final class XRechnungWritingTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    /** @return iterable<string, array{string}> */
    public static function fixtures(): iterable
    {
        foreach (['de-xrechnung.xml', 'de-xrechnung-cii.xml', 'de-xrechnung-credit-note.xml'] as $file) {
            yield $file => [self::FIXTURES . '/' . $file];
        }
    }

    #[DataProvider('fixtures')]
    public function testTheFixturesPassTheDefaultValidator(string $file): void
    {
        $invoice = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;

        self::assertTrue(XRechnung::claims($invoice->customizationId));
        self::assertSame([], \array_map(\strval(...), Validator::default()->validate($invoice)->findings));
    }

    /** @return iterable<string, array{Invoice, Format}> */
    public static function built(): iterable
    {
        foreach (XRechnungInvoices::all() as $name => $invoice) {
            yield $name . ' as UBL' => [$invoice, $invoice->isCreditNote ? Format::UblCreditNote : Format::UblInvoice];
            yield $name . ' as CII' => [$invoice, Format::Cii];
        }
    }

    #[DataProvider('built')]
    public function testABuiltXRechnungIsWrittenAndReadBackValid(Invoice $invoice, Format $format): void
    {
        $xml = (new InvoiceWriter())->write($invoice, $format);
        $read = (new InvoiceReader())->read($xml);

        self::assertSame($format, $read->format);
        self::assertSame($invoice->customizationId, $read->invoice->customizationId);
        $expected = $invoice->lines[0]->classifications === [] ? [] : ['BR-CL-13'];
        self::assertSame($expected, Validator::default()->validate($read->invoice)->ruleIds(), 'Only the CVD list, which EN 16931 does not know.');
    }

    /** @return iterable<string, array{Format}> */
    public static function syntaxes(): iterable
    {
        yield 'UBL' => [Format::UblInvoice];
        yield 'CII' => [Format::Cii];
    }

    #[DataProvider('syntaxes')]
    public function testTheLineBreakAfterTheLastSkontoLineSurvivesARoundTrip(Format $format): void
    {
        $invoice = XRechnungInvoices::skonto();
        $read = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice, $format))->invoice;

        self::assertSame($invoice->paymentTerms, $read->paymentTerms);
        self::assertStringEndsWith("#\n", (string) $read->paymentTerms);
        self::assertSame([], Validator::default()->validate($read)->ruleIds());
    }

    public function testCiiKeepsTheXRechnungIdentifierUnlessToldOtherwise(): void
    {
        $invoice = XRechnungInvoices::publicBuyer();

        self::assertStringContainsString('<ram:ID>' . XRechnung::CIUS_3_0 . '</ram:ID>', (new InvoiceWriter())->write($invoice, Format::Cii));
        $other = (new InvoiceWriter(ciiGuidelineId: XRechnung::EXTENSION_3_0))->write($invoice, Format::Cii);
        self::assertSame(XRechnung::EXTENSION_3_0, (new InvoiceReader())->read($other)->invoice->customizationId);
    }

    public function testAnXRechnungCiiIsEmbeddedAsZugferdProfileXRechnung(): void
    {
        $invoice = XRechnungInvoices::publicBuyer();
        $xml = (new InvoiceWriter())->write($invoice, Format::Cii);
        $writer = new FacturXWriter();

        $hybrid = $writer->fromXml((new PdfAInput(3))->build(), $xml, FacturXProfile::XRechnung);
        $named = $writer->fromXml((new PdfAInput(2))->build(), $xml);

        self::assertSame(FacturXProfile::XRechnung, $hybrid->profile);
        self::assertSame(FacturXProfile::XRechnung, $named->profile, 'The profile is told by the guideline identifier.');
        self::assertSame('XRECHNUNG', $hybrid->profile->conformanceLevel());
        self::assertSame($xml, (new EmbeddedXmlExtractor())->extract($hybrid->bytes)->content);
        $read = (new InvoiceReader())->read($hybrid->bytes)->invoice;
        self::assertSame([], ModelDiff::between((new InvoiceReader())->read($xml)->invoice, $read));
        self::assertSame([], Validator::default()->validate($read)->ruleIds());
    }

    public function testFromInvoiceWritesTheEn16931ProfileNotXRechnung(): void
    {
        $hybrid = (new FacturXWriter())->fromInvoice((new PdfAInput(3))->build(), XRechnungInvoices::publicBuyer());
        $read = (new InvoiceReader())->read($hybrid->bytes)->invoice;

        self::assertSame(FacturXProfile::En16931, $hybrid->profile);
        self::assertFalse(XRechnung::claims($read->customizationId));
        self::assertSame('urn:cen.eu:en16931:2017', $read->customizationId, 'An XRECHNUNG hybrid is made with fromXml().');
    }
}
