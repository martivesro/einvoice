<?php

declare(strict_types=1);

namespace Martive\EInvoice\Builder;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Peppol;
use Martive\EInvoice\Validation\Support\Amounts;

/**
 * Builds an Invoice from what a person issuing one knows, and calculates the
 * rest the way EN 16931 checks it.
 *
 * Immutable: every call returns a new builder, so a half-filled builder can
 * serve as a template. Amounts are BigDecimal or decimal strings, never
 * floats; dates are DateTimeInterface or "YYYY-MM-DD" strings and are kept as
 * calendar days (UTC midnight, like the reader returns them).
 *
 * build() calculates, when they are not given: each line net amount (BT-131)
 * as quantity x price / base quantity rounded to two decimals, plus line
 * charges, minus line allowances; allowance and charge amounts from base and
 * percentage; the sums BT-106 to BT-109; the VAT breakdown, one row per VAT
 * category and rate, with the VAT of each row rounded once from its taxable
 * amount (not summed from lines); BT-110, BT-112 and BT-115. It uses the
 * validator's arithmetic (Validation\Support\Amounts): an amount it states
 * from a product (line amount, percentage, VAT) is rounded half away from zero
 * to two decimals, a sum the rules recompute is rounded as they do.
 *
 * Nothing is thrown for a missing term: build() returns what it has and the
 * Validator says what is missing. Only input that cannot be read at all (an
 * amount or date that is not one) throws InvalidValueException.
 */
final class InvoiceBuilder
{
    /** Categories whose VAT is zero by definition, whatever the rate. */
    private const ZERO_VAT_CATEGORIES = ['Z', 'E', 'AE', 'K', 'G', 'O'];

    private string $typeCode;
    private ?string $currency = null;
    private ?string $taxCurrency = null;
    private ?BigDecimal $taxAmountInTaxCurrency = null;
    private ?string $customizationId = null;
    private ?string $profileId = null;
    private Party $seller;
    private Party $buyer;
    private ?Party $payee = null;
    private ?Party $taxRepresentative = null;
    private ?\DateTimeImmutable $dueDate = null;
    private ?\DateTimeImmutable $taxPointDate = null;
    private ?Period $period = null;
    private ?Delivery $delivery = null;
    private ?string $buyerReference = null;
    private ?string $orderReference = null;
    private ?string $salesOrderReference = null;
    private ?string $contractReference = null;
    private ?string $projectReference = null;
    private ?string $accountingCost = null;
    private ?string $receivingAdviceReference = null;
    private ?string $despatchAdviceReference = null;
    private ?string $tenderOrLotReference = null;
    /** @var list<string> */
    private array $notes = [];
    /** @var array<int, string> */
    private array $noteSubjectCodes = [];
    private ?string $paymentTerms = null;
    /** @var list<PaymentMeans> */
    private array $paymentMeans = [];
    private ?BigDecimal $prepaid = null;
    private ?BigDecimal $rounding = null;
    /** @var list<InvoiceLine> */
    private array $lines = [];
    /** @var list<AllowanceCharge> */
    private array $allowancesCharges = [];
    /** @var array<string, array{?string, ?string}> category => [reason code, reason] */
    private array $exemptions = [];
    /** @var list<DocumentReference> */
    private array $precedingInvoices = [];
    /** @var list<Attachment> */
    private array $attachments = [];

    private function __construct(
        private readonly bool $isCreditNote,
        private readonly ?string $number,
        private readonly ?\DateTimeImmutable $issueDate,
        string $typeCode,
    ) {
        $this->typeCode = $typeCode;
        $this->seller = new Party();
        $this->buyer = new Party();
    }

    /** A commercial invoice (type code 380 until typeCode() says otherwise). */
    public static function invoice(string $number, \DateTimeInterface|string $issueDate): self
    {
        return new self(false, $number, self::date($issueDate), '380');
    }

