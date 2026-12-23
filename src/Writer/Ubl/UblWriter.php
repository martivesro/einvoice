<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Ubl;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\UnwritableInvoiceException;
use Martive\EInvoice\Format;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Reader\Ubl\UblNamespaces;
use Martive\EInvoice\Reader\Ubl\UblReader;
use Martive\EInvoice\Validation\Support\Amounts;

/**
 * Maps the model to a UBL 2.1 Invoice or CreditNote, the mirror image of
 * UblReader.
 *
 * UBL content models are sequences, so every element is written in the order
 * of the UBL 2.1 schema, as the Peppol BIS Billing 3.0 syntax trees list it.
 * Invoice and CreditNote differ in a few names and places: the type code and
 * tax point date swap places, the line and quantity names differ, the due
 * date lives on the payment means and the project reference is a document
 * reference with type code 50.
 *
 * The writer writes what the model holds and nothing else. A null or blank
 * term is omitted and an element left without content is removed, so the
 * output never has empty elements. The only values it adds are the ones the
 * syntax itself wraps around a term: the currency of an amount, the "VAT" tax
 * scheme of a tax category or VAT identifier, "TAX" as the scheme of another
 * tax registration, "130" as the type code of a line object identifier
 * (BT-128), "#CODE#" in front of a note with a subject code (BT-21), "NA"
 * as the purchase order number when only a sales order is referenced, as
 * Peppol prescribes, and "NA" as the card network of a card without one
 * (Peppol's value for this element without a business term). It derives
 * two values EN 16931 defines from others: the VAT total (BT-110) as the sum
 * of the breakdown, and a price discount (BT-147) as gross minus net price
 * (BT-148 - BT-146) when only the gross price is given, because UBL has no
 * gross price without a discount amount. A term the syntax has no place
 * for throws UnwritableInvoiceException rather than being dropped.
 *
 * An incomplete model is written as it is, like every other missing term:
 * an invoice without lines (BR-16, e.g. Factur-X MINIMUM or BASIC WL) has no
 * cac:InvoiceLine, a payment means without a code (BR-49) no
 * cbc:PaymentMeansCode. Such a document is not valid UBL, and the validator
 * reports the missing term; no line or code is invented.
 *
 * @internal use InvoiceWriter
 */
