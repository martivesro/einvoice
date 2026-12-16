<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\EnterpriseNumber;
use Martive\EInvoice\Country\Be\StructuredCommunication;
use Martive\EInvoice\Country\Be\VatNumber;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Tools\Oracle\Variants;
use Martive\EInvoice\Validation\Validator;
use Martive\EInvoice\Writer\InvoiceWriter;
use PHPUnit\Framework\TestCase;

/** The Belgian fixtures, the builder scenarios written as UBL, and the oracle's Belgian variants. */
final class BelgianDocumentsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testReadsTheBelgianIdentifiersAndThePaymentReferenceFromTheFixture(): void
    {
        $invoice = (new InvoiceReader())->read((string) \file_get_contents(self::ROOT . '/tests/fixtures/be-invoice.xml'))->invoice;

        $endpoint = $invoice->seller->endpoint;
        self::assertNotNull($endpoint);
        self::assertSame('0208', $endpoint->scheme);
        self::assertSame('0987.654.394', EnterpriseNumber::fromString($endpoint->value)->formatted());
        self::assertSame('0111111124', VatNumber::fromString((string) $invoice->buyer->vatId)->enterpriseNumber->digits);
        self::assertSame('+++202/6000/41723+++', StructuredCommunication::fromInvoice($invoice)?->formatted());
    }

    public function testTheStructuredCommunicationSurvivesWritingAndReading(): void
    {
        $built = BelgianInvoices::domestic();
        $xml = (new InvoiceWriter())->write($built);
        $read = (new InvoiceReader())->read($xml)->invoice;

        self::assertStringContainsString('<cbc:PaymentID>202600041723</cbc:PaymentID>', $xml);
        self::assertStringContainsString('<cbc:EndpointID schemeID="0208">0987654394</cbc:EndpointID>', $xml);
        self::assertSame('202600041723', StructuredCommunication::fromInvoice($read)?->digits);
        self::assertTrue(Validator::default()->validate($read)->isValid());
    }

    public function testEveryBelgianOracleVariantAppliesToItsSampleAndStaysReadable(): void
    {
        $sample = (string) \file_get_contents(self::ROOT . '/tests/fixtures/be-invoice.xml');
        $variants = Variants::load(self::ROOT . '/tools/oracle/corpus/variants-be.php');

        self::assertGreaterThan(10, \count($variants));
        foreach ($variants as $name => $edits) {
            $invoice = (new InvoiceReader())->read(Variants::apply($sample, $edits, $name))->invoice;
            self::assertSame('F2026-000417', $invoice->number, $name);
        }
    }
}