    /** A credit note (type code 381 until typeCode() says otherwise), written as a UBL CreditNote. */
    public static function creditNote(string $number, \DateTimeInterface|string $issueDate): self
    {
        return new self(true, $number, self::date($issueDate), '381');
    }

    /** BT-3, e.g. "384" corrected invoice or "386" prepayment invoice. */
    public function typeCode(string $code): self
    {
        $clone = clone $this;
        $clone->typeCode = $code;

        return $clone;
    }

    /** BT-5 */
    public function currency(string $code): self
    {
        $clone = clone $this;
        $clone->currency = $code;

        return $clone;
    }

    /**
     * BT-6 and BT-111: the VAT accounting currency and the VAT total in it.
     * The total is given, not converted: the exchange rate is the seller's.
     */
    public function taxCurrency(string $code, BigDecimal|string|int $vatTotal): self
    {
        $clone = clone $this;
        $clone->taxCurrency = $code;
        $clone->taxAmountInTaxCurrency = self::decimal($vatTotal);

        return $clone;
    }

    /** BT-24 and BT-23 of Peppol BIS Billing 3.0, for a document sent through Peppol. */
    public function peppolBilling(): self
    {
        return $this->specification(Peppol::CUSTOMIZATION_ID, Peppol::PROFILE_ID);
    }

    /** BT-24 and BT-23 of any other specification. */
    public function specification(string $customizationId, ?string $profileId = null): self
    {
        $clone = clone $this;
        $clone->customizationId = $customizationId;
        $clone->profileId = $profileId;

        return $clone;
    }

    /** BG-4. For a Slovak company, Country\Sk\SlovakParty::seller() fills in the identifiers. */
    public function seller(Party $seller): self
    {
        $clone = clone $this;
        $clone->seller = $seller;

        return $clone;
    }

    /** BG-7. For a Slovak company, Country\Sk\SlovakParty::buyer() fills in the identifiers. */
    public function buyer(Party $buyer): self
    {
        $clone = clone $this;
        $clone->buyer = $buyer;

        return $clone;
    }

    /** BG-10, when someone other than the seller receives the payment. */
    public function payee(Party $payee): self
    {
        $clone = clone $this;
        $clone->payee = $payee;

        return $clone;
    }

    /** BG-11 */
    public function taxRepresentative(Party $taxRepresentative): self
    {
        $clone = clone $this;
        $clone->taxRepresentative = $taxRepresentative;

        return $clone;
    }

    /**
     * BT-9. A UBL credit note carries the due date on its payment means, so
     * on a credit note build() moves it to the first payment means that has
     * none of its own.
     */
    public function dueDate(\DateTimeInterface|string $date): self
    {
        $clone = clone $this;
        $clone->dueDate = self::date($date);

        return $clone;
    }

    /** BT-7, when the VAT becomes due on another day than the issue date. */
    public function taxPointDate(\DateTimeInterface|string $date): self
    {
        $clone = clone $this;
        $clone->taxPointDate = self::date($date);

        return $clone;
    }

    /** BG-14 */
    public function invoicingPeriod(\DateTimeInterface|string|null $start, \DateTimeInterface|string|null $end): self
    {
        $clone = clone $this;
        $clone->period = new Period(
            $start === null ? null : self::date($start),
            $end === null ? null : self::date($end),
        );

        return $clone;
    }

    /** BT-72 and, optionally, the rest of BG-13. */
    public function delivery(\DateTimeInterface|string|null $date, ?Delivery $details = null): self
    {
        $clone = clone $this;
        $clone->delivery = new Delivery(
            date: $date === null ? $details?->date : self::date($date),
            locationId: $details?->locationId,
            address: $details?->address,
            partyName: $details?->partyName,
        );

        return $clone;
    }

    /** BT-10: Peppol needs this or an order reference. */
    public function buyerReference(string $reference): self
    {
        $clone = clone $this;
        $clone->buyerReference = $reference;

        return $clone;
    }