final readonly class UblWriter
{
    /** The type code Peppol gives a credit note's project reference (BT-11). */
    private const PROJECT_REFERENCE_TYPE = '50';

    /** The document type code that marks a line's document reference as its object identifier (BT-128). */
    private const OBJECT_TYPE = '130';

    /** What Peppol tells a sales-order-only reference to put in the mandatory purchase order number. */
    private const NO_PURCHASE_ORDER = 'NA';

    /**
     * UBL requires a card network next to a card; Peppol calls it a syntax
     * element without a business term and gives "NA" as its value. Written
     * when the model has a card but no network, as read from CII.
     */
    private const NO_CARD_NETWORK = 'NA';

    /** A tax registration that is not a VAT identifier (BT-32) needs a tax scheme other than VAT. */
    private const OTHER_TAX_SCHEME = 'TAX';

    private ?string $currency;

    private function __construct(
        private Invoice $invoice,
        private bool $creditNote,
        private \DOMDocument $document,
    ) {
        $this->currency = $invoice->currency;
    }

    /**
     * @throws UnwritableInvoiceException the invoice holds a term the format has no place for
     */
    public static function toDocument(Invoice $invoice, Format $format): \DOMDocument
    {
        // Exhaustive on purpose: a format added later makes static analysis
        // point here. Formats that can only be read are refused by name.
        $creditNote = match ($format) {
            Format::UblInvoice => false,
            Format::UblCreditNote => true,
            Format::Cii, Format::Isdoc => throw new UnwritableInvoiceException(\sprintf(
                'Writing %s is not supported; only UBL invoices and credit notes can be written.',
                $format->value,
            )),
        };
        $document = new \DOMDocument('1.0', 'UTF-8');
        (new self($invoice, $creditNote, $document))->build();

        return $document;
    }

    private function build(): void
    {
        $invoice = $this->invoice;
        $root = $this->document->createElementNS(
            $this->creditNote ? UblNamespaces::CREDIT_NOTE : UblNamespaces::INVOICE,
            $this->creditNote ? 'CreditNote' : 'Invoice',
        );
        $this->document->appendChild($root);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cac', UblNamespaces::CAC);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:cbc', UblNamespaces::CBC);

        $this->text($root, 'cbc:CustomizationID', $invoice->customizationId);
        $this->text($root, 'cbc:ProfileID', $invoice->profileId);
        $this->text($root, 'cbc:ID', $invoice->number);
        $this->date($root, 'cbc:IssueDate', $invoice->issueDate);
        if ($this->creditNote) {
            if ($invoice->dueDate !== null) {
                throw new UnwritableInvoiceException(
                    'A UBL CreditNote has no due date on the document level; give the due date (BT-9) on the payment means (PaymentMeans::$dueDate).',
                );
            }
            $this->date($root, 'cbc:TaxPointDate', $invoice->taxPointDate);
            $this->text($root, 'cbc:CreditNoteTypeCode', $invoice->typeCode);
            $this->notes($root);
        } else {
            $this->date($root, 'cbc:DueDate', $invoice->dueDate);
            $this->text($root, 'cbc:InvoiceTypeCode', $invoice->typeCode);
            $this->notes($root);
            $this->date($root, 'cbc:TaxPointDate', $invoice->taxPointDate);
        }
        $this->text($root, 'cbc:DocumentCurrencyCode', $invoice->currency);
        $this->text($root, 'cbc:TaxCurrencyCode', $invoice->taxCurrency);
        $this->text($root, 'cbc:AccountingCost', $invoice->accountingCost);
        $this->text($root, 'cbc:BuyerReference', $invoice->buyerReference);
        $this->period($root, $invoice->period);
        $this->orderReference($root);
        foreach ($invoice->precedingInvoices as $preceding) {
            $this->group($root, 'cac:BillingReference', function (\DOMElement $billing) use ($preceding): void {
                $this->group($billing, 'cac:InvoiceDocumentReference', function (\DOMElement $reference) use ($preceding): void {
                    $this->text($reference, 'cbc:ID', $preceding->number);
                    $this->date($reference, 'cbc:IssueDate', $preceding->issueDate);
                });
            });
        }
        $this->reference($root, 'cac:DespatchDocumentReference', $invoice->despatchAdviceReference);
        $this->reference($root, 'cac:ReceiptDocumentReference', $invoice->receivingAdviceReference);
        if (!$this->creditNote) {
            $this->reference($root, 'cac:OriginatorDocumentReference', $invoice->tenderOrLotReference);
        }
        $this->reference($root, 'cac:ContractDocumentReference', $invoice->contractReference);
        if ($this->creditNote && self::filled($invoice->projectReference)) {
            $this->group($root, 'cac:AdditionalDocumentReference', function (\DOMElement $reference) use ($invoice): void {
                $this->text($reference, 'cbc:ID', $invoice->projectReference);
                $this->text($reference, 'cbc:DocumentTypeCode', self::PROJECT_REFERENCE_TYPE);
            });
        }
        foreach ($invoice->attachments as $attachment) {
            $this->attachment($root, $attachment);
        }
        if ($this->creditNote) {
            $this->reference($root, 'cac:OriginatorDocumentReference', $invoice->tenderOrLotReference);
        } else {
            $this->reference($root, 'cac:ProjectReference', $invoice->projectReference);
        }
        $this->group($root, 'cac:AccountingSupplierParty', fn(\DOMElement $e) => $this->party($e, 'cac:Party', $invoice->seller));
        $this->group($root, 'cac:AccountingCustomerParty', fn(\DOMElement $e) => $this->party($e, 'cac:Party', $invoice->buyer));
        $this->party($root, 'cac:PayeeParty', $invoice->payee);
        $this->party($root, 'cac:TaxRepresentativeParty', $invoice->taxRepresentative);
        $this->delivery($root);
        foreach ($invoice->paymentMeans as $means) {
            $this->paymentMeans($root, $means);
        }
        $this->group($root, 'cac:PaymentTerms', fn(\DOMElement $e) => $this->text($e, 'cbc:Note', $invoice->paymentTerms));
        foreach ($invoice->allowancesCharges as $allowanceCharge) {
            $this->allowanceCharge($root, 'cac:AllowanceCharge', $allowanceCharge);
        }
        $this->taxTotals($root);
        $this->legalMonetaryTotal($root);
        foreach ($invoice->lines as $line) {
            $this->line($root, $line);
        }
    }

    /**
     * BT-22 with its subject code (BT-21). UBL has no element for the code;
     * it goes in front of the text as "#CODE#", the form the EN 16931 rules
     * for UBL check (BR-CL-08) and the reader reads back.
     */
    private function notes(\DOMElement $root): void
    {
        $notes = $this->invoice->notes;
        foreach ($this->invoice->noteSubjectCodes as $index => $code) {
            if (!\array_key_exists($index, $notes)) {
                throw new UnwritableInvoiceException(\sprintf(
                    'The note subject code (BT-21) "%s" belongs to note %d, which does not exist; UBL carries the code inside the note text (BT-22).',
                    $code,
                    $index,
                ));
            }
        }
        foreach ($notes as $index => $note) {
            $code = $this->invoice->noteSubjectCode($index);
            if ($code !== null && self::filled($note)) {
                $prefixed = '#' . $code . '#' . $note;
                if (\preg_match(UblReader::NOTE_SUBJECT_CODE, $prefixed) !== 1) {
                    throw new UnwritableInvoiceException(\sprintf(
                        'The note subject code (BT-21) "%s" cannot be written: UBL carries it in front of the note text as "#CODE#", which takes three capital letters, as UNTDID 4451 codes are.',
                        $code,
                    ));
                }
                $note = $prefixed;
            }
            $this->text($root, 'cbc:Note', $note);
        }
    }

    private function orderReference(\DOMElement $root): void
    {
        $order = $this->invoice->orderReference;
        $salesOrder = $this->invoice->salesOrderReference;
        $this->group($root, 'cac:OrderReference', function (\DOMElement $reference) use ($order, $salesOrder): void {
            $this->text($reference, 'cbc:ID', self::filled($order) || !self::filled($salesOrder) ? $order : self::NO_PURCHASE_ORDER);
            $this->text($reference, 'cbc:SalesOrderID', $salesOrder);
        });
    }

    private function reference(\DOMElement $parent, string $name, ?string $id): void
    {
        $this->group($parent, $name, fn(\DOMElement $e) => $this->text($e, 'cbc:ID', $id));
    }

    private function attachment(\DOMElement $root, Attachment $attachment): void
    {
        $this->group($root, 'cac:AdditionalDocumentReference', function (\DOMElement $reference) use ($attachment): void {
            $this->text($reference, 'cbc:ID', $attachment->id, ['schemeID' => $attachment->idScheme]);
            $this->text($reference, 'cbc:DocumentTypeCode', $attachment->typeCode);
            $this->text($reference, 'cbc:DocumentDescription', $attachment->description);
            $this->group($reference, 'cac:Attachment', function (\DOMElement $element) use ($attachment): void {
                $this->text(
                    $element,
                    'cbc:EmbeddedDocumentBinaryObject',
                    $attachment->encodedContent(),
                    ['mimeCode' => $attachment->mimeCode, 'filename' => $attachment->filename],
                );
                $this->group($element, 'cac:ExternalReference', fn(\DOMElement $e) => $this->text($e, 'cbc:URI', $attachment->externalUri));
            });
        });
    }

    /**
     * Every role (seller, buyer, payee, tax representative) is written with the
     * same Party structure; the model only holds what the document held, so
     * nothing a role does not use appears.
     */
    private function party(\DOMElement $parent, string $name, ?Party $party): void
    {
        if ($party === null) {
            return;
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($party): void {
            $this->identifier($element, 'cbc:EndpointID', $party->endpoint);
            foreach ($party->identifiers as $identifier) {
                $this->group($element, 'cac:PartyIdentification', fn(\DOMElement $e) => $this->identifier($e, 'cbc:ID', $identifier));
            }
            $this->group($element, 'cac:PartyName', fn(\DOMElement $e) => $this->text($e, 'cbc:Name', $party->tradingName));
            $this->address($element, 'cac:PostalAddress', $party->address);
            $this->partyTaxScheme($element, $party->vatId, 'VAT');
            $this->partyTaxScheme($element, $party->taxRegistrationId, self::OTHER_TAX_SCHEME);
            $this->group($element, 'cac:PartyLegalEntity', function (\DOMElement $entity) use ($party): void {
                $this->text($entity, 'cbc:RegistrationName', $party->name);
                $this->identifier($entity, 'cbc:CompanyID', $party->legalId);
                $this->text($entity, 'cbc:CompanyLegalForm', $party->legalForm);
            });
            $contact = $party->contact;
            if ($contact !== null) {
                $this->group($element, 'cac:Contact', function (\DOMElement $e) use ($contact): void {
                    $this->text($e, 'cbc:Name', $contact->name);
                    $this->text($e, 'cbc:Telephone', $contact->phone);
                    $this->text($e, 'cbc:ElectronicMail', $contact->email);
                });
            }
        });
    }

    private function partyTaxScheme(\DOMElement $party, ?string $companyId, string $scheme): void
    {
        if (!self::filled($companyId)) {
            return;
        }
        $this->group($party, 'cac:PartyTaxScheme', function (\DOMElement $element) use ($companyId, $scheme): void {
            $this->text($element, 'cbc:CompanyID', $companyId);
            $this->group($element, 'cac:TaxScheme', fn(\DOMElement $e) => $this->text($e, 'cbc:ID', $scheme));
        });
    }

    private function address(\DOMElement $parent, string $name, ?Address $address): void
    {
        if ($address === null) {
            return;
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($address): void {
            $this->text($element, 'cbc:StreetName', $address->street);
            $this->text($element, 'cbc:AdditionalStreetName', $address->additionalStreet);
            $this->text($element, 'cbc:CityName', $address->city);
            $this->text($element, 'cbc:PostalZone', $address->postalCode);
            $this->text($element, 'cbc:CountrySubentity', $address->subdivision);
            foreach ($address->lines as $line) {
                $this->group($element, 'cac:AddressLine', fn(\DOMElement $e) => $this->text($e, 'cbc:Line', $line));
            }
            $this->group($element, 'cac:Country', fn(\DOMElement $e) => $this->text($e, 'cbc:IdentificationCode', $address->countryCode));
        });
    }

    private function delivery(\DOMElement $root): void
    {
        $delivery = $this->invoice->delivery;
        if ($delivery === null) {
            return;
        }
        $this->group($root, 'cac:Delivery', function (\DOMElement $element) use ($delivery): void {
            $this->date($element, 'cbc:ActualDeliveryDate', $delivery->date);
            $this->group($element, 'cac:DeliveryLocation', function (\DOMElement $location) use ($delivery): void {
                $this->identifier($location, 'cbc:ID', $delivery->locationId);
                $this->address($location, 'cac:Address', $delivery->address);
            });
            $this->group($element, 'cac:DeliveryParty', function (\DOMElement $party) use ($delivery): void {
                $this->group($party, 'cac:PartyName', fn(\DOMElement $e) => $this->text($e, 'cbc:Name', $delivery->partyName));
            });
        });
    }

    private function paymentMeans(\DOMElement $root, PaymentMeans $means): void
    {
        $this->group($root, 'cac:PaymentMeans', function (\DOMElement $element) use ($means): void {
            $this->text($element, 'cbc:PaymentMeansCode', $means->code, ['name' => $means->description]);
            $this->date($element, 'cbc:PaymentDueDate', $means->dueDate);
            $this->text($element, 'cbc:PaymentID', $means->remittance);
            $this->group($element, 'cac:CardAccount', function (\DOMElement $card) use ($means): void {
                $this->text($card, 'cbc:PrimaryAccountNumberID', $means->cardNumber);
                $hasCard = self::filled($means->cardNumber) || self::filled($means->cardHolderName);
                $this->text($card, 'cbc:NetworkID', $hasCard && !self::filled($means->cardNetworkId) ? self::NO_CARD_NETWORK : $means->cardNetworkId);
                $this->text($card, 'cbc:HolderName', $means->cardHolderName);
            });
            $account = $means->account;
            if ($account !== null) {
                $this->group($element, 'cac:PayeeFinancialAccount', function (\DOMElement $e) use ($account): void {
                    $this->text($e, 'cbc:ID', $account->id);
                    $this->text($e, 'cbc:Name', $account->name);
                    $this->group($e, 'cac:FinancialInstitutionBranch', fn(\DOMElement $b) => $this->text($b, 'cbc:ID', $account->institutionId));
                });
            }
            $this->group($element, 'cac:PaymentMandate', function (\DOMElement $mandate) use ($means): void {
                $this->text($mandate, 'cbc:ID', $means->mandateId);
                $this->group($mandate, 'cac:PayerFinancialAccount', fn(\DOMElement $e) => $this->text($e, 'cbc:ID', $means->debitedAccountId));
            });
        });
    }

    /**
     * One allowance or charge, on the document, a line or a price. The tax
     * category is written only when the model has one: a line or price
     * allowance has none in Peppol.
     */
    private function allowanceCharge(\DOMElement $parent, string $name, AllowanceCharge $allowanceCharge): void
    {
        $this->group($parent, $name, function (\DOMElement $element) use ($allowanceCharge): void {
            $this->text($element, 'cbc:ChargeIndicator', $allowanceCharge->isCharge ? 'true' : 'false');
            $this->text($element, 'cbc:AllowanceChargeReasonCode', $allowanceCharge->reasonCode);
            $this->text($element, 'cbc:AllowanceChargeReason', $allowanceCharge->reason);
            $this->decimal($element, 'cbc:MultiplierFactorNumeric', $allowanceCharge->percentage);
            $this->amount($element, 'cbc:Amount', $allowanceCharge->amount);
            $this->amount($element, 'cbc:BaseAmount', $allowanceCharge->baseAmount);
            $this->taxCategory($element, 'cac:TaxCategory', $allowanceCharge->vatCategory, $allowanceCharge->vatRate);
        });
    }

    private function taxCategory(
        \DOMElement $parent,
        string $name,
        ?string $category,
        ?BigDecimal $rate,
        ?string $exemptionReasonCode = null,
        ?string $exemptionReason = null,
    ): void {
        if (!self::filled($category) && $rate === null && !self::filled($exemptionReasonCode) && !self::filled($exemptionReason)) {
            return;
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($category, $rate, $exemptionReasonCode, $exemptionReason): void {
            $this->text($element, 'cbc:ID', $category);
            $this->decimal($element, 'cbc:Percent', $rate);
            $this->text($element, 'cbc:TaxExemptionReasonCode', $exemptionReasonCode);
            $this->text($element, 'cbc:TaxExemptionReason', $exemptionReason);
            $this->group($element, 'cac:TaxScheme', fn(\DOMElement $e) => $this->text($e, 'cbc:ID', 'VAT'));
        });
    }

    /**
     * The VAT total in the document currency with its breakdown, then, when
     * the VAT accounting currency differs, the bare total in that currency
     * (BT-111). The reader tells the two apart by their currency.
     */
    private function taxTotals(\DOMElement $root): void
    {
        $invoice = $this->invoice;
        // UBL requires the VAT total with the breakdown. CII may leave BT-110 out (when BT-112
        // equals BT-109); EN 16931 defines it as the sum of the breakdown VAT (BR-CO-14), so
        // that sum is written rather than an invalid TaxTotal without its amount.
        $taxAmount = $invoice->totals->taxAmount ?? ($invoice->vatBreakdown === []
            ? null
            : Amounts::round(Amounts::sum(\array_map(static fn(VatSubtotal $s): ?BigDecimal => $s->taxAmount, $invoice->vatBreakdown))));
        $this->group($root, 'cac:TaxTotal', function (\DOMElement $total) use ($invoice, $taxAmount): void {
            $this->amount($total, 'cbc:TaxAmount', $taxAmount);
            foreach ($invoice->vatBreakdown as $subtotal) {
                $this->taxSubtotal($total, $subtotal);
            }
        });
        $inTaxCurrency = $invoice->totals->taxAmountInTaxCurrency;
        if ($inTaxCurrency === null) {
            return;
        }
        if (!self::filled($invoice->taxCurrency)) {
            throw new UnwritableInvoiceException(
                'The VAT total in accounting currency (BT-111) needs the VAT accounting currency (BT-6): UBL tells the two VAT totals apart by their currency.',
            );
        }
        $this->group($root, 'cac:TaxTotal', function (\DOMElement $total) use ($inTaxCurrency, $invoice): void {
            $this->text($total, 'cbc:TaxAmount', (string) $inTaxCurrency, ['currencyID' => $invoice->taxCurrency]);
        });
    }

    private function taxSubtotal(\DOMElement $total, VatSubtotal $subtotal): void
    {
        $this->group($total, 'cac:TaxSubtotal', function (\DOMElement $element) use ($subtotal): void {
            $this->amount($element, 'cbc:TaxableAmount', $subtotal->taxableAmount);
            $this->amount($element, 'cbc:TaxAmount', $subtotal->taxAmount);
            $this->taxCategory(
                $element,
                'cac:TaxCategory',
                $subtotal->category,
                $subtotal->rate,
                $subtotal->exemptionReasonCode,
                $subtotal->exemptionReason,
            );
        });
    }

    private function legalMonetaryTotal(\DOMElement $root): void
    {
        $totals = $this->invoice->totals;
        $this->group($root, 'cac:LegalMonetaryTotal', function (\DOMElement $element) use ($totals): void {
            $this->amount($element, 'cbc:LineExtensionAmount', $totals->lineNetAmount);
            $this->amount($element, 'cbc:TaxExclusiveAmount', $totals->taxExclusive);
            $this->amount($element, 'cbc:TaxInclusiveAmount', $totals->taxInclusive);
            $this->amount($element, 'cbc:AllowanceTotalAmount', $totals->allowances);
            $this->amount($element, 'cbc:ChargeTotalAmount', $totals->charges);
            $this->amount($element, 'cbc:PrepaidAmount', $totals->prepaid);
            $this->amount($element, 'cbc:PayableRoundingAmount', $totals->rounding);
            $this->amount($element, 'cbc:PayableAmount', $totals->payable);
        });
    }

    private function line(\DOMElement $root, InvoiceLine $line): void
    {
        $this->group($root, $this->creditNote ? 'cac:CreditNoteLine' : 'cac:InvoiceLine', function (\DOMElement $element) use ($line): void {
            $this->text($element, 'cbc:ID', $line->id);
            $this->text($element, 'cbc:Note', $line->note);
            $this->text(
                $element,
                $this->creditNote ? 'cbc:CreditedQuantity' : 'cbc:InvoicedQuantity',
                $line->quantity === null ? null : (string) $line->quantity,
                ['unitCode' => $line->unitCode],
            );
            $this->amount($element, 'cbc:LineExtensionAmount', $line->netAmount);
            $this->text($element, 'cbc:AccountingCost', $line->accountingCost);
            $this->period($element, $line->period);
            $this->group($element, 'cac:OrderLineReference', fn(\DOMElement $e) => $this->text($e, 'cbc:LineID', $line->orderLineReference));
            if (self::filled($line->objectId)) {
                $this->group($element, 'cac:DocumentReference', function (\DOMElement $reference) use ($line): void {
                    $this->text($reference, 'cbc:ID', $line->objectId, ['schemeID' => $line->objectIdScheme]);
                    $this->text($reference, 'cbc:DocumentTypeCode', self::OBJECT_TYPE);
                });
            }
            foreach ($line->allowancesCharges as $allowanceCharge) {
                $this->allowanceCharge($element, 'cac:AllowanceCharge', $allowanceCharge);
            }
            $this->item($element, $line);
            $this->group($element, 'cac:Price', function (\DOMElement $price) use ($line): void {
                $this->amount($price, 'cbc:PriceAmount', $line->unitPrice);
                $this->text(
                    $price,
                    'cbc:BaseQuantity',
                    $line->priceBaseQuantity === null ? null : (string) $line->priceBaseQuantity,
                    ['unitCode' => $line->priceBaseQuantityUnitCode],
                );
                $discount = $this->priceDiscount($line);
                if ($discount !== null) {
                    $this->allowanceCharge($price, 'cac:AllowanceCharge', $discount);
                }
            });
        });
    }

    /**
     * The price allowance as UBL needs it: cbc:Amount (BT-147) is mandatory
     * there, while CII and the model may give the gross price (BT-148)
     * alone. EN 16931 defines the net price as the gross price minus the
     * price discount, so the missing discount is gross - net (often 0), as
     * PEPPOL-EN16931-R046 checks it. Without a net price the model is
     * incomplete and written as it is; a gross price below the net price
     * would need a negative discount, which UBL cannot carry as a discount
     * (a price charge is not allowed, PEPPOL-EN16931-R044), so it throws.
     */
    private function priceDiscount(InvoiceLine $line): ?AllowanceCharge
    {
        $discount = $line->priceAllowanceCharge;
        if ($discount === null || $discount->amount !== null || $discount->baseAmount === null) {
            return $discount;
        }
        $net = $line->unitPrice;
        if ($net === null) {
            // Incomplete (BR-26): written as it is, like the missing net price itself.
            return $discount;
        }
        if ($discount->baseAmount->isLessThan($net)) {
            throw new UnwritableInvoiceException(\sprintf(
                'Line %s has a gross price (BT-148) of %s below its net price (BT-146) of %s and no price discount (BT-147): UBL needs the discount with the gross price, and gross - net would be a negative discount.',
                $line->id ?? '',
                $discount->baseAmount,
                $net,
            ));
        }

        return new AllowanceCharge(
            isCharge: $discount->isCharge,
            amount: $discount->baseAmount->minus($net),
            baseAmount: $discount->baseAmount,
            percentage: $discount->percentage,
            reasonCode: $discount->reasonCode,
            reason: $discount->reason,
            vatCategory: $discount->vatCategory,
            vatRate: $discount->vatRate,
        );
    }

    private function item(\DOMElement $line, InvoiceLine $model): void
    {
        $this->group($line, 'cac:Item', function (\DOMElement $item) use ($model): void {
            $this->text($item, 'cbc:Description', $model->itemDescription);
            $this->text($item, 'cbc:Name', $model->itemName);
            $this->reference($item, 'cac:BuyersItemIdentification', $model->buyerItemId);
            $this->reference($item, 'cac:SellersItemIdentification', $model->sellerItemId);
            $this->group($item, 'cac:StandardItemIdentification', fn(\DOMElement $e) => $this->identifier($e, 'cbc:ID', $model->standardItemId));
            $this->group($item, 'cac:OriginCountry', fn(\DOMElement $e) => $this->text($e, 'cbc:IdentificationCode', $model->originCountry));
            foreach ($model->classifications as $classification) {
                $this->group($item, 'cac:CommodityClassification', function (\DOMElement $e) use ($classification): void {
                    $this->text($e, 'cbc:ItemClassificationCode', $classification->value, [
                        'listID' => $classification->scheme,
                        'listVersionID' => $classification->schemeVersion,
                    ]);
                });
            }
            $this->taxCategory($item, 'cac:ClassifiedTaxCategory', $model->vatCategory, $model->vatRate);
            foreach ($model->attributes as $attribute) {
                $this->group($item, 'cac:AdditionalItemProperty', function (\DOMElement $e) use ($attribute): void {
                    $this->text($e, 'cbc:Name', $attribute->name);
                    $this->text($e, 'cbc:Value', $attribute->value);
                });
            }
        });
    }

    private function period(\DOMElement $parent, ?Period $period): void
    {
        if ($period === null) {
            return;
        }
        $this->group($parent, 'cac:InvoicePeriod', function (\DOMElement $element) use ($period): void {
            $this->date($element, 'cbc:StartDate', $period->start);
            $this->date($element, 'cbc:EndDate', $period->end);
            $this->text($element, 'cbc:DescriptionCode', $period->descriptionCode);
        });
    }

    /**
     * Appends a container element, lets $fill write its children and removes
     * it again when nothing was written, so an absent group leaves no trace.
     *
     * The element is attached before it is filled: libxml then finds the
     * namespace prefixes on the root instead of declaring them again on every
     * element.
     *
     * @param callable(\DOMElement): void $fill
     */
    private function group(\DOMElement $parent, string $name, callable $fill): void
    {
        $element = $this->append($parent, $name);
        $fill($element);
        if (!$element->hasChildNodes() && !$element->hasAttributes()) {
            $parent->removeChild($element);
        }
    }

    /**
     * A leaf element. Nothing is written when the value is null or blank,
     * not even for its attributes. Attributes with a null value are left out.
     *
     * @param array<string, ?string> $attributes
     */
    private function text(\DOMElement $parent, string $name, ?string $value, array $attributes = []): void
    {
        $present = [];
        foreach ($attributes as $attribute => $attributeValue) {
            if (self::filled($attributeValue)) {
                $present[$attribute] = $attributeValue;
            }
        }
        // An attribute describes its element's value: without the value nothing is written,
        // because Peppol forbids empty elements (PEPPOL-EN16931-R008). A file name or MIME
        // code without the file, or a unit without its quantity, has nothing to describe.
        if (!self::filled($value)) {
            return;
        }
        $element = $this->append($parent, $name);
        foreach ($present as $attribute => $attributeValue) {
            $element->setAttribute($attribute, self::xmlText($attributeValue, $name . '/@' . $attribute));
        }
        $element->appendChild($this->document->createTextNode(self::xmlText($value, $name)));
    }

    /** An amount exactly as the model holds it, in the document currency. */
    private function amount(\DOMElement $parent, string $name, ?BigDecimal $amount): void
    {
        if ($amount !== null) {
            $this->text($parent, $name, (string) $amount, ['currencyID' => $this->currency]);
        }
    }

    private function decimal(\DOMElement $parent, string $name, ?BigDecimal $value): void
    {
        if ($value !== null) {
            $this->text($parent, $name, (string) $value);
        }
    }

    /** An xsd:date without a timezone, as Peppol requires: the calendar day the model holds. */
    private function date(\DOMElement $parent, string $name, ?\DateTimeImmutable $date): void
    {
        if ($date !== null) {
            $this->text($parent, $name, $date->format('Y-m-d'));
        }
    }

    private function identifier(\DOMElement $parent, string $name, ?Identifier $identifier): void
    {
        if ($identifier !== null) {
            $this->text($parent, $name, $identifier->value, ['schemeID' => $identifier->scheme]);
        }
    }

    private function append(\DOMElement $parent, string $name): \DOMElement
    {
        $namespace = \str_starts_with($name, 'cac:') ? UblNamespaces::CAC : UblNamespaces::CBC;
        $element = $this->document->createElementNS($namespace, $name);
        $parent->appendChild($element);

        return $element;
    }

    /** @phpstan-assert-if-true non-empty-string $value */
    private static function filled(?string $value): bool
    {
        return $value !== null && \trim($value) !== '';
    }

    /**
     * Text XML 1.0 can carry: valid UTF-8 without control characters other
     * than tab, line feed and carriage return. Anything else would make the
     * output unreadable, so it is refused rather than written or dropped.
     */
    private static function xmlText(string $value, string $where): string
    {
        if (\preg_match('/^[\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*$/u', $value) !== 1) {
            throw new UnwritableInvoiceException(\sprintf(
                'The value of %s is not valid UTF-8 or contains a character XML 1.0 cannot carry.',
                $where,
            ));
        }

        return $value;
    }
}
