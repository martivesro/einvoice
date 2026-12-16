<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Dk;

use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tools\Oracle\Variants;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The Danish oracle variants still apply to their samples, and the samples are valid. */
final class DanishVariantsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** @return iterable<string, array{string, string, string}> sample, variants file, document number */
    public static function corpora(): iterable
    {
        yield 'invoice' => ['tests/fixtures/dk-invoice.xml', 'tools/oracle/corpus/dk-variants.php', '2026-1042'];
        yield 'credit note' => ['tests/fixtures/dk-credit-note.xml', 'tools/oracle/corpus/dk-credit-note-variants.php', 'KN-2026-0007'];
    }

    #[DataProvider('corpora')]
    public function testEveryVariantAppliesToItsSampleAndStaysReadable(string $sample, string $file, string $number): void
    {
        $xml = (string) \file_get_contents(self::ROOT . '/' . $sample);
        $reader = new InvoiceReader();

        self::assertSame([], \array_map(\strval(...), Validator::default()->validate($reader->read($xml)->invoice)->findings));
        $variants = Variants::load(self::ROOT . '/' . $file);
        self::assertGreaterThan(5, \count($variants));
        foreach ($variants as $name => $edits) {
            self::assertSame($number, $reader->read(Variants::apply($xml, $edits, $name))->invoice->number, $name);
        }
    }
}