    /** BT-13 and BT-14. */
    public function orderReference(?string $purchaseOrder, ?string $salesOrder = null): self
    {
        $clone = clone $this;
        $clone->orderReference = $purchaseOrder;
        $clone->salesOrderReference = $salesOrder;

        return $clone;
    }

    /** BT-12 */
    public function contractReference(string $reference): self
    {
        $clone = clone $this;
        $clone->contractReference = $reference;

        return $clone;
    }

    /** BT-11 */
    public function projectReference(string $reference): self
    {
        $clone = clone $this;
        $clone->projectReference = $reference;

        return $clone;
    }

    /** BT-15 */
    public function receivingAdviceReference(string $reference): self
    {
        $clone = clone $this;
        $clone->receivingAdviceReference = $reference;

        return $clone;
    }

    /** BT-16 */
    public function despatchAdviceReference(string $reference): self
    {
        $clone = clone $this;
        $clone->despatchAdviceReference = $reference;

        return $clone;
    }

    /** BT-17 */
    public function tenderOrLotReference(string $reference): self
    {
        $clone = clone $this;
        $clone->tenderOrLotReference = $reference;

        return $clone;
    }

    /** BT-19 */
    public function accountingCost(string $reference): self
    {
        $clone = clone $this;
        $clone->accountingCost = $reference;

        return $clone;
    }

    /** BG-3: the invoice this document corrects or credits. May be called more than once. */
    public function precedingInvoice(string $number, \DateTimeInterface|string|null $issueDate = null): self
    {
        $clone = clone $this;
        $clone->precedingInvoices[] = new DocumentReference($number, $issueDate === null ? null : self::date($issueDate));

        return $clone;
    }

    /**
     * BT-22, with its subject code (BT-21, UNTDID 4451, e.g. "AAI") when
     * given. Peppol allows one note, unless both parties are German.
     */
    public function note(string $note, ?string $subjectCode = null): self
    {
        $clone = clone $this;
        if ($subjectCode !== null) {
            $clone->noteSubjectCodes[\count($clone->notes)] = $subjectCode;
        }
        $clone->notes[] = $note;

        return $clone;
    }

    /** BT-20 */
    public function paymentTerms(string $terms): self
    {
        $clone = clone $this;
        $clone->paymentTerms = $terms;

        return $clone;
    }

    /** BG-16. For a Slovak bank transfer with a variable symbol, see Country\Sk\SlovakPayment. */
    public function payment(PaymentMeans $means): self
    {
        $clone = clone $this;
        $clone->paymentMeans[] = $means;

        return $clone;
    }

    /**
     * BG-16 for a credit transfer to an account (BT-84), with the remittance
     * information the payer must quote (BT-83). The code is UNTDID 4461: "30"
     * credit transfer, "58" SEPA credit transfer.
     */
    public function creditTransfer(
        string $account,
        ?string $remittance = null,
        ?string $accountName = null,
        ?string $bic = null,
        string $code = '30',
    ): self {
        return $this->payment(new PaymentMeans(
            code: $code,
            remittance: $remittance,
            account: new BankAccount(\strtoupper(\preg_replace('/\s+/', '', $account) ?? $account), $accountName, $bic),
        ));
    }

    /** BT-113: what was paid in advance, e.g. by a prepayment invoice. */
    public function prepaid(BigDecimal|string|int $amount): self
    {
        $clone = clone $this;
        $clone->prepaid = self::decimal($amount);

        return $clone;
    }

    /** BT-114: added to the total to round the amount due, e.g. to 0.05 in cash countries. */
    public function roundingAmount(BigDecimal|string|int $amount): self
    {
        $clone = clone $this;
        $clone->rounding = self::decimal($amount);

        return $clone;
    }

