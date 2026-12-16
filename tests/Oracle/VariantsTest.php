<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Oracle;

use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tools\Oracle\OracleException;
use Martive\EInvoice\Tools\Oracle\Variants;
use PHPUnit\Framework\TestCase;

final class VariantsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const DOCUMENT = '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
        . ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
        . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'
        . '<cbc:ID>1</cbc:ID><cbc:Note>a</cbc:Note><cac:Delivery/></Invoice>';

    public function testAppliesEveryKindOfEdit(): void
    {
        $xml = Variants::apply(self::DOCUMENT, [
            ['set', '/ubl:Invoice/cbc:ID', '2'],
            ['remove', '/ubl:Invoice/cbc:Note'],
            ['append', '/ubl:Invoice/cac:Delivery', '<cbc:ActualDeliveryDate>2027-01-01</cbc:ActualDeliveryDate>'],
            ['before', '/ubl:Invoice/cac:Delivery', '<cbc:BuyerReference>B</cbc:BuyerReference>'],
            ['attr', '/ubl:Invoice/cbc:ID', 'schemeID', 'X'],
        ], 'test');

        self::assertStringContainsString('<cbc:ID schemeID="X">2</cbc:ID><cbc:BuyerReference>B</cbc:BuyerReference>', $xml);
        self::assertStringContainsString('<cac:Delivery><cbc:ActualDeliveryDate>2027-01-01</cbc:ActualDeliveryDate></cac:Delivery>', $xml);
        self::assertStringNotContainsString('cbc:Note', $xml);
    }

    public function testAnEditThatMatchesNothingIsAnError(): void
    {
        $this->expectException(OracleException::class);
        $this->expectExceptionMessage('matches nothing');

        Variants::apply(self::DOCUMENT, [['set', '/ubl:Invoice/cbc:Missing', 'x']], 'test');
    }

    public function testEveryOracleVariantAppliesToItsSampleAndStaysReadable(): void
    {
        $sample = (string) \file_get_contents(self::ROOT . '/tests/fixtures/sk-invoice.xml');
        $variants = Variants::load(self::ROOT . '/tools/oracle/corpus/variants.php');

        self::assertGreaterThan(40, \count($variants));
        foreach ($variants as $name => $edits) {
            $invoice = (new InvoiceReader())->read(Variants::apply($sample, $edits, $name))->invoice;
            self::assertSame('FV-2026/000123', $invoice->number, $name);
        }
    }

    public function testEveryGermanVariantAppliesToItsSampleAndStaysReadable(): void
    {
        $sample = (string) \file_get_contents(self::ROOT . '/tests/fixtures/de-xrechnung.xml');
        $variants = Variants::load(self::ROOT . '/tools/oracle/corpus/variants-de.php');

        self::assertGreaterThan(40, \count($variants));
        foreach ($variants as $name => $edits) {
            $invoice = (new InvoiceReader())->read(Variants::apply($sample, $edits, $name))->invoice;
            self::assertNotSame('', $invoice->number, $name);
        }
    }
}
