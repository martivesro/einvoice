<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Cii;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Exception\UnwritableInvoiceException;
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
use Martive\EInvoice\Reader\Cii\CiiNamespaces;
use Martive\EInvoice\Reader\Cii\CiiReader;

/**
 * Maps the model to a UN/CEFACT CrossIndustryInvoice (D16B), the EN 16931
 * CII syntax (EN 16931-3-3), the mirror image of CiiReader.
 *
 * Every element is written in the order of the D16B schema sequences. The
 * writer writes what the model holds and nothing else: a null or blank term
 * is omitted and a group left without content is removed. The containers
 * the schema makes mandatory (ExchangedDocumentContext, ExchangedDocument,
 * the three header trade groups, a line's document and settlement) are
 * always written. The only values it adds are what the syntax wraps around a
 * term: the specification identifier (BT-24) when the invoice has none,
 * "VAT" as the type of every tax, the date format "102", the currency of
 * the VAT totals, "916" as the type code of a supporting document, "130" of
 * an object identifier and "50" of the tender or lot reference, and "Project
 * reference" as the name the schema requires next to a project reference.
 *
 * Where the two syntaxes differ, the writer converts the way EN 16931 defines
 * the terms and CiiReader reads them back: the VAT point date code (BT-8)
 * from UNTDID 2005 to 2475, the bank assigned creditor identifier (BT-90)
 * from a SEPA party identifier to CreditorReferenceID, and the remittance
 * information, mandate and due date from the payment means to the one place
 * CII has for them. A term the syntax has no place for throws
 * UnwritableInvoiceException rather than being dropped.
 *
 * @internal use InvoiceWriter
 */