    /**
     * BG-25 in the common shape: an item sold at a net unit price.
     *
     * The net amount is calculated unless given. The VAT rate is null only in
     * category O ("not subject to VAT"). Lines are numbered 1, 2, … unless an
     * id is given.
     *
     * @param list<AllowanceCharge> $allowancesCharges line allowances and charges (BG-27 / BG-28)
     */
    public function line(
        string $name,
        BigDecimal|string|int $quantity,
        string $unitCode,
        BigDecimal|string|int $unitPrice,
        string $vatCategory,
        BigDecimal|string|int|null $vatRate,
        ?string $description = null,
        ?string $id = null,
        BigDecimal|string|int|null $netAmount = null,
        BigDecimal|string|int|null $baseQuantity = null,
        ?string $sellerItemId = null,
        array $allowancesCharges = [],
        ?Period $period = null,
        ?string $note = null,
    ): self {
        return $this->addLine(new InvoiceLine(
            id: $id,
            note: $note,
            quantity: self::decimal($quantity),
            unitCode: $unitCode,
            netAmount: $netAmount === null ? null : self::decimal($netAmount),
            itemName: $name,
            itemDescription: $description,
            sellerItemId: $sellerItemId,
            vatCategory: $vatCategory,
            vatRate: $vatRate === null ? null : self::decimal($vatRate),
            unitPrice: self::decimal($unitPrice),
            priceBaseQuantity: $baseQuantity === null ? null : self::decimal($baseQuantity),
            period: $period,
            allowancesCharges: $allowancesCharges,
            priceBaseQuantityUnitCode: $baseQuantity === null ? null : $unitCode,
        ));
    }

    /**
     * Any line the model can hold. Its id, net amount, net price (from a gross
     * price and price discount) and allowance or charge amounts are calculated
     * by build() when missing; everything else is kept as given.
     */
    public function addLine(InvoiceLine $line): self
    {
        $clone = clone $this;
        $clone->lines[] = $line;

        return $clone;
    }

    /** BG-20: a document level allowance (discount) in a VAT category. */
    public function allowance(
        BigDecimal|string|int $amount,
        string $reason,
        string $vatCategory,
        BigDecimal|string|int|null $vatRate,
        ?string $reasonCode = null,
    ): self {
        return $this->allowanceCharge(new AllowanceCharge(
            isCharge: false,
            amount: self::decimal($amount),
            reasonCode: $reasonCode,
            reason: $reason,
            vatCategory: $vatCategory,
            vatRate: $vatRate === null ? null : self::decimal($vatRate),
        ));
    }

    /** BG-21: a document level charge (surcharge) in a VAT category. */
    public function charge(
        BigDecimal|string|int $amount,
        string $reason,
        string $vatCategory,
        BigDecimal|string|int|null $vatRate,
        ?string $reasonCode = null,
    ): self {
        return $this->allowanceCharge(new AllowanceCharge(
            isCharge: true,
            amount: self::decimal($amount),
            reasonCode: $reasonCode,
            reason: $reason,
            vatCategory: $vatCategory,
            vatRate: $vatRate === null ? null : self::decimal($vatRate),
        ));
    }

    /** Any document level allowance or charge; without an amount, it is calculated from base amount and percentage. */
    public function allowanceCharge(AllowanceCharge $allowanceCharge): self
    {
        $clone = clone $this;
        $clone->allowancesCharges[] = $allowanceCharge;

        return $clone;
    }

    /**
     * BT-121 / BT-120 for every VAT breakdown row of a category that needs an
     * exemption reason (E, AE, K, G, O), e.g. "VATEX-EU-AE" for reverse charge.
     */
    public function vatExemption(string $category, ?string $reasonCode, ?string $reason = null): self
    {
        $clone = clone $this;
        $clone->exemptions[$category] = [$reasonCode, $reason];

        return $clone;
    }

    /** BG-24: a supporting document embedded in the invoice, e.g. the PDF the buyer would otherwise get. */
    public function attach(string $content, string $filename, string $mimeCode, ?string $description = null, ?string $id = null): self
    {
        return $this->attachment(new Attachment(
            id: $id ?? $filename,
            description: $description,
            filename: $filename,
            mimeCode: $mimeCode,
            base64: \base64_encode($content),
        ));
    }

