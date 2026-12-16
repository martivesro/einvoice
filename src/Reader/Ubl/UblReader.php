<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Ubl;

use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Xml\Query;

/**
 * Maps a UBL 2.1 Invoice or CreditNote element to the model.
 *
 * The two documents share everything but a few element names, which are
 * resolved once in the constructor.
 *
 * @internal use InvoiceReader
 */
final readonly class UblReader
{
    /** A note subject code (BT-21) in front of the note text, as "#AAI#text". */
    public const NOTE_SUBJECT_CODE = '/^#([A-Z]{3})#(.*\S.*)$/s';

    /**
     * BT-128 is the line's document reference with type code 130: the
     * official rules (BR-CL-07, PEPPOL-EN16931-R101) treat no other as the
     * line object identifier, so a reference without that code is not read.
     */
    private const LINE_OBJECT = "cac:DocumentReference[normalize-space(cbc:DocumentTypeCode) = '130']";

    private Query $q;
    private string $line;
    private string $quantity;
    private string $typeCode;

    public function __construct(
        \DOMDocument $document,
        private \DOMElement $root,
        Format $format,
    ) {
        $this->q = new Query($document, ['cbc' => UblNamespaces::CBC, 'cac' => UblNamespaces::CAC]);
        $creditNote = $format === Format::UblCreditNote;
        $this->line = $creditNote ? 'cac:CreditNoteLine' : 'cac:InvoiceLine';
        $this->quantity = $creditNote ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity';
        $this->typeCode = $creditNote ? 'cbc:CreditNoteTypeCode' : 'cbc:InvoiceTypeCode';
    }

    public function read(): Invoice
    {
        $q = $this->q;
        $r = $this->root;
        $currency = $q->string($r, 'cbc:DocumentCurrencyCode');
        [$notes, $noteSubjectCodes] = self::notes($q->strings($r, 'cbc:Note'));

        return new Invoice(
            seller: $this->party($q->element($r, 'cac:AccountingSupplierParty/cac:Party')),
            buyer: $this->party($q->element($r, 'cac:AccountingCustomerParty/cac:Party')),
            totals: $this->totals($currency),
            isCreditNote: $this->line === 'cac:CreditNoteLine',
            number: $q->string($r, 'cbc:ID'),
            issueDate: $q->date($r, 'cbc:IssueDate'),
            typeCode: $q->string($r, $this->typeCode),
            currency: $currency,
            taxCurrency: $q->string($r, 'cbc:TaxCurrencyCode'),
            dueDate: $q->date($r, 'cbc:DueDate'),
            taxPointDate: $q->date($r, 'cbc:TaxPointDate'),
            buyerReference: $q->string($r, 'cbc:BuyerReference'),
            orderReference: $q->string($r, 'cac:OrderReference/cbc:ID'),
            salesOrderReference: $q->string($r, 'cac:OrderReference/cbc:SalesOrderID'),
            contractReference: $q->string($r, 'cac:ContractDocumentReference/cbc:ID'),
            projectReference: $q->string($r, 'cac:ProjectReference/cbc:ID') ?? $this->creditNoteProjectReference(),
            accountingCost: $q->string($r, 'cbc:AccountingCost'),
            customizationId: $q->string($r, 'cbc:CustomizationID'),
            profileId: $q->string($r, 'cbc:ProfileID'),
            notes: $notes,
            payee: $q->element($r, 'cac:PayeeParty') === null ? null : $this->party($q->element($r, 'cac:PayeeParty')),
            delivery: $this->delivery(),
            period: $this->period($r),
            paymentMeans: \array_map($this->paymentMeans(...), $q->elements($r, 'cac:PaymentMeans')),
            paymentTerms: $q->string($r, 'cac:PaymentTerms/cbc:Note'),
            allowancesCharges: $this->allowancesCharges($r),
            vatBreakdown: $this->vatBreakdown($currency),
            lines: \array_map($this->line(...), $q->elements($r, $this->line)),
            precedingInvoices: $this->precedingInvoices(),
            attachments: \array_map($this->attachment(...), $this->attachmentElements()),
            taxRepresentative: $q->element($r, 'cac:TaxRepresentativeParty') === null
                ? null
                : $this->party($q->element($r, 'cac:TaxRepresentativeParty')),
            receivingAdviceReference: $q->string($r, 'cac:ReceiptDocumentReference/cbc:ID'),
            despatchAdviceReference: $q->string($r, 'cac:DespatchDocumentReference/cbc:ID'),
            tenderOrLotReference: $q->string($r, 'cac:OriginatorDocumentReference/cbc:ID'),
            noteSubjectCodes: $noteSubjectCodes,
        );
    }

    /**
     * UBL has no element for the note subject code (BT-21). The convention
     * the EN 16931 rules for UBL check (BR-CL-08), and that XRechnung and the
     * German Peppol rules use, puts it in front of the text: "#AAI#text". A
     * note that starts with a three-letter code between two "#" is read as
     * that code and the text after it; any other note, and a code with no text
     * after it, is kept as written.
     *
     * @param list<string> $raw
     *
     * @return array{list<string>, array<int, string>}
     */
    private static function notes(array $raw): array
    {
        $notes = [];
        $codes = [];
        foreach ($raw as $index => $note) {
            if (\preg_match(self::NOTE_SUBJECT_CODE, $note, $m) === 1) {
                $codes[$index] = $m[1];
                $note = $m[2];
            }
            $notes[] = $note;
        }

        return [$notes, $codes];
    }

    private function party(?\DOMElement $party): Party
    {
        if ($party === null) {
            return new Party();
        }
        $q = $this->q;

        $vatId = null;
        $taxRegistrationId = null;
        foreach ($q->elements($party, 'cac:PartyTaxScheme') as $scheme) {
            $id = $q->string($scheme, 'cbc:CompanyID');
            if ($id === null) {
                continue;
            }
            if (\strtoupper($q->string($scheme, 'cac:TaxScheme/cbc:ID') ?? 'VAT') === 'VAT') {
                $vatId ??= $id;
            } else {
                $taxRegistrationId ??= $id;
            }
        }

        $identifiers = [];
        foreach ($q->elements($party, 'cac:PartyIdentification/cbc:ID') as $id) {
            $identifier = self::identifier($id);
            if ($identifier !== null) {
                $identifiers[] = $identifier;
            }
        }

        $contact = $q->element($party, 'cac:Contact');

        return new Party(
            name: $q->string($party, 'cac:PartyLegalEntity/cbc:RegistrationName'),
            tradingName: $q->string($party, 'cac:PartyName/cbc:Name'),
            endpoint: self::identifier($q->element($party, 'cbc:EndpointID')),
            identifiers: $identifiers,
            legalId: self::identifier($q->element($party, 'cac:PartyLegalEntity/cbc:CompanyID')),
            vatId: $vatId,
            taxRegistrationId: $taxRegistrationId,
            legalForm: $q->string($party, 'cac:PartyLegalEntity/cbc:CompanyLegalForm'),
            address: $this->address($q->element($party, 'cac:PostalAddress')),
            contact: $contact === null ? null : new Contact(
                name: $q->string($contact, 'cbc:Name'),
                phone: $q->string($contact, 'cbc:Telephone'),
                email: $q->string($contact, 'cbc:ElectronicMail'),
            ),
        );
    }

    private static function identifier(?\DOMElement $element): ?Identifier
    {
        if ($element === null) {
            return null;
        }
        $value = \trim($element->textContent);
        if ($value === '') {
            return null;
        }
        $scheme = \trim($element->getAttribute('schemeID'));

        return new Identifier($value, $scheme === '' ? null : $scheme);
    }

    private function address(?\DOMElement $address): ?Address
    {
        if ($address === null) {
            return null;
        }
        $q = $this->q;

        return new Address(
            street: $q->string($address, 'cbc:StreetName'),
            additionalStreet: $q->string($address, 'cbc:AdditionalStreetName'),
            city: $q->string($address, 'cbc:CityName'),
            postalCode: $q->string($address, 'cbc:PostalZone'),
            subdivision: $q->string($address, 'cbc:CountrySubentity'),
            countryCode: $q->string($address, 'cac:Country/cbc:IdentificationCode'),
            lines: $q->strings($address, 'cac:AddressLine/cbc:Line'),
        );
    }

    private function delivery(): ?Delivery
    {
        $delivery = $this->q->element($this->root, 'cac:Delivery');
        if ($delivery === null) {
            return null;
        }
        $q = $this->q;

        return new Delivery(
            date: $q->date($delivery, 'cbc:ActualDeliveryDate'),
            locationId: self::identifier($q->element($delivery, 'cac:DeliveryLocation/cbc:ID')),
            address: $this->address($q->element($delivery, 'cac:DeliveryLocation/cac:Address')),
            partyName: $q->string($delivery, 'cac:DeliveryParty/cac:PartyName/cbc:Name'),
        );
    }

    private function period(\DOMElement $context): ?Period
    {
        $period = $this->q->element($context, 'cac:InvoicePeriod');

        return $period === null ? null : new Period(
            start: $this->q->date($period, 'cbc:StartDate'),
            end: $this->q->date($period, 'cbc:EndDate'),
            descriptionCode: $this->q->string($period, 'cbc:DescriptionCode'),
        );
    }

    private function paymentMeans(\DOMElement $means): PaymentMeans
    {
        $q = $this->q;
        $accountId = $q->string($means, 'cac:PayeeFinancialAccount/cbc:ID');

        return new PaymentMeans(
            code: $q->string($means, 'cbc:PaymentMeansCode'),
            description: $q->attribute($means, 'cbc:PaymentMeansCode', 'name'),
            remittance: $q->string($means, 'cbc:PaymentID'),
            account: $accountId === null ? null : new BankAccount(
                id: $accountId,
                name: $q->string($means, 'cac:PayeeFinancialAccount/cbc:Name'),
                institutionId: $q->string($means, 'cac:PayeeFinancialAccount/cac:FinancialInstitutionBranch/cbc:ID'),
            ),
            mandateId: $q->string($means, 'cac:PaymentMandate/cbc:ID'),
            debitedAccountId: $q->string($means, 'cac:PaymentMandate/cac:PayerFinancialAccount/cbc:ID'),
            dueDate: $q->date($means, 'cbc:PaymentDueDate'),
            cardNumber: $q->string($means, 'cac:CardAccount/cbc:PrimaryAccountNumberID'),
            cardNetworkId: $q->string($means, 'cac:CardAccount/cbc:NetworkID'),
            cardHolderName: $q->string($means, 'cac:CardAccount/cbc:HolderName'),
        );
    }

    /** @return list<AllowanceCharge> */
    private function allowancesCharges(\DOMElement $context): array
    {
        $q = $this->q;
        return \array_map($this->allowanceCharge(...), $q->elements($context, 'cac:AllowanceCharge'));
    }

    private function allowanceCharge(\DOMElement $element): AllowanceCharge
    {
        $q = $this->q;

        return new AllowanceCharge(
            isCharge: $q->bool($element, 'cbc:ChargeIndicator') ?? false,
            amount: $q->decimal($element, 'cbc:Amount'),
            baseAmount: $q->decimal($element, 'cbc:BaseAmount'),
            percentage: $q->decimal($element, 'cbc:MultiplierFactorNumeric'),
            reasonCode: $q->string($element, 'cbc:AllowanceChargeReasonCode'),
            reason: $q->string($element, 'cbc:AllowanceChargeReason'),
            vatCategory: $q->string($element, 'cac:TaxCategory/cbc:ID'),
            vatRate: $q->decimal($element, 'cac:TaxCategory/cbc:Percent'),
        );
    }

    /**
     * A document may carry two TaxTotal elements: one in the document currency
     * (with the breakdown) and one in the tax accounting currency (a bare
     * amount). They are told apart by the currency of the amount, and when
     * that does not settle it, by which one has the breakdown.
     *
     * @return array{document: ?\DOMElement, taxCurrency: ?\DOMElement}
     */
    private function taxTotals(?string $currency): array
    {
        $q = $this->q;
        $totals = $q->elements($this->root, 'cac:TaxTotal');
        $document = null;
        $other = null;
        foreach ($totals as $total) {
            $amountCurrency = $q->attribute($total, 'cbc:TaxAmount', 'currencyID');
            $hasBreakdown = $q->element($total, 'cac:TaxSubtotal') !== null;
            $isDocument = $currency !== null && $amountCurrency !== null
                ? $amountCurrency === $currency
                : $hasBreakdown;
            if ($isDocument && $document === null) {
                $document = $total;
            } elseif (!$isDocument && $other === null) {
                $other = $total;
            }
        }
        // Two totals in the same currency, or none matching: fall back to order.
        $document ??= $totals[0] ?? null;
        if ($other === $document) {
            $other = null;
        }

        return ['document' => $document, 'taxCurrency' => $other];
    }

    private function totals(?string $currency): Totals
    {
        $q = $this->q;
        $taxTotals = $this->taxTotals($currency);
        $legal = $q->element($this->root, 'cac:LegalMonetaryTotal');
        $amount = static fn(string $name) => $legal === null ? null : $q->decimal($legal, $name);

        return new Totals(
            lineNetAmount: $amount('cbc:LineExtensionAmount'),
            allowances: $amount('cbc:AllowanceTotalAmount'),
            charges: $amount('cbc:ChargeTotalAmount'),
            taxExclusive: $amount('cbc:TaxExclusiveAmount'),
            taxAmount: $taxTotals['document'] === null ? null : $q->decimal($taxTotals['document'], 'cbc:TaxAmount'),
            taxAmountInTaxCurrency: $taxTotals['taxCurrency'] === null
                ? null
                : $q->decimal($taxTotals['taxCurrency'], 'cbc:TaxAmount'),
            taxInclusive: $amount('cbc:TaxInclusiveAmount'),
            prepaid: $amount('cbc:PrepaidAmount'),
            rounding: $amount('cbc:PayableRoundingAmount'),
            payable: $amount('cbc:PayableAmount'),
        );
    }

    /**
     * The breakdown rows of the document's VAT total first, then any rows a
     * second VAT total carries (which is not allowed, but the rules that count
     * rows must see them, as the official rules do).
     *
     * @return list<VatSubtotal>
     */
    private function vatBreakdown(?string $currency): array
    {
        $q = $this->q;
        $total = $this->taxTotals($currency)['document'];
        if ($total === null) {
            return [];
        }
        $others = \array_filter($q->elements($this->root, 'cac:TaxTotal'), static fn(\DOMElement $t): bool => $t !== $total);
        $result = [];
        foreach ([$total, ...$others] as $taxTotal) {
            foreach ($q->elements($taxTotal, 'cac:TaxSubtotal') as $subtotal) {
                $result[] = new VatSubtotal(
                    category: $q->string($subtotal, 'cac:TaxCategory/cbc:ID'),
                    rate: $q->decimal($subtotal, 'cac:TaxCategory/cbc:Percent'),
                    taxableAmount: $q->decimal($subtotal, 'cbc:TaxableAmount'),
                    taxAmount: $q->decimal($subtotal, 'cbc:TaxAmount'),
                    exemptionReasonCode: $q->string($subtotal, 'cac:TaxCategory/cbc:TaxExemptionReasonCode'),
                    exemptionReason: $q->string($subtotal, 'cac:TaxCategory/cbc:TaxExemptionReason'),
                );
            }
        }

        return $result;
    }

    private function line(\DOMElement $line): InvoiceLine
    {
        $q = $this->q;
        $priceAllowanceCharge = $q->element($line, 'cac:Price/cac:AllowanceCharge');
        $object = $q->element($line, self::LINE_OBJECT);
        $classifications = [];
        foreach ($q->elements($line, 'cac:Item/cac:CommodityClassification/cbc:ItemClassificationCode') as $code) {
            $value = \trim($code->textContent);
            if ($value !== '') {
                $listId = \trim($code->getAttribute('listID'));
                $listVersionId = \trim($code->getAttribute('listVersionID'));
                $classifications[] = new Identifier($value, $listId === '' ? null : $listId, $listVersionId === '' ? null : $listVersionId);
            }
        }
        $attributes = [];
        foreach ($q->elements($line, 'cac:Item/cac:AdditionalItemProperty') as $property) {
            $attributes[] = new ItemAttribute($q->string($property, 'cbc:Name'), $q->string($property, 'cbc:Value'));
        }

        return new InvoiceLine(
            id: $q->string($line, 'cbc:ID'),
            note: $q->string($line, 'cbc:Note'),
            quantity: $q->decimal($line, $this->quantity),
            unitCode: $q->attribute($line, $this->quantity, 'unitCode'),
            netAmount: $q->decimal($line, 'cbc:LineExtensionAmount'),
            itemName: $q->string($line, 'cac:Item/cbc:Name'),
            itemDescription: $q->string($line, 'cac:Item/cbc:Description'),
            sellerItemId: $q->string($line, 'cac:Item/cac:SellersItemIdentification/cbc:ID'),
            buyerItemId: $q->string($line, 'cac:Item/cac:BuyersItemIdentification/cbc:ID'),
            standardItemId: self::identifier($q->element($line, 'cac:Item/cac:StandardItemIdentification/cbc:ID')),
            vatCategory: $q->string($line, 'cac:Item/cac:ClassifiedTaxCategory/cbc:ID'),
            vatRate: $q->decimal($line, 'cac:Item/cac:ClassifiedTaxCategory/cbc:Percent'),
            unitPrice: $q->decimal($line, 'cac:Price/cbc:PriceAmount'),
            priceBaseQuantity: $q->decimal($line, 'cac:Price/cbc:BaseQuantity'),
            period: $this->period($line),
            allowancesCharges: $this->allowancesCharges($line),
            accountingCost: $q->string($line, 'cbc:AccountingCost'),
            orderLineReference: $q->string($line, 'cac:OrderLineReference/cbc:LineID'),
            priceAllowanceCharge: $priceAllowanceCharge === null ? null : $this->allowanceCharge($priceAllowanceCharge),
            priceBaseQuantityUnitCode: $q->attribute($line, 'cac:Price/cbc:BaseQuantity', 'unitCode'),
            classifications: $classifications,
            originCountry: $q->string($line, 'cac:Item/cac:OriginCountry/cbc:IdentificationCode'),
            attributes: $attributes,
            objectId: $object === null ? null : $q->string($object, 'cbc:ID'),
            objectIdScheme: $object === null ? null : $q->attribute($object, 'cbc:ID', 'schemeID'),
        );
    }

    /** @return list<DocumentReference> */
    private function precedingInvoices(): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->root, 'cac:BillingReference/cac:InvoiceDocumentReference') as $reference) {
            $number = $q->string($reference, 'cbc:ID');
            if ($number !== null) {
                $result[] = new DocumentReference($number, $q->date($reference, 'cbc:IssueDate'));
            }
        }

        return $result;
    }

    private function attachment(\DOMElement $reference): Attachment
    {
        $q = $this->q;
        $binary = $q->element($reference, 'cac:Attachment/cbc:EmbeddedDocumentBinaryObject');
        $attribute = static function (string $name) use ($binary): ?string {
            $value = $binary === null ? '' : \trim($binary->getAttribute($name));

            return $value === '' ? null : $value;
        };

        return new Attachment(
            id: $q->string($reference, 'cbc:ID'),
            description: $q->string($reference, 'cbc:DocumentDescription'),
            filename: $attribute('filename'),
            mimeCode: $attribute('mimeCode'),
            externalUri: $q->string($reference, 'cac:Attachment/cac:ExternalReference/cbc:URI'),
            base64: $binary === null ? null : $binary->textContent,
            typeCode: $q->string($reference, 'cbc:DocumentTypeCode'),
            idScheme: $q->attribute($reference, 'cbc:ID', 'schemeID'),
        );
    }

    /**
     * A UBL CreditNote has no ProjectReference element: Peppol carries the
     * project reference (BT-11) as an additional document reference with type
     * code 50 instead.
     */
    private function creditNoteProjectReference(): ?string
    {
        $reference = $this->projectReferenceElement();

        return $reference === null ? null : $this->q->string($reference, 'cbc:ID');
    }

    private function projectReferenceElement(): ?\DOMElement
    {
        if ($this->line !== 'cac:CreditNoteLine') {
            return null;
        }

        return $this->q->element($this->root, "cac:AdditionalDocumentReference[normalize-space(cbc:DocumentTypeCode) = '50']");
    }

    /**
     * Every additional document reference but the one read as a credit note's
     * project reference, which is not a supporting document.
     *
     * @return list<\DOMElement>
     */
    private function attachmentElements(): array
    {
        $project = $this->projectReferenceElement();

        return \array_values(\array_filter(
            $this->q->elements($this->root, 'cac:AdditionalDocumentReference'),
            static fn(\DOMElement $reference): bool => $project === null || !$reference->isSameNode($project),
        ));
    }
}
