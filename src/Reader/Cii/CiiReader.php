<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Cii;

use Martive\EInvoice\Exception\InvalidValueException;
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
 * Maps a UN/CEFACT CrossIndustryInvoice (D16B, the EN 16931 CII syntax) to the model.
 *
 * Paths follow the EN 16931-3-3 syntax binding. The same reader serves
 * Factur-X and ZUGFeRD 2, whose XML is this syntax restricted by a profile.
 *
 * @internal use InvoiceReader
 */
final readonly class CiiReader
{
    /**
     * UNTDID 1001 codes EN 16931 treats as credit notes. CII has one root
     * element for both, so the type code is the only thing that tells.
     */
    public const CREDIT_NOTE_TYPE_CODES = ['81', '83', '261', '262', '296', '308', '381', '396', '420', '458', '532'];

    private const DATE_CHILD = '/*[local-name()="DateTimeString" or local-name()="DateString"]';

    /**
     * BT-8 is coded differently in the two syntaxes: CII uses UNTDID 2475
     * (5, 29, 72), UBL and the model UNTDID 2005 (3, 35, 432). EN 16931
     * defines each pair as the same value. Other codes are kept as written.
     */
    private const VAT_DATE_CODES = ['5' => '3', '29' => '35', '72' => '432'];

    /** The scheme the model, like UBL, gives the bank assigned creditor identifier (BT-90) among a party's identifiers. */
    private const CREDITOR_ID_SCHEME = 'SEPA';

    /** The type code that makes an additional referenced document the tender or lot reference (BT-17). */
    private const TENDER_TYPE_CODE = '50';

    /** The type code that makes an additional referenced document an object identifier (BT-18, BT-128). */
    private const OBJECT_TYPE_CODE = '130';

    private Query $q;
    private ?\DOMElement $agreement;
    private ?\DOMElement $deliveryElement;
    private ?\DOMElement $settlement;

    public function __construct(
        \DOMDocument $document,
        private \DOMElement $root,
    ) {
        $this->q = new Query($document, [
            'rsm' => CiiNamespaces::RSM,
            'ram' => CiiNamespaces::RAM,
            'udt' => CiiNamespaces::UDT,
            'qdt' => CiiNamespaces::QDT,
        ]);
        $this->agreement = $this->q->element($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement');
        $this->deliveryElement = $this->q->element($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeDelivery');
        $this->settlement = $this->q->element($root, 'rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement');
    }

    public function read(): Invoice
    {
        $q = $this->q;
        $r = $this->root;
        $agreement = $this->agreement;
        $settlement = $this->settlement;
        $typeCode = $q->string($r, 'rsm:ExchangedDocument/ram:TypeCode');
        $currency = $settlement === null ? null : $q->string($settlement, 'ram:InvoiceCurrencyCode');
        $taxCurrency = $settlement === null ? null : $q->string($settlement, 'ram:TaxCurrencyCode');
        $terms = $settlement === null ? null : $q->element($settlement, 'ram:SpecifiedTradePaymentTerms');
        $payee = $settlement === null ? null : $q->element($settlement, 'ram:PayeeTradeParty');
        $creditorId = $settlement === null ? null : $q->string($settlement, 'ram:CreditorReferenceID');
        $creditorIdentifier = $creditorId === null ? null : new Identifier($creditorId, self::CREDITOR_ID_SCHEME);
        [$notes, $noteSubjectCodes] = $this->notes();
        $delivery = $this->deliveryElement;

        return new Invoice(
            seller: $this->party(
                $agreement === null ? null : $q->element($agreement, 'ram:SellerTradeParty'),
                creditorId: $payee === null ? $creditorIdentifier : null,
            ),
            buyer: $this->party($agreement === null ? null : $q->element($agreement, 'ram:BuyerTradeParty')),
            totals: $this->totals($currency, $taxCurrency),
            isCreditNote: \in_array($typeCode, self::CREDIT_NOTE_TYPE_CODES, true),
            number: $q->string($r, 'rsm:ExchangedDocument/ram:ID'),
            issueDate: $this->date($r, 'rsm:ExchangedDocument/ram:IssueDateTime'),
            typeCode: $typeCode,
            currency: $currency,
            taxCurrency: $taxCurrency,
            dueDate: $terms === null ? null : $this->date($terms, 'ram:DueDateDateTime'),
            taxPointDate: $settlement === null ? null : $this->date($settlement, 'ram:ApplicableTradeTax/ram:TaxPointDate'),
            buyerReference: $agreement === null ? null : $q->string($agreement, 'ram:BuyerReference'),
            orderReference: $agreement === null ? null : $q->string($agreement, 'ram:BuyerOrderReferencedDocument/ram:IssuerAssignedID'),
            salesOrderReference: $agreement === null ? null : $q->string($agreement, 'ram:SellerOrderReferencedDocument/ram:IssuerAssignedID'),
            contractReference: $agreement === null ? null : $q->string($agreement, 'ram:ContractReferencedDocument/ram:IssuerAssignedID'),
            projectReference: $agreement === null ? null : $q->string($agreement, 'ram:SpecifiedProcuringProject/ram:ID'),
            accountingCost: $settlement === null ? null : $q->string($settlement, 'ram:ReceivableSpecifiedTradeAccountingAccount/ram:ID'),
            customizationId: $q->string($r, 'rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID'),
            profileId: $q->string($r, 'rsm:ExchangedDocumentContext/ram:BusinessProcessSpecifiedDocumentContextParameter/ram:ID'),
            notes: $notes,
            payee: $payee === null ? null : $this->party($payee, nameOnly: true, creditorId: $creditorIdentifier),
            delivery: $this->delivery(),
            period: $settlement === null ? null : $this->headerPeriod($settlement),
            paymentMeans: $this->paymentMeans($terms),
            paymentTerms: $terms === null ? null : $q->string($terms, 'ram:Description'),
            allowancesCharges: $settlement === null ? [] : $this->allowancesCharges($settlement),
            vatBreakdown: $this->vatBreakdown(),
            lines: \array_map(
                $this->line(...),
                $q->elements($r, 'rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem'),
            ),
            precedingInvoices: $this->precedingInvoices(),
            attachments: $this->attachments(),
            taxRepresentative: $this->taxRepresentative(),
            receivingAdviceReference: $delivery === null ? null : $q->string($delivery, 'ram:ReceivingAdviceReferencedDocument/ram:IssuerAssignedID'),
            despatchAdviceReference: $delivery === null ? null : $q->string($delivery, 'ram:DespatchAdviceReferencedDocument/ram:IssuerAssignedID'),
            tenderOrLotReference: $agreement === null
                ? null
                : $q->string($agreement, "ram:AdditionalReferencedDocument[normalize-space(ram:TypeCode) = '" . self::TENDER_TYPE_CODE . "']/ram:IssuerAssignedID"),
            noteSubjectCodes: $noteSubjectCodes,
        );
    }

    /**
     * BT-22 with its subject code (BT-21), keyed by the index of the note.
     * A note without content is skipped, as in UBL, together with its code.
     *
     * @return array{list<string>, array<int, string>}
     */
    private function notes(): array
    {
        $q = $this->q;
        $notes = [];
        $codes = [];
        foreach ($q->elements($this->root, 'rsm:ExchangedDocument/ram:IncludedNote') as $note) {
            $content = $q->string($note, 'ram:Content');
            if ($content === null) {
                continue;
            }
            $code = $q->string($note, 'ram:SubjectCode');
            if ($code !== null) {
                $codes[\count($notes)] = $code;
            }
            $notes[] = $content;
        }

        return [$notes, $codes];
    }

    /**
     * CII writes dates as a string with a format qualifier. EN 16931 allows
     * only "102" (CCYYMMDD). A missing qualifier is read as 102 when the
     * value fits it; any other qualifier is refused rather than guessed at.
     *
     * @throws InvalidValueException
     */
    private function date(\DOMNode $context, string $path): ?\DateTimeImmutable
    {
        $element = $this->q->element($context, $path . self::DATE_CHILD);
        if ($element === null) {
            return null;
        }
        $value = \trim($element->textContent);
        if ($value === '') {
            return null;
        }
        $format = \trim($element->getAttribute('format'));
        if ($format !== '' && $format !== '102') {
            throw new InvalidValueException(\sprintf(
                '"%s" in %s uses date format "%s"; only format 102 (CCYYMMDD) is supported.',
                $value,
                $path,
                $format,
            ));
        }
        if (
            \preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m) !== 1
            || !\checkdate((int) $m[2], (int) $m[3], (int) $m[1])
        ) {
            throw new InvalidValueException(\sprintf('"%s" in %s is not a date in format 102 (CCYYMMDD).', $value, $path));
        }

        return new \DateTimeImmutable(\sprintf('%s-%s-%s 00:00:00', $m[1], $m[2], $m[3]), new \DateTimeZone('UTC'));
    }

    /** BG-11: the seller's tax representative, named only by ram:Name (BT-62). */
    private function taxRepresentative(): ?Party
    {
        $party = $this->agreement === null ? null : $this->q->element($this->agreement, 'ram:SellerTaxRepresentativeTradeParty');

        return $party === null ? null : $this->party($party, nameOnly: true);
    }

    /**
     * @param bool        $nameOnly   a payee or tax representative: its ram:Name is its only
     *                                name (BT-59 / BT-62), kept where the UBL reader keeps
     *                                it, as the party name in Party::tradingName
     * @param ?Identifier $creditorId the bank assigned creditor identifier (BT-90), a
     *                                settlement term in CII; UBL carries it as an
     *                                identifier of the payee, else of the seller, with
     *                                scheme SEPA, and so does the model
     */
    private function party(?\DOMElement $party, bool $nameOnly = false, ?Identifier $creditorId = null): Party
    {
        if ($party === null) {
            return $creditorId === null ? new Party() : new Party(identifiers: [$creditorId]);
        }
        $q = $this->q;

        $vatId = null;
        $taxRegistrationId = null;
        foreach ($q->elements($party, 'ram:SpecifiedTaxRegistration/ram:ID') as $registration) {
            $id = \trim($registration->textContent);
            if ($id === '') {
                continue;
            }
            // VA = VAT identifier (BT-31 / BT-48), FC = tax number (BT-32).
            $scheme = \strtoupper(\trim($registration->getAttribute('schemeID')));
            if ($scheme === 'VA') {
                $vatId ??= $id;
            } elseif ($scheme === 'FC') {
                $taxRegistrationId ??= $id;
            }
        }

        $identifiers = [];
        foreach ($q->elements($party, 'ram:ID | ram:GlobalID') as $id) {
            $identifier = self::identifier($id);
            if ($identifier !== null) {
                $identifiers[] = $identifier;
            }
        }
        if ($creditorId !== null) {
            $identifiers[] = $creditorId;
        }

        $contact = $q->element($party, 'ram:DefinedTradeContact');

        return new Party(
            name: $nameOnly ? null : $q->string($party, 'ram:Name'),
            tradingName: $nameOnly ? $q->string($party, 'ram:Name') : $q->string($party, 'ram:SpecifiedLegalOrganization/ram:TradingBusinessName'),
            endpoint: self::identifier($q->element($party, 'ram:URIUniversalCommunication/ram:URIID')),
            identifiers: $identifiers,
            legalId: self::identifier($q->element($party, 'ram:SpecifiedLegalOrganization/ram:ID')),
            vatId: $vatId,
            taxRegistrationId: $taxRegistrationId,
            legalForm: $q->string($party, 'ram:Description'),
            address: $this->address($q->element($party, 'ram:PostalTradeAddress')),
            contact: $contact === null ? null : new Contact(
                name: $q->string($contact, 'ram:PersonName') ?? $q->string($contact, 'ram:DepartmentName'),
                phone: $q->string($contact, 'ram:TelephoneUniversalCommunication/ram:CompleteNumber'),
                email: $q->string($contact, 'ram:EmailURIUniversalCommunication/ram:URIID'),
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
            street: $q->string($address, 'ram:LineOne'),
            additionalStreet: $q->string($address, 'ram:LineTwo'),
            city: $q->string($address, 'ram:CityName'),
            postalCode: $q->string($address, 'ram:PostcodeCode'),
            subdivision: $q->string($address, 'ram:CountrySubDivisionName'),
            countryCode: $q->string($address, 'ram:CountryID'),
            lines: $q->strings($address, 'ram:LineThree'),
        );
    }

    /**
     * ApplicableHeaderTradeDelivery is mandatory in CII and usually empty, so
     * it only becomes a Delivery when it names a place, a party or a date.
     */
    private function delivery(): ?Delivery
    {
        $delivery = $this->deliveryElement;
        if ($delivery === null) {
            return null;
        }
        $q = $this->q;
        $shipTo = $q->element($delivery, 'ram:ShipToTradeParty');
        $date = $this->date($delivery, 'ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime');
        if ($shipTo === null && $date === null) {
            return null;
        }

        return new Delivery(
            date: $date,
            locationId: $shipTo === null ? null : self::identifier($q->element($shipTo, 'ram:ID | ram:GlobalID')),
            address: $shipTo === null ? null : $this->address($q->element($shipTo, 'ram:PostalTradeAddress')),
            partyName: $shipTo === null ? null : $q->string($shipTo, 'ram:Name'),
        );
    }

    /**
     * BG-14 with the VAT point date code (BT-8), which CII keeps on the VAT
     * breakdown and UBL, like the model, on the invoicing period. A code
     * without a period is a period of its own, as in UBL.
     */
    private function headerPeriod(\DOMElement $settlement): ?Period
    {
        $period = $this->period($settlement);
        $code = $this->q->string($settlement, 'ram:ApplicableTradeTax/ram:DueDateTypeCode[normalize-space(.) != ""]');
        if ($code === null) {
            return $period;
        }

        return new Period($period?->start, $period?->end, self::VAT_DATE_CODES[$code] ?? $code);
    }

    private function period(\DOMElement $context): ?Period
    {
        $period = $this->q->element($context, 'ram:BillingSpecifiedPeriod');

        return $period === null ? null : new Period(
            start: $this->date($period, 'ram:StartDateTime'),
            end: $this->date($period, 'ram:EndDateTime'),
        );
    }

    /**
     * CII keeps the remittance information (BT-83) and the mandate (BT-89)
     * once on the settlement, while the model has them per payment means:
     * every means gets the same values.
     *
     * @return list<PaymentMeans>
     */
    private function paymentMeans(?\DOMElement $terms): array
    {
        $settlement = $this->settlement;
        if ($settlement === null) {
            return [];
        }
        $q = $this->q;
        $remittance = $q->string($settlement, 'ram:PaymentReference');
        $mandateId = $terms === null ? null : $q->string($terms, 'ram:DirectDebitMandateID');

        $result = [];
        foreach ($q->elements($settlement, 'ram:SpecifiedTradeSettlementPaymentMeans') as $means) {
            $accountId = $q->string($means, 'ram:PayeePartyCreditorFinancialAccount/ram:IBANID')
                ?? $q->string($means, 'ram:PayeePartyCreditorFinancialAccount/ram:ProprietaryID');
            $card = $q->element($means, 'ram:ApplicableTradeSettlementFinancialCard');
            $result[] = new PaymentMeans(
                code: $q->string($means, 'ram:TypeCode'),
                description: $q->string($means, 'ram:Information'),
                remittance: $remittance,
                account: $accountId === null ? null : new BankAccount(
                    id: $accountId,
                    name: $q->string($means, 'ram:PayeePartyCreditorFinancialAccount/ram:AccountName'),
                    institutionId: $q->string($means, 'ram:PayeeSpecifiedCreditorFinancialInstitution/ram:BICID'),
                ),
                mandateId: $mandateId,
                debitedAccountId: $q->string($means, 'ram:PayerPartyDebtorFinancialAccount/ram:IBANID'),
                cardNumber: $card === null ? null : $q->string($card, 'ram:ID'),
                cardHolderName: $card === null ? null : $q->string($card, 'ram:CardholderName'),
            );
        }

        return $result;
    }

    /** @return list<AllowanceCharge> */
    private function allowancesCharges(\DOMElement $context): array
    {
        $q = $this->q;
        $result = [];
        foreach ($q->elements($context, 'ram:SpecifiedTradeAllowanceCharge') as $element) {
            $result[] = new AllowanceCharge(
                isCharge: $q->bool($element, 'ram:ChargeIndicator/udt:Indicator') ?? false,
                amount: $q->decimal($element, 'ram:ActualAmount'),
                baseAmount: $q->decimal($element, 'ram:BasisAmount'),
                percentage: $q->decimal($element, 'ram:CalculationPercent'),
                reasonCode: $q->string($element, 'ram:ReasonCode'),
                reason: $q->string($element, 'ram:Reason'),
                vatCategory: $q->string($element, 'ram:CategoryTradeTax/ram:CategoryCode'),
                vatRate: $q->decimal($element, 'ram:CategoryTradeTax/ram:RateApplicablePercent'),
            );
        }

        return $result;
    }

    /**
     * BT-110 and BT-111 are both ram:TaxTotalAmount, told apart only by
     * their currencyID. Without one, the first amount is the document's.
     */
    private function totals(?string $currency, ?string $taxCurrency): Totals
    {
        $q = $this->q;
        $summation = $this->settlement === null
            ? null
            : $q->element($this->settlement, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation');
        $amount = static fn(string $name) => $summation === null ? null : $q->decimal($summation, $name);

        $taxAmount = null;
        $taxAmountInTaxCurrency = null;
        $taxTotals = $summation === null ? [] : $q->elements($summation, 'ram:TaxTotalAmount');
        foreach ($taxTotals as $index => $total) {
            $amountCurrency = \trim($total->getAttribute('currencyID'));
            $isTaxCurrency = $taxCurrency !== null && $taxCurrency !== $currency
                && ($amountCurrency !== '' ? $amountCurrency === $taxCurrency : $index > 0);
            if ($isTaxCurrency) {
                $taxAmountInTaxCurrency ??= $q->decimal($total, '.');
            } else {
                $taxAmount ??= $q->decimal($total, '.');
            }
        }

        return new Totals(
            lineNetAmount: $amount('ram:LineTotalAmount'),
            allowances: $amount('ram:AllowanceTotalAmount'),
            charges: $amount('ram:ChargeTotalAmount'),
            taxExclusive: $amount('ram:TaxBasisTotalAmount'),
            taxAmount: $taxAmount,
            taxAmountInTaxCurrency: $taxAmountInTaxCurrency,
            taxInclusive: $amount('ram:GrandTotalAmount'),
            prepaid: $amount('ram:TotalPrepaidAmount'),
            rounding: $amount('ram:RoundingAmount'),
            payable: $amount('ram:DuePayableAmount'),
        );
    }

    /** @return list<VatSubtotal> */
    private function vatBreakdown(): array
    {
        if ($this->settlement === null) {
            return [];
        }
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->settlement, 'ram:ApplicableTradeTax') as $tax) {
            $type = $q->string($tax, 'ram:TypeCode');
            if ($type !== null && \strtoupper($type) !== 'VAT') {
                continue;
            }
            $result[] = new VatSubtotal(
                category: $q->string($tax, 'ram:CategoryCode'),
                rate: $q->decimal($tax, 'ram:RateApplicablePercent'),
                taxableAmount: $q->decimal($tax, 'ram:BasisAmount'),
                taxAmount: $q->decimal($tax, 'ram:CalculatedAmount'),
                exemptionReasonCode: $q->string($tax, 'ram:ExemptionReasonCode'),
                exemptionReason: $q->string($tax, 'ram:ExemptionReason'),
            );
        }

        return $result;
    }

    private function line(\DOMElement $line): InvoiceLine
    {
        $q = $this->q;
        $agreement = $q->element($line, 'ram:SpecifiedLineTradeAgreement');
        $settlement = $q->element($line, 'ram:SpecifiedLineTradeSettlement');
        $product = 'ram:SpecifiedTradeProduct';
        $quantity = 'ram:SpecifiedLineTradeDelivery/ram:BilledQuantity';
        $netPrice = 'ram:NetPriceProductTradePrice';
        $object = "ram:AdditionalReferencedDocument[normalize-space(ram:TypeCode) = '" . self::OBJECT_TYPE_CODE . "']";
        $classifications = [];
        foreach ($q->elements($line, $product . '/ram:DesignatedProductClassification/ram:ClassCode') as $code) {
            $value = \trim($code->textContent);
            if ($value !== '') {
                $listId = \trim($code->getAttribute('listID'));
                $listVersionId = \trim($code->getAttribute('listVersionID'));
                $classifications[] = new Identifier($value, $listId === '' ? null : $listId, $listVersionId === '' ? null : $listVersionId);
            }
        }
        $attributes = [];
        foreach ($q->elements($line, $product . '/ram:ApplicableProductCharacteristic') as $characteristic) {
            $attributes[] = new ItemAttribute($q->string($characteristic, 'ram:Description'), $q->string($characteristic, 'ram:Value'));
        }

        return new InvoiceLine(
            id: $q->string($line, 'ram:AssociatedDocumentLineDocument/ram:LineID'),
            note: $q->string($line, 'ram:AssociatedDocumentLineDocument/ram:IncludedNote/ram:Content'),
            quantity: $q->decimal($line, $quantity),
            unitCode: $q->attribute($line, $quantity, 'unitCode'),
            netAmount: $settlement === null
                ? null
                : $q->decimal($settlement, 'ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount'),
            itemName: $q->string($line, $product . '/ram:Name'),
            itemDescription: $q->string($line, $product . '/ram:Description'),
            sellerItemId: $q->string($line, $product . '/ram:SellerAssignedID'),
            buyerItemId: $q->string($line, $product . '/ram:BuyerAssignedID'),
            standardItemId: self::identifier($q->element($line, $product . '/ram:GlobalID')),
            vatCategory: $settlement === null ? null : $q->string($settlement, 'ram:ApplicableTradeTax/ram:CategoryCode'),
            vatRate: $settlement === null ? null : $q->decimal($settlement, 'ram:ApplicableTradeTax/ram:RateApplicablePercent'),
            unitPrice: $agreement === null ? null : $q->decimal($agreement, $netPrice . '/ram:ChargeAmount'),
            priceBaseQuantity: $agreement === null ? null : $q->decimal($agreement, $netPrice . '/ram:BasisQuantity'),
            period: $settlement === null ? null : $this->period($settlement),
            allowancesCharges: $settlement === null ? [] : $this->allowancesCharges($settlement),
            accountingCost: $settlement === null
                ? null
                : $q->string($settlement, 'ram:ReceivableSpecifiedTradeAccountingAccount/ram:ID'),
            orderLineReference: $agreement === null
                ? null
                : $q->string($agreement, 'ram:BuyerOrderReferencedDocument/ram:LineID'),
            priceAllowanceCharge: $agreement === null ? null : $this->priceDiscount($agreement),
            priceBaseQuantityUnitCode: $agreement === null ? null : $q->attribute($agreement, $netPrice . '/ram:BasisQuantity', 'unitCode'),
            classifications: $classifications,
            originCountry: $q->string($line, $product . '/ram:OriginTradeCountry/ram:ID'),
            attributes: $attributes,
            objectId: $settlement === null ? null : $q->string($settlement, $object . '/ram:IssuerAssignedID'),
            objectIdScheme: $settlement === null ? null : $q->string($settlement, $object . '/ram:ReferenceTypeCode'),
        );
    }

    /**
     * The gross price (BT-148) and the price discount (BT-147), held like UBL
     * holds them: one allowance on the price whose base amount is the gross
     * price. A gross price without a discount leaves the amount null.
     */
    private function priceDiscount(\DOMElement $agreement): ?AllowanceCharge
    {
        $q = $this->q;
        $gross = $q->element($agreement, 'ram:GrossPriceProductTradePrice');
        if ($gross === null) {
            return null;
        }
        $discount = $q->element($gross, 'ram:AppliedTradeAllowanceCharge');

        return new AllowanceCharge(
            isCharge: $discount === null ? false : $q->bool($discount, 'ram:ChargeIndicator/udt:Indicator') ?? false,
            amount: $discount === null ? null : $q->decimal($discount, 'ram:ActualAmount'),
            baseAmount: $q->decimal($gross, 'ram:ChargeAmount'),
        );
    }

    /** @return list<DocumentReference> */
    private function precedingInvoices(): array
    {
        if ($this->settlement === null) {
            return [];
        }
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->settlement, 'ram:InvoiceReferencedDocument') as $reference) {
            $number = $q->string($reference, 'ram:IssuerAssignedID');
            if ($number !== null) {
                $result[] = new DocumentReference($number, $this->date($reference, 'ram:FormattedIssueDateTime'));
            }
        }

        return $result;
    }

    /**
     * AdditionalReferencedDocument with type code 916 is a supporting
     * document (BG-24); with code 130 it is the invoiced object identifier
     * (BT-18), which the model, like UBL, keeps among the attachments with
     * that type code and its scheme (BT-18-1, ReferenceTypeCode). Code 50
     * is the tender or lot reference (BT-17), read into its own term.
     *
     * @return list<Attachment>
     */
    private function attachments(): array
    {
        if ($this->agreement === null) {
            return [];
        }
        $q = $this->q;
        $result = [];
        foreach ($q->elements($this->agreement, 'ram:AdditionalReferencedDocument') as $reference) {
            $typeCode = $q->string($reference, 'ram:TypeCode');
            if ($typeCode !== '916' && $typeCode !== self::OBJECT_TYPE_CODE) {
                continue;
            }
            $binary = $q->element($reference, 'ram:AttachmentBinaryObject');
            $attribute = static function (string $name) use ($binary): ?string {
                $value = $binary === null ? '' : \trim($binary->getAttribute($name));

                return $value === '' ? null : $value;
            };
            $result[] = new Attachment(
                id: $q->string($reference, 'ram:IssuerAssignedID'),
                description: $q->string($reference, 'ram:Name'),
                filename: $attribute('filename'),
                mimeCode: $attribute('mimeCode'),
                externalUri: $q->string($reference, 'ram:URIID'),
                base64: $binary?->textContent,
                typeCode: $typeCode === self::OBJECT_TYPE_CODE ? $typeCode : null,
                idScheme: $typeCode === self::OBJECT_TYPE_CODE ? $q->string($reference, 'ram:ReferenceTypeCode') : null,
            );
        }

        return $result;
    }
}
