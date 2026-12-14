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

        return new Invoice(
            seller: $this->party($agreement === null ? null : $q->element($agreement, 'ram:SellerTradeParty')),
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
            notes: $q->strings($r, 'rsm:ExchangedDocument/ram:IncludedNote/ram:Content'),
            payee: $payee === null ? null : $this->party($payee, nameOnly: true),
            delivery: $this->delivery(),
            period: $settlement === null ? null : $this->period($settlement),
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
        );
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
     * @param bool $nameOnly a payee or tax representative: its ram:Name is its only
     *                       name (BT-59 / BT-62), kept where the UBL reader keeps
     *                       it, as the party name in Party::tradingName
     */
    private function party(?\DOMElement $party, bool $nameOnly = false): Party
    {
        if ($party === null) {
            return new Party();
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
     * Only AdditionalReferencedDocument with type code 916 is a supporting
     * document (BG-24). Code 50 (tender, BT-17) and 130 (invoiced object,
     * BT-18) share the element but are not attachments.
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
            if ($q->string($reference, 'ram:TypeCode') !== '916') {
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
            );
        }

        return $result;
    }
}