    /** BG-24 in any form the model holds, e.g. a reference by URL. */
    public function attachment(Attachment $attachment): self
    {
        $clone = clone $this;
        $clone->attachments[] = $attachment;

        return $clone;
    }

    public function build(): Invoice
    {
        $lines = [];
        foreach ($this->lines as $index => $line) {
            $lines[] = self::completeLine($line, $index);
        }
        $allowancesCharges = \array_map(
            static fn(AllowanceCharge $allowanceCharge): AllowanceCharge => self::completeAllowanceCharge($allowanceCharge, null),
            $this->allowancesCharges,
        );
        $vatBreakdown = $this->vatBreakdown($lines, $allowancesCharges);

        $lineNetAmount = Amounts::round(Amounts::sum(\array_map(static fn(InvoiceLine $l): ?BigDecimal => $l->netAmount, $lines)));
        $allowances = self::sumOf($allowancesCharges, charges: false);
        $charges = self::sumOf($allowancesCharges, charges: true);
        $taxExclusive = $lineNetAmount->minus(Amounts::orZero($allowances))->plus(Amounts::orZero($charges));
        $taxAmount = Amounts::round(Amounts::sum(\array_map(static fn(VatSubtotal $s): ?BigDecimal => $s->taxAmount, $vatBreakdown)));
        $taxInclusive = $taxExclusive->plus($taxAmount);
        $payable = $taxInclusive->minus(Amounts::orZero($this->prepaid))->plus(Amounts::orZero($this->rounding));

        [$dueDate, $paymentMeans] = $this->placeDueDate();

        return new Invoice(
            seller: $this->seller,
            buyer: $this->buyer,
            totals: new Totals(
                lineNetAmount: $lineNetAmount,
                allowances: $allowances,
                charges: $charges,
                taxExclusive: $taxExclusive,
                taxAmount: $taxAmount,
                taxAmountInTaxCurrency: $this->taxAmountInTaxCurrency,
                taxInclusive: $taxInclusive,
                prepaid: $this->prepaid,
                rounding: $this->rounding,
                payable: $payable,
            ),
            isCreditNote: $this->isCreditNote,
            number: $this->number,
            issueDate: $this->issueDate,
            typeCode: $this->typeCode,
            currency: $this->currency,
            taxCurrency: $this->taxCurrency,
            dueDate: $dueDate,
            taxPointDate: $this->taxPointDate,
            buyerReference: $this->buyerReference,
            orderReference: $this->orderReference,
            salesOrderReference: $this->salesOrderReference,
            contractReference: $this->contractReference,
            projectReference: $this->projectReference,
            accountingCost: $this->accountingCost,
            customizationId: $this->customizationId,
            profileId: $this->profileId,
            notes: $this->notes,
            payee: $this->payee,
            delivery: $this->delivery,
            period: $this->period,
            paymentMeans: $paymentMeans,
            paymentTerms: $this->paymentTerms,
            allowancesCharges: $allowancesCharges,
            vatBreakdown: $vatBreakdown,
            lines: $lines,
            precedingInvoices: $this->precedingInvoices,
            attachments: $this->attachments,
            taxRepresentative: $this->taxRepresentative,
            receivingAdviceReference: $this->receivingAdviceReference,
            despatchAdviceReference: $this->despatchAdviceReference,
            tenderOrLotReference: $this->tenderOrLotReference,
            noteSubjectCodes: $this->noteSubjectCodes,
        );
    }

