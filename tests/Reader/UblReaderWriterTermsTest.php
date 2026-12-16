<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Reader;

use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Terms the reader learned so that writing a document back loses nothing:
 * the card network and holder, the type code and scheme of an additional
 * document reference (BT-18), a credit note's project reference, the
 * receiving and despatch advice and tender references (BT-15 to BT-17), the
 * note subject code (BT-21), the line object identifier (BT-128) and the
 * version of an item classification list (BT-158-2).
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

    /** @return iterable<string, array{string}> */
    public static function roots(): iterable
    {
        yield 'invoice' => ['Invoice'];
        yield 'credit note' => ['CreditNote'];
    }

    #[DataProvider('roots')]
    public function testReadsTheReceivingDespatchAndTenderReferences(string $root): void
    {
        $invoice = (new InvoiceReader())->read(self::document($root, <<<'XML'
            <cac:DespatchDocumentReference><cbc:ID>DL-1</cbc:ID></cac:DespatchDocumentReference>
            <cac:ReceiptDocumentReference><cbc:ID>PR-1</cbc:ID></cac:ReceiptDocumentReference>
            <cac:OriginatorDocumentReference><cbc:ID>LOT-2</cbc:ID></cac:OriginatorDocumentReference>
            XML))->invoice;

        self::assertSame('PR-1', $invoice->receivingAdviceReference);
        self::assertSame('DL-1', $invoice->despatchAdviceReference);
        self::assertSame('LOT-2', $invoice->tenderOrLotReference);
        self::assertSame([], $invoice->attachments);
    }

    /** @return iterable<string, array{string, string, ?string}> */
    public static function notes(): iterable
    {
        yield 'a subject code in front of the text' => ['#AAI#Všeobecná informácia.', 'Všeobecná informácia.', 'AAI'];
        yield 'a code the rules will reject is still read' => ['#XYZ#Text', 'Text', 'XYZ'];
        yield 'the text keeps its own hash signs and line breaks' => ["#ADU#Prvý #riadok#\nDruhý", "Prvý #riadok#\nDruhý", 'ADU'];
        yield 'no code' => ['Ďakujeme za objednávku.', 'Ďakujeme za objednávku.', null];
        yield 'lower case is not a code' => ['#aai#Text', '#aai#Text', null];
        yield 'two letters are not a code' => ['#AB#Text', '#AB#Text', null];
        yield 'a code must come first' => ['Text #AAI# text', 'Text #AAI# text', null];
        yield 'a code without text is kept as written' => ['#AAI#', '#AAI#', null];
        yield 'an empty pair of hash signs' => ['##Text', '##Text', null];
    }

    #[DataProvider('notes')]
    public function testReadsANoteSubjectCodeFromTheFrontOfTheNote(string $written, string $note, ?string $code): void
    {
        $invoice = (new InvoiceReader())->read(self::document('Invoice', '<cbc:Note>' . \htmlspecialchars($written) . '</cbc:Note>'))->invoice;

        self::assertSame([$note], $invoice->notes);
        self::assertSame($code, $invoice->noteSubjectCode(0));
        self::assertSame($code === null ? [] : [0 => $code], $invoice->noteSubjectCodes);
    }

    public function testReadsTheLineObjectIdentifierOnlyFromADocumentReferenceWithTypeCode130(): void
    {
        $invoice = (new InvoiceReader())->read(self::document('Invoice', <<<'XML'
            <cac:InvoiceLine>
              <cbc:ID>1</cbc:ID>
              <cac:DocumentReference><cbc:ID>Other</cbc:ID><cbc:DocumentTypeCode>916</cbc:DocumentTypeCode></cac:DocumentReference>
              <cac:DocumentReference><cbc:ID schemeID="AWV">MP-7</cbc:ID><cbc:DocumentTypeCode>130</cbc:DocumentTypeCode></cac:DocumentReference>
            </cac:InvoiceLine>
            <cac:InvoiceLine>
              <cbc:ID>2</cbc:ID>
              <cac:DocumentReference><cbc:ID>Other</cbc:ID><cbc:DocumentTypeCode>916</cbc:DocumentTypeCode></cac:DocumentReference>
            </cac:InvoiceLine>
            <cac:InvoiceLine>
              <cbc:ID>3</cbc:ID>
              <cac:DocumentReference><cbc:ID schemeID="XXA"/><cbc:DocumentTypeCode>130</cbc:DocumentTypeCode></cac:DocumentReference>
            </cac:InvoiceLine>
            <cac:InvoiceLine>
              <cbc:ID>4</cbc:ID>
              <cac:DocumentReference><cbc:ID>Object2</cbc:ID></cac:DocumentReference>
            </cac:InvoiceLine>
            XML))->invoice;

        // Line 4 has no type code: the official rules do not treat it as an object identifier (BR-CL-07), nor do we.
        self::assertSame(['MP-7', null, null, null], \array_map(static fn($l): ?string => $l->objectId, $invoice->lines));
        // The scheme is kept without its identifier, as for BT-18, so BR-CL-07 can still check it.
        self::assertSame(['AWV', null, 'XXA', null], \array_map(static fn($l): ?string => $l->objectIdScheme, $invoice->lines));
    }

    public function testReadsTheVersionOfAnItemClassificationList(): void
    {
        $invoice = (new InvoiceReader())->read(self::document('CreditNote', <<<'XML'
            <cac:CreditNoteLine>
              <cac:Item>
                <cac:CommodityClassification><cbc:ItemClassificationCode listID="STI" listVersionID="2.1">86111</cbc:ItemClassificationCode></cac:CommodityClassification>
                <cac:CommodityClassification><cbc:ItemClassificationCode listID="HS" listVersionID=" ">8541</cbc:ItemClassificationCode></cac:CommodityClassification>
              </cac:Item>
            </cac:CreditNoteLine>
            XML))->invoice;

        self::assertEquals(
            [new Identifier('86111', 'STI', '2.1'), new Identifier('8541', 'HS')],
            $invoice->lines[0]->classifications,
        );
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
