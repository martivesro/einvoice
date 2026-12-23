<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The written documents against the OASIS UBL 2.1 schemas: the strongest
 * evidence that every element is in its schema sequence and that nothing
 * the schema requires is left out.
 *
 * Every input format is written (WrittenSources), and each invoice also
 * after a trip through CII, so a conversion that leaves UBL incomplete (a
 * CII gross price without a discount) is caught here.
 *
 * The schemas are not part of this repository; bin/fetch-ubl-schemas
 * downloads them to build/ubl-2.1. Without them these tests are skipped.
 * Validation never touches the network: every import resolves locally.
 */
final class UblSchemaTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../../build/ubl-2.1/xsd/maindoc';

    /** @return iterable<string, array{Invoice}> */
    public static function invoices(): iterable
    {
        return WrittenSources::withTripThrough(Format::Cii);
    }

    #[DataProvider('invoices')]
    public function testTheWrittenDocumentIsValidAgainstTheUbl21Schema(Invoice $invoice): void
    {
        if (!\is_file(self::SCHEMAS . '/UBL-Invoice-2.1.xsd')) {
            self::markTestSkipped('The UBL 2.1 schemas are not there; run bin/fetch-ubl-schemas.');
        }
        try {
            $xml = (new InvoiceWriter())->write($invoice);
        } catch (UnwritableInvoiceException $e) {
            // Refusing is the writer's answer to a term UBL has no place for
            // (a credit note's document due date): nothing to validate.
            self::assertNotSame('', $e->getMessage());

            return;
        }

        $errors = self::errors($xml);

        if ($invoice->lines === []) {
            // Documented: an invoice without lines (Factur-X MINIMUM, BASIC WL) is
            // written as it is, without the cac:InvoiceLine UBL requires, and
            // nothing else is missing.
            self::assertCount(1, $errors, \implode("\n", $errors));
            self::assertStringContainsString('Missing child element(s). Expected is ( {' . 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2}' . ($invoice->isCreditNote ? 'CreditNoteLine' : 'InvoiceLine') . ' )', $errors[0]);

            return;
        }
        self::assertSame([], $errors);
    }

    /** @return list<string> */
    private static function errors(string $xml): array
    {
        $document = SafeXml::load($xml);
        $root = $document->documentElement;
        self::assertNotNull($root);
        $previous = \libxml_use_internal_errors(true);
        \libxml_clear_errors();
        try {
            $valid = $document->schemaValidate(\sprintf('%s/UBL-%s-2.1.xsd', self::SCHEMAS, $root->localName), \LIBXML_NONET);
            $errors = \array_map(static fn(\LibXMLError $e): string => \trim($e->message), \libxml_get_errors());
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
        }
        self::assertSame($valid, $errors === []);

        return $errors;
    }
}