    /**
     * A credit note keeps its due date on a payment means (UBL has no other
     * place for it); without a payment means to carry it, it stays on the
     * document and the writer says so.
     *
     * @return array{?\DateTimeImmutable, list<PaymentMeans>}
     */
    private function placeDueDate(): array
    {
        if (!$this->isCreditNote || $this->dueDate === null) {
            return [$this->dueDate, $this->paymentMeans];
        }
        $placed = false;
        $paymentMeans = [];
        foreach ($this->paymentMeans as $means) {
            if (!$placed && $means->dueDate === null) {
                $placed = true;
                $means = new PaymentMeans(
                    code: $means->code,
                    description: $means->description,
                    remittance: $means->remittance,
                    account: $means->account,
                    mandateId: $means->mandateId,
                    debitedAccountId: $means->debitedAccountId,
                    dueDate: $this->dueDate,
                    cardNumber: $means->cardNumber,
                    cardNetworkId: $means->cardNetworkId,
                    cardHolderName: $means->cardHolderName,
                );
            }
            $paymentMeans[] = $means;
        }
        if ($placed) {
            return [null, $paymentMeans];
        }

        return [$this->dueDate, $this->paymentMeans];
    }

    private static function completeLine(InvoiceLine $line, int $index): InvoiceLine
    {
        $unitPrice = $line->unitPrice;
        $price = $line->priceAllowanceCharge;
        if ($unitPrice === null && $price?->baseAmount !== null) {
            $unitPrice = $price->baseAmount->minus(Amounts::orZero($price->amount));
        }
        $priceAmount = $line->quantity === null || $unitPrice === null
            ? null
            : Amounts::roundAmount(Amounts::linePrice($line->quantity, $unitPrice, $line->priceBaseQuantity));
        $allowancesCharges = \array_map(
            static fn(AllowanceCharge $allowanceCharge): AllowanceCharge => self::completeAllowanceCharge($allowanceCharge, $priceAmount),
            $line->allowancesCharges,
        );
        $netAmount = $line->netAmount;
        if ($netAmount === null && $priceAmount !== null) {
            $netAmount = $priceAmount
                ->plus(Amounts::orZero(self::sumOf($allowancesCharges, charges: true)))
                ->minus(Amounts::orZero(self::sumOf($allowancesCharges, charges: false)));
        }

        return new InvoiceLine(
            id: $line->id ?? (string) ($index + 1),
            note: $line->note,
            quantity: $line->quantity,
            unitCode: $line->unitCode,
            netAmount: $netAmount,
            itemName: $line->itemName,
            itemDescription: $line->itemDescription,
            sellerItemId: $line->sellerItemId,
            buyerItemId: $line->buyerItemId,
            standardItemId: $line->standardItemId,
            vatCategory: $line->vatCategory,
            vatRate: $line->vatRate,
            unitPrice: $unitPrice,
            priceBaseQuantity: $line->priceBaseQuantity,
            period: $line->period,
            allowancesCharges: $allowancesCharges,
            accountingCost: $line->accountingCost,
            orderLineReference: $line->orderLineReference,
            priceAllowanceCharge: $line->priceAllowanceCharge,
            priceBaseQuantityUnitCode: $line->priceBaseQuantityUnitCode,
            classifications: $line->classifications,
            originCountry: $line->originCountry,
            attributes: $line->attributes,
            objectId: $line->objectId,
            objectIdScheme: $line->objectIdScheme,
        );
    }

    /**
     * Fills in the amount of a percentage allowance or charge: base x
     * percentage, rounded. A line allowance without a base amount is based on
     * the line's price part, which is then recorded as its base (BT-137).
     */
    private static function completeAllowanceCharge(AllowanceCharge $allowanceCharge, ?BigDecimal $lineBase): AllowanceCharge
    {
        if ($allowanceCharge->amount !== null || $allowanceCharge->percentage === null) {
            return $allowanceCharge;
        }
        $base = $allowanceCharge->baseAmount ?? $lineBase;
        if ($base === null) {
            return $allowanceCharge;
        }

        return new AllowanceCharge(
            isCharge: $allowanceCharge->isCharge,
            amount: Amounts::roundAmount(Amounts::percentage($base, $allowanceCharge->percentage)),
            baseAmount: $base,
            percentage: $allowanceCharge->percentage,
            reasonCode: $allowanceCharge->reasonCode,
            reason: $allowanceCharge->reason,
            vatCategory: $allowanceCharge->vatCategory,
            vatRate: $allowanceCharge->vatRate,
        );
    }

