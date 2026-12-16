<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Cii;

use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tests\Builder\BuiltInvoices;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use Martive\EInvoice\Tests\Writer\ModelDiff;
use Martive\EInvoice\Tests\Writer\XmlLeaves;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the CII writer writes is exactly what the CII reader reads:
 *
 * - read → write → read gives the same model for our CII fixtures, every
 *   official CEN CII example and every Factur-X / ZUGFeRD sample the fetch
 *   scripts download (bin/fetch-format-fixtures);
 * - UBL → model → CII → model gives the model of the UBL document, with only
 *   the conversions the writer documents (AsCiiReadsIt), for our UBL
 *   fixtures (each the twin of a CII fixture) and the official Peppol
 *   examples (bin/fetch-official-fixtures);
 * - models built in code survive writing and reading.
 */
final class CiiRoundTripTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    /** @return iterable<string, array{string}> */
    public static function ciiDocuments(): iterable
    {
        foreach (['sk-invoice-cii.xml', 'sk-invoice-terms-cii.xml'] as $name) {
            yield $name => [self::FIXTURES . '/' . $name];
        }
        foreach ([...self::files('/official/cii/*.xml'), ...self::files('/official/pdf/*.pdf')] as $file) {
            yield 'official ' . \basename($file) => [$file];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function ublDocuments(): iterable
    {
        foreach (['sk-invoice.xml', 'sk-invoice-terms.xml', 'sk-credit-note.xml'] as $name) {
            yield $name => [self::FIXTURES . '/' . $name];
        }
        foreach (self::files('/official/*.xml') as $file) {
            yield 'official ' . \basename($file) => [$file];
        }
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        $files = \glob(self::FIXTURES . $pattern);

        return $files === false ? [] : $files;
    }

    #[DataProvider('ciiDocuments')]
    public function testReadingTheCiiWrittenFromACiiDocumentGivesTheSameModel(string $file): void
    {
        $read = (new InvoiceReader())->read((string) \file_get_contents($file));
        self::assertSame(Format::Cii, $read->format);

        foreach ([false, true] as $prettyPrint) {
            $again = (new InvoiceReader())->read((new InvoiceWriter($prettyPrint))->write($read->invoice, Format::Cii));

            self::assertSame(Format::Cii, $again->format);
            self::assertSame([], self::withoutEmptyGroups(ModelDiff::between($read->invoice, $again->invoice), $read->invoice), $prettyPrint ? 'pretty-printed' : 'compact');
        }
    }

    /**
     * Our CII fixture holds only terms of the model, so every element and
     * attribute comes out again. One exception: the fixture repeats the VAT
     * point date (BT-7) on both VAT breakdown rows, which the CII rules do not
     * allow (CII-SR-461); the writer writes it once.
     */
    public function testEveryValueOfOurCiiFixtureIsWrittenAgain(): void
    {
        $source = (string) \file_get_contents(self::FIXTURES . '/sk-invoice-cii.xml');
        $written = (new InvoiceWriter())->write((new InvoiceReader())->read($source)->invoice, Format::Cii);

        $expected = self::leaves($source);
        $taxPointDates = \array_keys(\array_filter($expected, static fn(string $leaf): bool => \str_contains($leaf, '/TaxPointDate/')));
        self::assertCount(2, $taxPointDates);
        unset($expected[$taxPointDates[1]]);

        self::assertSame(\array_values($expected), self::leaves($written));
    }

    /**
     * XmlLeaves, with the whitespace of base64 content removed, which
     * xsd:base64Binary ignores (XmlLeaves does this for UBL's element only).
     *
     * @return list<string>
     */
    private static function leaves(string $xml): array
    {
        $leaves = \array_map(
            static fn(string $leaf): string => \str_contains($leaf, '/AttachmentBinaryObject ')
                ? (string) \preg_replace_callback('/^(.*?\\] )(.*)$/s', static fn(array $m): string => $m[1] . \preg_replace('/\\s+/', '', $m[2]), $leaf)
                : $leaf,
            XmlLeaves::of($xml),
        );
        \sort($leaves);

        return $leaves;
    }

    #[DataProvider('ublDocuments')]
    public function testUblWrittenAsCiiReadsIntoTheModelOfTheUbl(string $file): void
    {
        $ubl = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;
        $cii = (new InvoiceReader())->read((new InvoiceWriter())->write($ubl, Format::Cii));

        self::assertSame(Format::Cii, $cii->format);
        self::assertSame([], ModelDiff::between(AsCiiReadsIt::expected($ubl), $cii->invoice));
    }

    /** The CII twin of a UBL fixture and the CII written from that UBL read into the same model. */
    public function testTheCiiWrittenFromAUblFixtureReadsLikeItsCiiTwin(): void
    {
        $reader = new InvoiceReader();
        $twin = $reader->read((string) \file_get_contents(self::FIXTURES . '/sk-invoice-cii.xml'))->invoice;
        $written = $reader->read((new InvoiceWriter())->write($reader->read((string) \file_get_contents(self::FIXTURES . '/sk-invoice.xml'))->invoice, Format::Cii))->invoice;

        self::assertSame([], ModelDiff::between($twin, $written));
    }

    #[DataProvider('ciiDocuments')]
    public function testTheWrittenCiiPassesValidationWhenItsSourceDid(string $file): void
    {
        $source = (new InvoiceReader())->read((string) \file_get_contents($file))->invoice;
        $written = (new InvoiceReader())->read((new InvoiceWriter())->write($source, Format::Cii))->invoice;

        $before = Validator::default()->validate($source);
        $after = Validator::default()->validate($written);

        self::assertSame(self::ruleIds($before->fatals()), self::ruleIds($after->fatals()));
        self::assertSame(self::ruleIds($before->warnings()), self::ruleIds($after->warnings()));
    }

    /** @return iterable<string, array{Invoice}> */
    public static function models(): iterable
    {
        foreach (BuiltInvoices::all() as $name => $invoice) {
            yield 'built: ' . $name => [$invoice];
        }
        yield 'domestic sample' => [ValidInvoices::domestic()];
        foreach (ValidInvoices::categories() as $name => [$category]) {
            yield $name => [ValidInvoices::inCategory($category)];
        }
        yield 'every term, invoice' => [CiiSamples::everyTerm(creditNote: false)];
        yield 'every term, credit note' => [CiiSamples::everyTerm(creditNote: true)];
    }

    #[DataProvider('models')]
    public function testAModelBuiltInCodeSurvivesWritingAndReading(Invoice $invoice): void
    {
        $again = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice, Format::Cii))->invoice;

        self::assertSame([], ModelDiff::between(AsCiiReadsIt::expected($invoice), $again));
        self::assertSame(
            self::ruleIds(Validator::default()->validate($invoice)->fatals()),
            self::ruleIds(Validator::default()->validate($again)->fatals()),
        );
    }

    /** The every-term samples need no conversion: they are what CII can say. */
    public function testTheEveryTermSamplesComeBackUnchanged(): void
    {
        foreach ([false, true] as $creditNote) {
            $invoice = CiiSamples::everyTerm($creditNote);
            $again = (new InvoiceReader())->read((new InvoiceWriter())->write($invoice, Format::Cii))->invoice;

            self::assertSame([], ModelDiff::between($invoice, $again));
        }
    }

    /**
     * A document may carry an empty element for a group (an empty
     * DefinedTradeContact, a ShipToTradeParty with empty children); the reader
     * gives it as an object without values, and the writer, which writes no
     * empty elements, leaves it out. Those differences, and only those, are
     * not losses.
     *
     * @param list<string> $differences
     *
     * @return list<string>
     */
    private static function withoutEmptyGroups(array $differences, Invoice $expected): array
    {
        return \array_values(\array_filter($differences, static function (string $difference) use ($expected): bool {
            if (\preg_match('/^(\$[^:]*): [A-Za-z\\\\]+ != null$/', $difference, $m) !== 1) {
                return true;
            }

            return !self::holdsNothing(self::at($expected, $m[1]));
        }));
    }

    private static function at(mixed $value, string $path): mixed
    {
        \preg_match_all('/->(\w+)|\[(\d+)\]/', $path, $steps, \PREG_SET_ORDER);
        foreach ($steps as $step) {
            if (($step[1] ?? '') !== '' && \is_object($value)) {
                $value = (new \ReflectionProperty($value, $step[1]))->getValue($value);
            } elseif (\is_array($value)) {
                $value = $value[(int) ($step[2] ?? 0)] ?? null;
            }
        }

        return $value;
    }

    private static function holdsNothing(mixed $value): bool
    {
        if (\is_object($value)) {
            foreach ((new \ReflectionObject($value))->getProperties() as $property) {
                if (!self::holdsNothing($property->getValue($value))) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || $value === [];
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function ruleIds(array $findings): array
    {
        return \array_map(static fn(Finding $finding): string => $finding->ruleId, $findings);
    }
}
