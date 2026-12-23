<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Cii;

use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Tests\Writer\WrittenSources;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The written CII against the UN/CEFACT CrossIndustryInvoice D16B schema (the
 * SCRDM subset EN 16931 uses): the strongest evidence that every element is
 * in its schema sequence.
 *
 * The schemas are not part of this repository; bin/fetch-cii-schemas
 * downloads them to build/cii-d16b. Without them these tests are skipped.
 * Validation never touches the network: every import resolves locally.
 */
final class CiiSchemaTest extends TestCase
{
    private const SCHEMA = __DIR__ . '/../../../build/cii-d16b/data/standard/CrossIndustryInvoice_100pD16B.xsd';

    /**
     * Every input format (WrittenSources), and each invoice also after a trip
     * through UBL.
     *
     * @return iterable<string, array{Invoice}>
     */
    public static function invoices(): iterable
    {
        return WrittenSources::withTripThrough(Format::UblInvoice);
    }

    #[DataProvider('invoices')]
    public function testTheWrittenDocumentIsValidAgainstTheCiiD16bSchema(Invoice $invoice): void
    {
        if (!\is_file(self::SCHEMA)) {
            self::markTestSkipped('The CII D16B schemas are not there; run bin/fetch-cii-schemas.');
        }
        $document = SafeXml::load((new InvoiceWriter())->write($invoice, Format::Cii));

        $previous = \libxml_use_internal_errors(true);
        \libxml_clear_errors();
        try {
            $valid = $document->schemaValidate(self::SCHEMA, \LIBXML_NONET);
            $errors = \array_map(static fn(\LibXMLError $e): string => \trim($e->message), \libxml_get_errors());
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
        }

        self::assertSame([], $errors);
        self::assertTrue($valid);
    }
}
