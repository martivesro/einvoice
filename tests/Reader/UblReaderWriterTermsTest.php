<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader;

use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\TestCase;

/**
 * Terms the reader learned so that writing a document back loses nothing:
 * the card network and holder, the type code and scheme of an additional
 * document reference (BT-18), and a credit note's project reference.
 */
final class UblReaderWriterTermsTest extends TestCase
{
    public function testReadsTheCardNetworkAndHolderName(): void
    {
        $invoice = (new InvoiceReader())->read(self::document('Invoice', <<<'XML'
            <cac:PaymentMeans>
              <cbc:PaymentMeansCode>48</cbc:PaymentMeansCode>
              <cac:CardAccount>
                <cbc:PrimaryAccountNumberID>1234</cbc:PrimaryAccountNumberID>
                <cbc:NetworkID>VISA</cbc:NetworkID>
                <cbc:HolderName>J. Vzorová</cbc:HolderName>
              </cac:CardAccount>
            </cac:PaymentMeans>
            XML))->invoice;

        self::assertSame('1234', $invoice->paymentMeans[0]->cardNumber);
        self::assertSame('VISA', $invoice->paymentMeans[0]->cardNetworkId);
        self::assertSame('J. Vzorová', $invoice->paymentMeans[0]->cardHolderName);
    }

    public function testReadsTheTypeCodeAndSchemeOfAnInvoicedObjectIdentifier(): void
    {
        $invoice = (new InvoiceReader())->read(self::document('Invoice', <<<'XML'
            <cac:AdditionalDocumentReference>
              <cbc:ID schemeID="ABT">DR35141</cbc:ID>
              <cbc:DocumentTypeCode>130</cbc:DocumentTypeCode>
            </cac:AdditionalDocumentReference>
            <cac:AdditionalDocumentReference>
              <cbc:ID>Timesheet</cbc:ID>
            </cac:AdditionalDocumentReference>
            XML))->invoice;

        self::assertSame(['DR35141', 'Timesheet'], \array_map(static fn($a): ?string => $a->id, $invoice->attachments));
        self::assertSame('130', $invoice->attachments[0]->typeCode);
        self::assertSame('ABT', $invoice->attachments[0]->idScheme);
        self::assertNull($invoice->attachments[1]->typeCode);
        self::assertNull($invoice->attachments[1]->idScheme);
    }

    public function testReadsTheProjectReferenceOfACreditNoteFromItsDocumentReference(): void
    {
        $note = (new InvoiceReader())->read(self::document('CreditNote', <<<'XML'
            <cac:AdditionalDocumentReference>
              <cbc:ID>Timesheet</cbc:ID>
            </cac:AdditionalDocumentReference>
            <cac:AdditionalDocumentReference>
              <cbc:ID>PRJ-9</cbc:ID>
              <cbc:DocumentTypeCode>50</cbc:DocumentTypeCode>
            </cac:AdditionalDocumentReference>
            XML))->invoice;

        self::assertSame('PRJ-9', $note->projectReference);
        self::assertSame(['Timesheet'], \array_map(static fn($a): ?string => $a->id, $note->attachments));
    }

    public function testAnInvoiceKeepsReadingItsProjectReferenceFromProjectReference(): void
    {
        $invoice = (new InvoiceReader())->read(self::document('Invoice', <<<'XML'
            <cac:AdditionalDocumentReference>
              <cbc:ID>Other</cbc:ID>
              <cbc:DocumentTypeCode>50</cbc:DocumentTypeCode>
            </cac:AdditionalDocumentReference>
            <cac:ProjectReference><cbc:ID>PRJ-1</cbc:ID></cac:ProjectReference>
            XML))->invoice;

        self::assertSame('PRJ-1', $invoice->projectReference);
        self::assertCount(1, $invoice->attachments);
    }

    private static function document(string $root, string $content): string
    {
        $namespace = $root === 'CreditNote'
            ? 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2'
            : 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';

        return \sprintf(
            '<%s xmlns="%s" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
            . ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">%s</%s>',
            $root,
            $namespace,
            $content,
            $root,
        );
    }
}
