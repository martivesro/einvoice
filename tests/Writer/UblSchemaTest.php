<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Writer\InvoiceWriter;
use Martive\EInvoice\Xml\SafeXml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The written documents against the OASIS UBL 2.1 schemas: the strongest
 * evidence that every element is in its schema sequence.
 *
 * The schemas are not part of this repository; bin/fetch-ubl-schemas
 * downloads them to build/ubl-2.1. Without them these tests are skipped.
 * Validation never touches the network: every import resolves locally.
 */
final class UblSchemaTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../../build/ubl-2.1/xsd/maindoc';
    private const FIXTURES = __DIR__ . '/../fixtures';

    /** @return iterable<string, array{Invoice}> */
    public static function invoices(): iterable
    {
        yield 'invoice with every term' => [Samples::everyTerm(creditNote: false)];
        yield 'credit note with every term' => [Samples::everyTerm(creditNote: true)];
        yield 'domestic sample' => [ValidInvoices::domestic()];
        foreach (ValidInvoices::categories() as $name => [$category]) {
            yield $name => [ValidInvoices::inCategory($category)];
        }
        foreach (BuiltInvoices::all() as $name => $invoice) {
            yield 'built: ' . $name => [$invoice];
        }
        foreach ([...self::files('/*.xml'), ...self::files('/official/*.xml')] as $file) {
            yield 'rewritten ' . \basename($file) => [(new InvoiceReader())->read((string) \file_get_contents($file))->invoice];
        }
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        $files = \glob(self::FIXTURES . $pattern);

        return $files === false ? [] : $files;
    }

    #[DataProvider('invoices')]
    public function testTheWrittenDocumentIsValidAgainstTheUbl21Schema(Invoice $invoice): void
    {
        $document = SafeXml::load((new InvoiceWriter())->write($invoice));
        $root = $document->documentElement;
        self::assertNotNull($root);
        $schema = \sprintf('%s/UBL-%s-2.1.xsd', self::SCHEMAS, $root->localName);
        if (!\is_file($schema)) {
            self::markTestSkipped('The UBL 2.1 schemas are not there; run bin/fetch-ubl-schemas.');
        }

        $previous = \libxml_use_internal_errors(true);
        \libxml_clear_errors();
        try {
            $valid = $document->schemaValidate($schema, \LIBXML_NONET);
            $errors = \array_map(static fn(\LibXMLError $e): string => \trim($e->message), \libxml_get_errors());
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
        }

        self::assertSame([], $errors);
        self::assertTrue($valid);
    }
}