final readonly class CiiWriter
{
    /** Supporting document (BG-24), the type code EN 16931 gives it in CII. */
    private const ATTACHMENT_TYPE = '916';

    /** The type code that makes a referenced document an object identifier (BT-18, BT-128). */
    private const OBJECT_TYPE = '130';

    /** The type code that makes a referenced document the tender or lot reference (BT-17). */
    private const TENDER_TYPE = '50';

    /** The scheme of the bank assigned creditor identifier (BT-90) among a party's identifiers, as UBL carries it. */
    private const CREDITOR_ID_SCHEME = 'SEPA';

    /**
     * CII requires a name next to a project reference (ProcuringProject/Name)
     * and EN 16931 has no term for it; this is the text the EN 16931 CII
     * examples and Factur-X give it.
     */
    private const PROJECT_NAME = 'Project reference';

    /** BT-8: the model's UNTDID 2005 code => the UNTDID 2475 code CII uses; the reverse of the reader's table. */
    private const VAT_DATE_CODES = ['3' => '5', '35' => '29', '432' => '72'];

    /** An IBAN after removing spaces: country, check digits, up to 30 characters. */
    private const IBAN = '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/';

    private string $guidelineId;

    private function __construct(
        private Invoice $invoice,
        private \DOMDocument $document,
        ?string $guidelineId,
    ) {
        $this->guidelineId = self::filled($guidelineId)
            ? $guidelineId
            : (self::filled($invoice->customizationId) ? $invoice->customizationId : CiiGuideline::EN16931);
    }

    /**
     * @param ?string $guidelineId BT-24 to write in place of the invoice's own; when null,
     *                             the invoice's own, else CiiGuideline::EN16931
     *
     * @throws UnwritableInvoiceException the invoice holds a term CII has no place for
     */
    public static function toDocument(Invoice $invoice, ?string $guidelineId = null): \DOMDocument
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        (new self($invoice, $document, $guidelineId))->build();

        return $document;
    }

    private function build(): void
    {
        $invoice = $this->invoice;
        $this->checkTypeCode();
        $root = $this->document->createElementNS(CiiNamespaces::RSM, 'rsm:CrossIndustryInvoice');
        $this->document->appendChild($root);
        foreach (['ram' => CiiNamespaces::RAM, 'qdt' => CiiNamespaces::QDT, 'udt' => CiiNamespaces::UDT] as $prefix => $namespace) {
            $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:' . $prefix, $namespace);
        }

        $context = $this->append($root, 'rsm:ExchangedDocumentContext');
        $this->group($context, 'ram:BusinessProcessSpecifiedDocumentContextParameter', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $invoice->profileId));
        $this->group($context, 'ram:GuidelineSpecifiedDocumentContextParameter', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $this->guidelineId));

        $document = $this->append($root, 'rsm:ExchangedDocument');
        $this->text($document, 'ram:ID', $invoice->number);
        $this->text($document, 'ram:TypeCode', $invoice->typeCode);
        $this->dateTime($document, 'ram:IssueDateTime', $invoice->issueDate);
        $this->notes($document);

        $transaction = $this->append($root, 'rsm:SupplyChainTradeTransaction');
        foreach ($invoice->lines as $line) {
            $this->line($transaction, $line);
        }
        $this->agreement($this->append($transaction, 'ram:ApplicableHeaderTradeAgreement'));
        $this->delivery($this->append($transaction, 'ram:ApplicableHeaderTradeDelivery'));
        $this->settlement($this->append($transaction, 'ram:ApplicableHeaderTradeSettlement'));
    }

    /**
     * CII has one root for invoices and credit notes; only the type code
     * (BT-3) tells them apart, so it must say what the model says.
     */
    private function checkTypeCode(): void
    {
        $invoice = $this->invoice;
        $creditNoteCode = \in_array($invoice->typeCode, CiiReader::CREDIT_NOTE_TYPE_CODES, true);
        if ($invoice->isCreditNote && !$creditNoteCode) {
            throw new UnwritableInvoiceException(\sprintf(
                'A credit note cannot be written as CII with the type code (BT-3) %s: CII tells a credit note only by a credit note type code (%s).',
                $invoice->typeCode === null ? 'missing' : '"' . $invoice->typeCode . '"',
                \implode(', ', CiiReader::CREDIT_NOTE_TYPE_CODES),
            ));
        }
        if (!$invoice->isCreditNote && $creditNoteCode) {
            throw new UnwritableInvoiceException(\sprintf(
                'An invoice that is not a credit note cannot be written as CII with the credit note type code (BT-3) "%s": CII would make it a credit note.',
                $invoice->typeCode,
            ));
        }
    }

    /** BT-22 with its subject code (BT-21). */
    private function notes(\DOMElement $document): void
    {
        $notes = $this->invoice->notes;
        foreach ($this->invoice->noteSubjectCodes as $index => $code) {
            if (!\array_key_exists($index, $notes) || !self::filled($notes[$index])) {
                throw new UnwritableInvoiceException(\sprintf(
                    'The note subject code (BT-21) "%s" belongs to note %d, which does not exist or is empty; CII writes the code with its note (BT-22).',
                    $code,
                    $index,
                ));
            }
        }
        foreach ($notes as $index => $note) {
            if (!self::filled($note)) {
                continue;
            }
            $this->group($document, 'ram:IncludedNote', function (\DOMElement $element) use ($note, $index): void {
                $this->text($element, 'ram:Content', $note);
                $this->text($element, 'ram:SubjectCode', $this->invoice->noteSubjectCode($index));
            });
        }
    }

    private function agreement(\DOMElement $agreement): void
    {
        $invoice = $this->invoice;
        [$sellerIdentifiers] = $this->partyIdentifiers();
        $this->text($agreement, 'ram:BuyerReference', $invoice->buyerReference);
        $this->party($agreement, 'ram:SellerTradeParty', $invoice->seller, $sellerIdentifiers);
        $this->party($agreement, 'ram:BuyerTradeParty', $invoice->buyer, $invoice->buyer->identifiers);
        $representative = $invoice->taxRepresentative;
        if ($representative !== null) {
            $this->party($agreement, 'ram:SellerTaxRepresentativeTradeParty', $representative, $representative->identifiers, nameOnly: 'tax representative (BG-11)');
        }
        $this->reference($agreement, 'ram:SellerOrderReferencedDocument', $invoice->salesOrderReference);
        $this->reference($agreement, 'ram:BuyerOrderReferencedDocument', $invoice->orderReference);
        $this->reference($agreement, 'ram:ContractReferencedDocument', $invoice->contractReference);
        foreach ($invoice->attachments as $attachment) {
            $this->attachment($agreement, $attachment);
        }
        if (self::filled($invoice->tenderOrLotReference)) {
            $this->group($agreement, 'ram:AdditionalReferencedDocument', function (\DOMElement $reference) use ($invoice): void {
                $this->text($reference, 'ram:IssuerAssignedID', $invoice->tenderOrLotReference);
                $this->text($reference, 'ram:TypeCode', self::TENDER_TYPE);
            });
        }
        if (self::filled($invoice->projectReference)) {
            $this->group($agreement, 'ram:SpecifiedProcuringProject', function (\DOMElement $project) use ($invoice): void {
                $this->text($project, 'ram:ID', $invoice->projectReference);
                $this->text($project, 'ram:Name', self::PROJECT_NAME);
            });
        }
    }

    /**
     * The bank assigned creditor identifier (BT-90) is a settlement term in
     * CII, while the model, like UBL, keeps it as a party identifier with
     * scheme SEPA: of the payee when the payee has one, else of the seller.
     * That identifier is taken out of the party's list (and written as
     * CreditorReferenceID); every other identifier stays with its party.
     *
     * @return array{list<Identifier>, ?list<Identifier>} the seller's and the payee's identifiers to write
     */
    private function partyIdentifiers(): array
    {
        $invoice = $this->invoice;
        $payee = $invoice->payee;
        $creditorParty = $this->creditorParty();
        $remaining = [];
        $taken = false;
        foreach ($creditorParty->identifiers as $identifier) {
            if (!$taken && $identifier->scheme === self::CREDITOR_ID_SCHEME) {
                $taken = true;

                continue;
            }
            $remaining[] = $identifier;
        }

        if ($payee === null) {
            return [$remaining, null];
        }

        return $creditorParty === $payee ? [$invoice->seller->identifiers, $remaining] : [$remaining, $payee->identifiers];
    }

    /** The party whose SEPA identifier is the creditor identifier: the payee when it has one, else the seller. */
    private function creditorParty(): Party
    {
        $payee = $this->invoice->payee;
        if ($payee !== null) {
            foreach ($payee->identifiers as $identifier) {
                if ($identifier->scheme === self::CREDITOR_ID_SCHEME) {
                    return $payee;
                }
            }
        }

        return $this->invoice->seller;
    }

    private function creditorId(): ?string
    {
        foreach ($this->creditorParty()->identifiers as $identifier) {
            if ($identifier->scheme === self::CREDITOR_ID_SCHEME) {
                return $identifier->value;
            }
        }

        return null;
    }

    /**
     * One trade party. The seller and buyer have a registered name (BT-27,
     * BT-44: ram:Name) and a trading name (BT-28, BT-45: TradingBusinessName);
     * the payee and the tax representative are named only by ram:Name, which
     * the model, like UBL, holds as the party name (Party::$tradingName).
     *
     * @param list<Identifier> $identifiers BT-29 / BT-46 / BT-60 to write
     * @param ?string          $nameOnly    the role, for a payee or tax representative
     */
    private function party(\DOMElement $parent, string $name, Party $party, array $identifiers, ?string $nameOnly = null): void
    {
        if ($nameOnly !== null && self::filled($party->name)) {
            throw new UnwritableInvoiceException(\sprintf(
                'The %s has a registered name "%s" (Party::$name); CII names it only by ram:Name, which is its party name (Party::$tradingName).',
                $nameOnly,
                $party->name,
            ));
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($party, $identifiers, $nameOnly): void {
            foreach ($identifiers as $identifier) {
                if ($identifier->scheme === null) {
                    $this->identifier($element, 'ram:ID', $identifier);
                }
            }
            foreach ($identifiers as $identifier) {
                if ($identifier->scheme !== null) {
                    $this->identifier($element, 'ram:GlobalID', $identifier);
                }
            }
            $this->text($element, 'ram:Name', $nameOnly === null ? $party->name : $party->tradingName);
            $this->text($element, 'ram:Description', $party->legalForm);
            $this->group($element, 'ram:SpecifiedLegalOrganization', function (\DOMElement $organization) use ($party, $nameOnly): void {
                $this->identifier($organization, 'ram:ID', $party->legalId);
                $this->text($organization, 'ram:TradingBusinessName', $nameOnly === null ? $party->tradingName : null);
            });
            $contact = $party->contact;
            if ($contact !== null) {
                $this->group($element, 'ram:DefinedTradeContact', function (\DOMElement $e) use ($contact): void {
                    $this->text($e, 'ram:PersonName', $contact->name);
                    $this->group($e, 'ram:TelephoneUniversalCommunication', fn(\DOMElement $t) => $this->text($t, 'ram:CompleteNumber', $contact->phone));
                    $this->group($e, 'ram:EmailURIUniversalCommunication', fn(\DOMElement $m) => $this->text($m, 'ram:URIID', $contact->email));
                });
            }
            $this->address($element, 'ram:PostalTradeAddress', $party->address);
            $this->group($element, 'ram:URIUniversalCommunication', fn(\DOMElement $e) => $this->identifier($e, 'ram:URIID', $party->endpoint));
            $this->taxRegistration($element, $party->vatId, 'VA');
            $this->taxRegistration($element, $party->taxRegistrationId, 'FC');
        });
    }

    private function taxRegistration(\DOMElement $party, ?string $id, string $scheme): void
    {
        $this->group($party, 'ram:SpecifiedTaxRegistration', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $id, ['schemeID' => $scheme]));
    }

    /** CII has three street lines: the street (BT-35), the additional street (BT-36) and one more (BT-162). */
    private function address(\DOMElement $parent, string $name, ?Address $address): void
    {
        if ($address === null) {
            return;
        }
        $lines = \array_values(\array_filter($address->lines, self::filled(...)));
        if (\count($lines) > 1) {
            throw new UnwritableInvoiceException(\sprintf(
                'The address has %d extra address lines; CII has room for one (LineThree, BT-162).',
                \count($lines),
            ));
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($address, $lines): void {
            $this->text($element, 'ram:PostcodeCode', $address->postalCode);
            $this->text($element, 'ram:LineOne', $address->street);
            $this->text($element, 'ram:LineTwo', $address->additionalStreet);
            $this->text($element, 'ram:LineThree', $lines[0] ?? null);
            $this->text($element, 'ram:CityName', $address->city);
            $this->text($element, 'ram:CountryID', $address->countryCode);
            $this->text($element, 'ram:CountrySubDivisionName', $address->subdivision);
        });
    }

    private function reference(\DOMElement $parent, string $name, ?string $id): void
    {
        $this->group($parent, $name, fn(\DOMElement $e) => $this->text($e, 'ram:IssuerAssignedID', $id));
    }

    /**
     * BG-24 as type code 916, or the invoiced object identifier (BT-18) as
     * type code 130 with its scheme (BT-18-1) in ReferenceTypeCode.
     */
    private function attachment(\DOMElement $agreement, Attachment $attachment): void
    {
        $typeCode = $attachment->typeCode === null ? null : \trim($attachment->typeCode);
        if ($typeCode !== null && $typeCode !== '' && $typeCode !== self::ATTACHMENT_TYPE && $typeCode !== self::OBJECT_TYPE) {
            throw new UnwritableInvoiceException(\sprintf(
                'The document reference "%s" has the type code "%s"; CII reads an additional referenced document only as a supporting document (%s) or an object identifier (%s).',
                $attachment->id ?? '',
                $typeCode,
                self::ATTACHMENT_TYPE,
                self::OBJECT_TYPE,
            ));
        }
        $isObject = $typeCode === self::OBJECT_TYPE;
        if (!$isObject && self::filled($attachment->idScheme)) {
            throw new UnwritableInvoiceException(\sprintf(
                'The supporting document "%s" has an identifier scheme "%s"; CII has a scheme only for an object identifier (BT-18-1).',
                $attachment->id ?? '',
                $attachment->idScheme,
            ));
        }
        $this->group($agreement, 'ram:AdditionalReferencedDocument', function (\DOMElement $reference) use ($attachment, $isObject): void {
            $this->text($reference, 'ram:IssuerAssignedID', $attachment->id);
            $this->text($reference, 'ram:URIID', $attachment->externalUri);
            $this->text($reference, 'ram:TypeCode', $isObject ? self::OBJECT_TYPE : self::ATTACHMENT_TYPE);
            $this->text($reference, 'ram:Name', $attachment->description);
            $this->text($reference, 'ram:AttachmentBinaryObject', $attachment->encodedContent(), [
                'mimeCode' => $attachment->mimeCode,
                'filename' => $attachment->filename,
            ]);
            $this->text($reference, 'ram:ReferenceTypeCode', $isObject ? $attachment->idScheme : null);
        });
    }

    private function delivery(\DOMElement $element): void
    {
        $invoice = $this->invoice;
        $delivery = $invoice->delivery;
        if ($delivery !== null) {
            $this->group($element, 'ram:ShipToTradeParty', function (\DOMElement $party) use ($delivery): void {
                $location = $delivery->locationId;
                $this->identifier($party, $location?->scheme === null ? 'ram:ID' : 'ram:GlobalID', $location);
                $this->text($party, 'ram:Name', $delivery->partyName);
                $this->address($party, 'ram:PostalTradeAddress', $delivery->address);
            });
            $this->group($element, 'ram:ActualDeliverySupplyChainEvent', fn(\DOMElement $e) => $this->dateTime($e, 'ram:OccurrenceDateTime', $delivery->date));
        }
        $this->reference($element, 'ram:DespatchAdviceReferencedDocument', $invoice->despatchAdviceReference);
        $this->reference($element, 'ram:ReceivingAdviceReferencedDocument', $invoice->receivingAdviceReference);
    }

    private function settlement(\DOMElement $settlement): void
    {
        $invoice = $this->invoice;
        $payee = $invoice->payee;
        [, $payeeIdentifiers] = $this->partyIdentifiers();
        $this->text($settlement, 'ram:CreditorReferenceID', $this->creditorId());
        $this->text($settlement, 'ram:PaymentReference', $this->onePerDocument('remittance information (BT-83)', static fn(PaymentMeans $m): ?string => $m->remittance));
        $this->text($settlement, 'ram:TaxCurrencyCode', $invoice->taxCurrency);
        $this->text($settlement, 'ram:InvoiceCurrencyCode', $invoice->currency);
        if ($payee !== null) {
            $this->party($settlement, 'ram:PayeeTradeParty', $payee, $payeeIdentifiers ?? [], nameOnly: 'payee (BG-10)');
        }
        foreach ($invoice->paymentMeans as $means) {
            $this->paymentMeans($settlement, $means);
        }
        $this->vatBreakdown($settlement);
        $this->period($settlement, $invoice->period);
        foreach ($invoice->allowancesCharges as $allowanceCharge) {
            $this->allowanceCharge($settlement, $allowanceCharge);
        }
        $this->paymentTerms($settlement);
        $this->totals($settlement);
        $preceding = $invoice->precedingInvoices;
        if (\count($preceding) > 1) {
            throw new UnwritableInvoiceException(\sprintf(
                'The invoice references %d preceding invoices (BG-3); CII D16B has room for one (InvoiceReferencedDocument).',
                \count($preceding),
            ));
        }
        foreach ($preceding as $reference) {
            $this->group($settlement, 'ram:InvoiceReferencedDocument', function (\DOMElement $element) use ($reference): void {
                $this->text($element, 'ram:IssuerAssignedID', $reference->number);
                $this->dateTime($element, 'ram:FormattedIssueDateTime', $reference->issueDate, 'qdt:DateTimeString');
            });
        }
        $this->group($settlement, 'ram:ReceivableSpecifiedTradeAccountingAccount', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $invoice->accountingCost));
    }

    /**
     * The model keeps the remittance information (BT-83), the mandate
     * reference (BT-89) and, for credit notes read from UBL, the due date on
     * each payment means; CII has one place for each per document. One value
     * is written there; payment means with different values cannot be.
     *
     * @template T of string|\DateTimeImmutable
     *
     * @param \Closure(PaymentMeans): ?T $value
     *
     * @return ?T
     */
    private function onePerDocument(string $term, \Closure $value): mixed
    {
        $found = null;
        foreach ($this->invoice->paymentMeans as $means) {
            $current = $value($means);
            if ($current === null || (\is_string($current) && !self::filled($current))) {
                continue;
            }
            if ($found !== null && self::show($found) !== self::show($current)) {
                throw new UnwritableInvoiceException(\sprintf(
                    'The payment means have different %s ("%s" and "%s"); CII has one per document.',
                    $term,
                    self::show($found),
                    self::show($current),
                ));
            }
            $found ??= $current;
        }

        return $found;
    }

    private static function show(string|\DateTimeImmutable $value): string
    {
        return \is_string($value) ? $value : $value->format('Y-m-d');
    }

    private function paymentMeans(\DOMElement $settlement, PaymentMeans $means): void
    {
        $this->group($settlement, 'ram:SpecifiedTradeSettlementPaymentMeans', function (\DOMElement $element) use ($means): void {
            $this->text($element, 'ram:TypeCode', $means->code);
            $this->text($element, 'ram:Information', $means->description);
            $this->group($element, 'ram:ApplicableTradeSettlementFinancialCard', function (\DOMElement $card) use ($means): void {
                $this->text($card, 'ram:ID', $means->cardNumber);
                $this->text($card, 'ram:CardholderName', $means->cardHolderName);
            });
            $this->group($element, 'ram:PayerPartyDebtorFinancialAccount', fn(\DOMElement $e) => $this->text($e, 'ram:IBANID', $means->debitedAccountId));
            $account = $means->account;
            if ($account !== null) {
                // CII has a field for an IBAN and one for any other account number; the reader takes either.
                $isIban = \preg_match(self::IBAN, \strtoupper(\str_replace(' ', '', $account->id))) === 1;
                $this->group($element, 'ram:PayeePartyCreditorFinancialAccount', function (\DOMElement $e) use ($account, $isIban): void {
                    $this->text($e, 'ram:IBANID', $isIban ? $account->id : null);
                    $this->text($e, 'ram:AccountName', $account->name);
                    $this->text($e, 'ram:ProprietaryID', $isIban ? null : $account->id);
                });
                $this->group($element, 'ram:PayeeSpecifiedCreditorFinancialInstitution', fn(\DOMElement $e) => $this->text($e, 'ram:BICID', $account->institutionId));
            }
        });
    }

    /**
     * BG-23. The VAT point date (BT-7) and its code (BT-8) are document
     * terms that CII keeps on the VAT breakdown: they are written once, on
     * the first row (the CII rules allow one TaxPointDate, CII-SR-461), and
     * need a row to be written on.
     */
    private function vatBreakdown(\DOMElement $settlement): void
    {
        $invoice = $this->invoice;
        $code = $invoice->period?->descriptionCode;
        $code = self::filled($code) ? (self::VAT_DATE_CODES[\trim($code)] ?? $code) : null;
        if ($invoice->vatBreakdown === [] && ($invoice->taxPointDate !== null || $code !== null)) {
            throw new UnwritableInvoiceException(
                'The VAT point date (BT-7) or its code (BT-8) needs a VAT breakdown (BG-23): CII writes them on the VAT breakdown.',
            );
        }
        foreach ($invoice->vatBreakdown as $index => $subtotal) {
            $first = $index === 0;
            $this->group($settlement, 'ram:ApplicableTradeTax', function (\DOMElement $tax) use ($subtotal, $invoice, $code, $first): void {
                $this->vatRow($tax, $subtotal);
                $this->date($tax, 'ram:TaxPointDate', $first ? $invoice->taxPointDate : null);
                $this->text($tax, 'ram:DueDateTypeCode', $first ? $code : null);
                $this->decimal($tax, 'ram:RateApplicablePercent', $subtotal->rate);
            });
        }
    }

    /** The elements of a VAT breakdown row up to the rate, which comes after the dates. */
    private function vatRow(\DOMElement $tax, VatSubtotal $subtotal): void
    {
        $this->decimal($tax, 'ram:CalculatedAmount', $subtotal->taxAmount);
        $this->text($tax, 'ram:TypeCode', 'VAT');
        $this->text($tax, 'ram:ExemptionReason', $subtotal->exemptionReason);
        $this->decimal($tax, 'ram:BasisAmount', $subtotal->taxableAmount);
        $this->text($tax, 'ram:CategoryCode', $subtotal->category);
        $this->text($tax, 'ram:ExemptionReasonCode', $subtotal->exemptionReasonCode);
    }

    /** A document or line allowance or charge (BG-20, BG-21, BG-27, BG-28). */
    private function allowanceCharge(\DOMElement $parent, AllowanceCharge $allowanceCharge): void
    {
        $this->group($parent, 'ram:SpecifiedTradeAllowanceCharge', function (\DOMElement $element) use ($allowanceCharge): void {
            $this->indicator($element, $allowanceCharge->isCharge);
            $this->decimal($element, 'ram:CalculationPercent', $allowanceCharge->percentage);
            $this->decimal($element, 'ram:BasisAmount', $allowanceCharge->baseAmount);
            $this->decimal($element, 'ram:ActualAmount', $allowanceCharge->amount);
            $this->text($element, 'ram:ReasonCode', $allowanceCharge->reasonCode);
            $this->text($element, 'ram:Reason', $allowanceCharge->reason);
            $this->tradeTax($element, 'ram:CategoryTradeTax', $allowanceCharge->vatCategory, $allowanceCharge->vatRate);
        });
    }

    private function indicator(\DOMElement $parent, bool $isCharge): void
    {
        $this->group($parent, 'ram:ChargeIndicator', fn(\DOMElement $e) => $this->text($e, 'udt:Indicator', $isCharge ? 'true' : 'false'));
    }

    /** The VAT category and rate of a line or an allowance or charge, written only when the model has one. */
    private function tradeTax(\DOMElement $parent, string $name, ?string $category, ?BigDecimal $rate): void
    {
        if (!self::filled($category) && $rate === null) {
            return;
        }
        $this->group($parent, $name, function (\DOMElement $element) use ($category, $rate): void {
            $this->text($element, 'ram:TypeCode', 'VAT');
            $this->text($element, 'ram:CategoryCode', $category);
            $this->decimal($element, 'ram:RateApplicablePercent', $rate);
        });
    }

    private function paymentTerms(\DOMElement $settlement): void
    {
        $invoice = $this->invoice;
        $dueDate = $invoice->dueDate;
        $meansDueDate = $this->onePerDocument('due dates (BT-9)', static fn(PaymentMeans $m): ?\DateTimeImmutable => $m->dueDate);
        if ($dueDate !== null && $meansDueDate !== null && $dueDate->format('Y-m-d') !== $meansDueDate->format('Y-m-d')) {
            throw new UnwritableInvoiceException(\sprintf(
                'The invoice has the due date (BT-9) %s and a payment means the due date %s; CII has one per document.',
                $dueDate->format('Y-m-d'),
                $meansDueDate->format('Y-m-d'),
            ));
        }
        $mandateId = $this->onePerDocument('mandate references (BT-89)', static fn(PaymentMeans $m): ?string => $m->mandateId);
        $this->group($settlement, 'ram:SpecifiedTradePaymentTerms', function (\DOMElement $terms) use ($invoice, $dueDate, $meansDueDate, $mandateId): void {
            $this->text($terms, 'ram:Description', $invoice->paymentTerms);
            $this->dateTime($terms, 'ram:DueDateDateTime', $dueDate ?? $meansDueDate);
            $this->text($terms, 'ram:DirectDebitMandateID', $mandateId);
        });
    }

    /**
     * BG-22. The VAT total (BT-110) and the VAT total in accounting currency
     * (BT-111) are both TaxTotalAmount, told apart by their currency.
     */
    private function totals(\DOMElement $settlement): void
    {
        $invoice = $this->invoice;
        $totals = $invoice->totals;
        $inTaxCurrency = $totals->taxAmountInTaxCurrency;
        if ($inTaxCurrency !== null && (!self::filled($invoice->taxCurrency) || $invoice->taxCurrency === $invoice->currency)) {
            throw new UnwritableInvoiceException(
                'The VAT total in accounting currency (BT-111) needs a VAT accounting currency (BT-6) other than the invoice currency: CII tells the two VAT totals apart by their currency.',
            );
        }
        $this->group($settlement, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation', function (\DOMElement $element) use ($totals, $invoice, $inTaxCurrency): void {
            $this->decimal($element, 'ram:LineTotalAmount', $totals->lineNetAmount);
            $this->decimal($element, 'ram:ChargeTotalAmount', $totals->charges);
            $this->decimal($element, 'ram:AllowanceTotalAmount', $totals->allowances);
            $this->decimal($element, 'ram:TaxBasisTotalAmount', $totals->taxExclusive);
            if ($totals->taxAmount !== null) {
                $this->text($element, 'ram:TaxTotalAmount', (string) $totals->taxAmount, ['currencyID' => $invoice->currency]);
            }
            if ($inTaxCurrency !== null) {
                $this->text($element, 'ram:TaxTotalAmount', (string) $inTaxCurrency, ['currencyID' => $invoice->taxCurrency]);
            }
            $this->decimal($element, 'ram:RoundingAmount', $totals->rounding);
            $this->decimal($element, 'ram:GrandTotalAmount', $totals->taxInclusive);
            $this->decimal($element, 'ram:TotalPrepaidAmount', $totals->prepaid);
            $this->decimal($element, 'ram:DuePayableAmount', $totals->payable);
        });
    }

    private function line(\DOMElement $transaction, InvoiceLine $line): void
    {
        $element = $this->append($transaction, 'ram:IncludedSupplyChainTradeLineItem');
        $document = $this->append($element, 'ram:AssociatedDocumentLineDocument');
        $this->text($document, 'ram:LineID', $line->id);
        $this->group($document, 'ram:IncludedNote', fn(\DOMElement $e) => $this->text($e, 'ram:Content', $line->note));
        $this->product($element, $line);
        $this->group($element, 'ram:SpecifiedLineTradeAgreement', function (\DOMElement $agreement) use ($line): void {
            $this->group($agreement, 'ram:BuyerOrderReferencedDocument', fn(\DOMElement $e) => $this->text($e, 'ram:LineID', $line->orderLineReference));
            $this->grossPrice($agreement, $line);
            $this->group($agreement, 'ram:NetPriceProductTradePrice', function (\DOMElement $price) use ($line): void {
                $this->decimal($price, 'ram:ChargeAmount', $line->unitPrice);
                $this->quantity($price, 'ram:BasisQuantity', $line->priceBaseQuantity, $line->priceBaseQuantityUnitCode);
            });
        });
        $this->group($element, 'ram:SpecifiedLineTradeDelivery', fn(\DOMElement $e) => $this->quantity($e, 'ram:BilledQuantity', $line->quantity, $line->unitCode));
        $settlement = $this->append($element, 'ram:SpecifiedLineTradeSettlement');
        $this->tradeTax($settlement, 'ram:ApplicableTradeTax', $line->vatCategory, $line->vatRate);
        if (self::filled($line->period?->descriptionCode)) {
            throw new UnwritableInvoiceException(\sprintf(
                'Line %s has a VAT point date code (BT-8) on its period; BT-8 is a document term and CII has no place for it on a line.',
                $line->id ?? '',
            ));
        }
        $this->period($settlement, $line->period);
        foreach ($line->allowancesCharges as $allowanceCharge) {
            $this->allowanceCharge($settlement, $allowanceCharge);
        }
        $this->group($settlement, 'ram:SpecifiedTradeSettlementLineMonetarySummation', fn(\DOMElement $e) => $this->decimal($e, 'ram:LineTotalAmount', $line->netAmount));
        if (self::filled($line->objectId)) {
            $this->group($settlement, 'ram:AdditionalReferencedDocument', function (\DOMElement $reference) use ($line): void {
                $this->text($reference, 'ram:IssuerAssignedID', $line->objectId);
                $this->text($reference, 'ram:TypeCode', self::OBJECT_TYPE);
                $this->text($reference, 'ram:ReferenceTypeCode', $line->objectIdScheme);
            });
        }
        $this->group($settlement, 'ram:ReceivableSpecifiedTradeAccountingAccount', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $line->accountingCost));
    }

    private function product(\DOMElement $line, InvoiceLine $model): void
    {
        $this->group($line, 'ram:SpecifiedTradeProduct', function (\DOMElement $product) use ($model): void {
            $this->identifier($product, 'ram:GlobalID', $model->standardItemId);
            $this->text($product, 'ram:SellerAssignedID', $model->sellerItemId);
            $this->text($product, 'ram:BuyerAssignedID', $model->buyerItemId);
            $this->text($product, 'ram:Name', $model->itemName);
            $this->text($product, 'ram:Description', $model->itemDescription);
            foreach ($model->attributes as $attribute) {
                $this->group($product, 'ram:ApplicableProductCharacteristic', function (\DOMElement $e) use ($attribute): void {
                    $this->text($e, 'ram:Description', $attribute->name);
                    $this->text($e, 'ram:Value', $attribute->value);
                });
            }
            foreach ($model->classifications as $classification) {
                $this->group($product, 'ram:DesignatedProductClassification', function (\DOMElement $e) use ($classification): void {
                    $this->text($e, 'ram:ClassCode', $classification->value, [
                        'listID' => $classification->scheme,
                        'listVersionID' => $classification->schemeVersion,
                    ]);
                });
            }
            $this->group($product, 'ram:OriginTradeCountry', fn(\DOMElement $e) => $this->text($e, 'ram:ID', $model->originCountry));
        });
    }

    /**
     * The gross price (BT-148) and the price discount (BT-147), which the
     * model holds as one allowance on the price whose base amount is the gross
     * price. CII has no place for anything else on that allowance.
     */
    private function grossPrice(\DOMElement $agreement, InvoiceLine $line): void
    {
        $discount = $line->priceAllowanceCharge;
        if ($discount === null) {
            return;
        }
        if ($discount->percentage !== null || self::filled($discount->reasonCode) || self::filled($discount->reason)
            || self::filled($discount->vatCategory) || $discount->vatRate !== null) {
            throw new UnwritableInvoiceException(\sprintf(
                'The price discount of line %s has a percentage, reason or VAT category; CII has only the gross price (BT-148) and the discount amount (BT-147).',
                $line->id ?? '',
            ));
        }
        $this->group($agreement, 'ram:GrossPriceProductTradePrice', function (\DOMElement $price) use ($discount): void {
            $this->decimal($price, 'ram:ChargeAmount', $discount->baseAmount);
            if ($discount->amount !== null || $discount->isCharge) {
                $this->group($price, 'ram:AppliedTradeAllowanceCharge', function (\DOMElement $e) use ($discount): void {
                    $this->indicator($e, $discount->isCharge);
                    $this->decimal($e, 'ram:ActualAmount', $discount->amount);
                });
            }
        });
    }

    private function period(\DOMElement $parent, ?Period $period): void
    {
        if ($period === null) {
            return;
        }
        $this->group($parent, 'ram:BillingSpecifiedPeriod', function (\DOMElement $element) use ($period): void {
            $this->dateTime($element, 'ram:StartDateTime', $period->start);
            $this->dateTime($element, 'ram:EndDateTime', $period->end);
        });
    }

    /**
     * Appends a container element, lets $fill write its children and removes
     * it again when nothing was written, so an absent group leaves no trace.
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
        if (!self::filled($value)) {
            return;
        }
        $element = $this->append($parent, $name);
        foreach ($attributes as $attribute => $attributeValue) {
            if (self::filled($attributeValue)) {
                $element->setAttribute($attribute, self::xmlText($attributeValue, $name . '/@' . $attribute));
            }
        }
        $element->appendChild($this->document->createTextNode(self::xmlText($value, $name)));
    }

    /**
     * An amount, percentage or rate exactly as the model holds it. EN 16931
     * CII gives amounts no currency, except the VAT totals.
     */
    private function decimal(\DOMElement $parent, string $name, ?BigDecimal $value): void
    {
        if ($value !== null) {
            $this->text($parent, $name, (string) $value);
        }
    }

    private function quantity(\DOMElement $parent, string $name, ?BigDecimal $quantity, ?string $unitCode): void
    {
        if ($quantity !== null) {
            $this->text($parent, $name, (string) $quantity, ['unitCode' => $unitCode]);
        }
    }

    /** A date as CII writes it: CCYYMMDD with format qualifier 102, the only one EN 16931 allows. */
    private function dateTime(\DOMElement $parent, string $name, ?\DateTimeImmutable $date, string $child = 'udt:DateTimeString'): void
    {
        if ($date === null) {
            return;
        }
        $this->group($parent, $name, fn(\DOMElement $e) => $this->text($e, $child, $date->format('Ymd'), ['format' => '102']));
    }

    /** The VAT point date (BT-7) is an udt:DateType, not a DateTimeType. */
    private function date(\DOMElement $parent, string $name, ?\DateTimeImmutable $date): void
    {
        $this->dateTime($parent, $name, $date, 'udt:DateString');
    }

    private function identifier(\DOMElement $parent, string $name, ?Identifier $identifier): void
    {
        if ($identifier !== null) {
            $this->text($parent, $name, $identifier->value, ['schemeID' => $identifier->scheme]);
        }
    }

    private function append(\DOMElement $parent, string $name): \DOMElement
    {
        $namespace = match (\substr($name, 0, 4)) {
            'rsm:' => CiiNamespaces::RSM,
            'udt:' => CiiNamespaces::UDT,
            'qdt:' => CiiNamespaces::QDT,
            default => CiiNamespaces::RAM,
        };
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
     * than tab, line feed and carriage return. Anything else is refused
     * rather than written or dropped.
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
