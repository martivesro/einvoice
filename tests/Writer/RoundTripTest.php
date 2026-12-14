<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Read → write → read must give the same model: what the writer writes is
 * exactly what the reader reads, for our fixtures and every official Peppol
 * example (bin/fetch-official-fixtures).
 */
final class RoundTripTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../fixtures';

    /** @return iterable<string, array{string}> */
    public static function documents(): iterable
    {
        foreach (['sk-invoice.xml', 'sk-credit-note.xml'] as $name) {
            yield $name => [self::FIXTURES . '/' . $name];
        }
        $files = \glob(self::FIXTURES . '/official/*.xml');
        foreach ($files === false ? [] : $files as $file) {
            yield 'official ' . \basename($file) => [$file];
        }
    }

    #[DataProvider('documents')]
    public function testReadingWhatWasWrittenGivesTheSameModel(string $file): void
    {
        $read = (new InvoiceReader())->read((string) \file_get_contents($file));

        foreach ([false, true] as $prettyPrint) {
            $written = (new InvoiceWriter($prettyPrint))->write($read->invoice);
            $again = (new InvoiceReader())->read($written);

            self::assertSame($read->format, $again->format);
            self::assertSame([], ModelDiff::between($read->invoice, $again->invoice), $prettyPrint ? 'pretty-printed' : 'compact');
        }
    }

    /**
     * Stronger than the model comparison: every element and attribute of the
     * source document comes out again with the same value, so nothing is lost
     * even where the model has no term for it.
     */
    #[DataProvider('documents')]
    public function testEveryValueOfTheSourceDocumentIsWrittenAgain(string $file): void
    {
        $source = (string) \file_get_contents($file);
        $written = (new InvoiceWriter())->write((new InvoiceReader())->read($source)->invoice);

        self::assertSame(XmlLeaves::of($source), XmlLeaves::of($written));
    }

    #[DataProvider('documents')]
    public function testAWrittenDocumentPassesValidationWhenItsSourceDid(string $file): void
    {
        $source = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;
        $written = (new InvoiceReader())->read((new InvoiceWriter())->write($source))->invoice;

        $before = Validator::default()->validate($source);
        $after = Validator::default()->validate($written);

        self::assertSame([], self::ruleIds($before->fatals()), 'The source itself passes.');
        self::assertSame([], self::ruleIds($after->fatals()));
        self::assertSame(self::ruleIds($before->warnings()), self::ruleIds($after->warnings()));
    }

    /** @return iterable<string, array{Invoice}> */
    public static function models(): iterable
    {
        yield 'domestic sample' => [ValidInvoices::domestic()];
        foreach (ValidInvoices::categories() as $name => [$category]) {
            yield $name => [ValidInvoices::inCategory($category)];
        }
    }

    /** The validator's own samples hold terms no fixture has (line periods, price discounts, attributes). */
    #[DataProvider('models')]
    public function testAModelBuiltInCodeSurvivesWritingAndReading(Invoice $invoice): void
    {
        $again = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice))->invoice;

        self::assertSame([], ModelDiff::between($invoice, $again));
        self::assertTrue(Validator::default()->validate($again)->isValid());
    }

    /** @return iterable<string, array{Invoice}> */
    public static function modelsWithEveryTerm(): iterable
    {
        yield 'invoice' => [Samples::everyTerm(creditNote: false)];
        yield 'credit note' => [Samples::everyTerm(creditNote: true)];
    }

    /** Every term the model has, including the rare ones: payee, tax representative, card and mandate, BT-18. */
    #[DataProvider('modelsWithEveryTerm')]
    public function testEveryTermOfTheModelSurvivesWritingAndReading(Invoice $invoice): void
    {
        $again = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice))->invoice;

        self::assertSame([], ModelDiff::between($invoice, $again));
    }

    /**
     * @param list<\Martive\EInvoice\Validation\Finding> $findings
     *
     * @return list<string>
     */
    private static function ruleIds(array $findings): array
    {
        return \array_map(static fn($finding): string => $finding->ruleId, $findings);
    }
}
