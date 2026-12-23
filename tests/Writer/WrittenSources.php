<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Tests\Writer\Cii\CiiSamples;
use Martive\EInvoice\Writer\InvoiceWriter;

/**
 * The invoices the schema tests write: our samples, the builder scenarios,
 * and every document the tests can read, in every input format (UBL, CII,
 * ISDOC, Factur-X / ZUGFeRD PDFs), so that a conversion from one syntax to
 * another is checked as well as a rewrite in the same one.
 */
final class WrittenSources
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    private function __construct() {}

    /** @return iterable<string, Invoice> */
    public static function invoices(): iterable
    {
        yield 'UBL every-term invoice' => Samples::everyTerm(creditNote: false);
        yield 'UBL every-term credit note' => Samples::everyTerm(creditNote: true);
        yield 'CII every-term invoice' => CiiSamples::everyTerm(creditNote: false);
        yield 'CII every-term credit note' => CiiSamples::everyTerm(creditNote: true);
        yield 'domestic sample' => ValidInvoices::domestic();
        foreach (ValidInvoices::categories() as $name => [$category]) {
            yield $name => ValidInvoices::inCategory($category);
        }
        foreach (BuiltInvoices::all() as $name => $invoice) {
            yield 'built: ' . $name => $invoice;
        }
        foreach (self::files() as $file) {
            yield 'rewritten ' . \basename($file) => (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;
        }
    }

    /**
     * Each invoice, and the same invoice after a trip through the other
     * syntax (written as $via, read back), as the tests write it in $target.
     * A trip the writer refuses (UnwritableInvoiceException: a term the
     * other syntax has no place for) is left out.
     *
     * @return iterable<string, array{Invoice}>
     */
    public static function withTripThrough(Format $via): iterable
    {
        $name = $via === Format::Cii ? 'CII' : 'UBL';
        foreach (self::invoices() as $case => $invoice) {
            yield $case => [$invoice];
            try {
                $xml = (new InvoiceWriter())->write($invoice, $via === Format::Cii ? Format::Cii : null);
            } catch (UnwritableInvoiceException) {
                continue;
            }
            yield $case . ' via ' . $name => [(new InvoiceReader())->read($xml)->invoice];
        }
    }

    /** @return list<string> */
    private static function files(): array
    {
        $files = [];
        foreach (['/*.xml', '/*.isdoc', '/official/*.xml', '/official/cii/*.xml', '/official/pdf/*.pdf'] as $pattern) {
            $found = \glob(self::FIXTURES . $pattern);
            \array_push($files, ...($found === false ? [] : $found));
        }

        return $files;
    }
}
