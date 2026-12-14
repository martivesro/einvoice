<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\ValidInvoices;
use PHPUnit\Framework\TestCase;

/** The round-trip tests are only as strong as this comparison, so it is tested too. */
final class ModelDiffTest extends TestCase
{
    public function testFindsNoDifferenceBetweenEqualModels(): void
    {
        self::assertSame([], ModelDiff::between(ValidInvoices::domestic(), ValidInvoices::domestic()));
    }

    public function testTellsAmountsWithADifferentScaleApart(): void
    {
        $invoice = ValidInvoices::domestic();
        $changed = Copy::with($invoice, ['totals' => Copy::with($invoice->totals, ['payable' => BigDecimal::of('350.0')])]);

        self::assertSame(['$->totals->payable: 350.00 (scale 2) != 350.0 (scale 1)'], ModelDiff::between($invoice, $changed));
    }

    public function testFindsADifferenceDeepInsideALine(): void
    {
        $invoice = ValidInvoices::domestic();
        $line = Copy::with($invoice->lines[1], ['standardItemId' => new Identifier('4006381333931')]);
        $changed = Copy::with($invoice, ['lines' => [$invoice->lines[0], $line]]);

        self::assertSame(['$->lines[1]->standardItemId->scheme: "0160" != null'], ModelDiff::between($invoice, $changed));
    }

    public function testTellsMissingListEntriesDatesAndTimezonesApart(): void
    {
        $invoice = ValidInvoices::domestic();
        $changed = Copy::with($invoice, [
            'notes' => [],
            'issueDate' => new \DateTimeImmutable('2026-12-14 00:00:00', new \DateTimeZone('Europe/Bratislava')),
        ]);

        self::assertSame([
            '$->issueDate: 2026-12-14 00:00:00.000000 UTC != 2026-12-14 00:00:00.000000 Europe/Bratislava',
            '$->notes: keys [0] != []',
        ], ModelDiff::between($invoice, $changed));
    }

    public function testComparesEmbeddedContentWithoutTheWhitespaceBase64Ignores(): void
    {
        $wrapped = new Attachment(id: 'a.pdf', base64: "JVBE\n  Ri0=");

        self::assertSame([], ModelDiff::between(new Attachment(id: 'a.pdf', base64: 'JVBERi0='), $wrapped));
        self::assertSame(
            ['$->base64: "JVBERi0=" != "JVBERi1="'],
            ModelDiff::between(new Attachment(id: 'a.pdf', base64: 'JVBERi0='), new Attachment(id: 'a.pdf', base64: 'JVBERi1=')),
        );
    }
}