    /**
     * BG-23: one row per VAT category and rate, in the order they first
     * appear. The taxable amount adds up line net amounts and charges minus
     * allowances (BR-S-08 and its siblings); the VAT is calculated once per
     * row from it and rounded (BR-CO-17), and is zero in the categories that
     * carry no VAT.
     *
     * @param list<InvoiceLine>     $lines
     * @param list<AllowanceCharge> $allowancesCharges
     *
     * @return list<VatSubtotal>
     */
    private function vatBreakdown(array $lines, array $allowancesCharges): array
    {
        /** @var array<string, array{?string, ?BigDecimal, list<?BigDecimal>}> $groups */
        $groups = [];
        $add = static function (?string $category, ?BigDecimal $rate, ?BigDecimal $amount) use (&$groups): void {
            $key = ($category ?? '') . '|' . ($rate === null ? '' : Amounts::withoutTrailingZeros($rate));
            $groups[$key] ??= [$category, $rate, []];
            $groups[$key][2][] = $amount;
        };
        foreach ($lines as $line) {
            $add($line->vatCategory, $line->vatRate, $line->netAmount);
        }
        foreach ($allowancesCharges as $allowanceCharge) {
            $amount = $allowanceCharge->amount;
            $add($allowanceCharge->vatCategory, $allowanceCharge->vatRate, $allowanceCharge->isCharge ? $amount : $amount?->negated());
        }

        $breakdown = [];
        foreach ($groups as [$category, $rate, $amounts]) {
            $taxable = Amounts::round(Amounts::sum($amounts));
            [$reasonCode, $reason] = $this->exemptions[$category ?? ''] ?? [null, null];
            $breakdown[] = new VatSubtotal(
                category: $category,
                rate: $rate,
                taxableAmount: $taxable,
                taxAmount: self::vat($category, $rate, $taxable),
                exemptionReasonCode: $reasonCode,
                exemptionReason: $reason,
            );
        }

        return $breakdown;
    }

    private static function vat(?string $category, ?BigDecimal $rate, BigDecimal $taxable): ?BigDecimal
    {
        if (\in_array($category, self::ZERO_VAT_CATEGORIES, true) || ($rate !== null && $rate->isZero())) {
            return BigDecimal::zero()->toScale(2);
        }

        return $rate === null ? null : Amounts::roundAmount(Amounts::percentage($taxable, $rate));
    }

    /**
     * BT-107 / BT-108 (or a line's own sums): null when there is none, so that
     * an invoice without allowances does not state a zero sum of them.
     *
     * @param list<AllowanceCharge> $allowancesCharges
     */
    private static function sumOf(array $allowancesCharges, bool $charges): ?BigDecimal
    {
        $amounts = [];
        foreach ($allowancesCharges as $allowanceCharge) {
            if ($allowanceCharge->isCharge === $charges) {
                $amounts[] = $allowanceCharge->amount;
            }
        }

        return $amounts === [] ? null : Amounts::round(Amounts::sum($amounts));
    }

    private static function decimal(BigDecimal|string|int $value): BigDecimal
    {
        try {
            return BigDecimal::of($value);
        } catch (MathException) {
            throw new InvalidValueException(\sprintf('"%s" is not a decimal number.', \is_string($value) ? $value : (string) $value));
        }
    }

    /** The calendar day of a date, as the reader returns it: midnight UTC. */
    private static function date(\DateTimeInterface|string $value): \DateTimeImmutable
    {
        $day = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : \trim($value);
        if (\preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m) !== 1 || !\checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidValueException(\sprintf('"%s" is not a date in the form YYYY-MM-DD.', $day));
        }

        return new \DateTimeImmutable($day . ' 00:00:00', new \DateTimeZone('UTC'));
    }
}
