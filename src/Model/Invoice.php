<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/**
 * An invoice or credit note in the terms of EN 16931, independent of the
 * syntax it was read from. BT / BG numbers refer to that standard.
 *
 * Readers are lenient: a term the standard makes mandatory is still nullable
 * here, because a received document may lack it. Whether the document is
 * acceptable is the validator's question, not the reader's.
 */
final readonly class Invoice
{
    /**
     * @param list<string>            $notes              BT-22
     * @param list<PaymentMeans>      $paymentMeans
     * @param list<AllowanceCharge>   $allowancesCharges  document level
     * @param list<VatSubtotal>       $vatBreakdown
     * @param list<InvoiceLine>       $lines
     * @param list<DocumentReference> $precedingInvoices
     * @param list<Attachment>        $attachments
     * @param array<int, string>      $noteSubjectCodes   BT-21, keyed by the index of the note in $notes
     */
    public function __construct(
        public Party $seller,
        public Party $buyer,
        public Totals $totals,
        /**
         * True when the document is a credit note. UBL: the CreditNote root, whatever the type code.
         * CII and ISDOC have one root for both, so there it follows the type code (BT-3 in CII, DocumentType in ISDOC).
         */
        public bool $isCreditNote = false,
        /** BT-1 */
        public ?string $number = null,
        /** BT-2 */
        public ?\DateTimeImmutable $issueDate = null,
        /** BT-3: UNTDID 1001 code, e.g. "380" invoice, "381" credit note, "384" corrective, "386" prepayment. */
        public ?string $typeCode = null,
        /** BT-5: ISO 4217. */
        public ?string $currency = null,
        /** BT-6 */
        public ?string $taxCurrency = null,
        /** BT-9 */
        public ?\DateTimeImmutable $dueDate = null,
        /** BT-7 */
        public ?\DateTimeImmutable $taxPointDate = null,
        /** BT-10 */
        public ?string $buyerReference = null,
        /** BT-13 */
        public ?string $orderReference = null,
        /** BT-14 */
        public ?string $salesOrderReference = null,
        /** BT-12 */
        public ?string $contractReference = null,
        /** BT-11 */
        public ?string $projectReference = null,
        /** BT-19 */
        public ?string $accountingCost = null,
        /** BT-24: which specification the document claims to follow. */
        public ?string $customizationId = null,
        /** BT-23 */
        public ?string $profileId = null,
        public array $notes = [],
        public ?Party $payee = null,
        public ?Delivery $delivery = null,
        /** BG-14 */
        public ?Period $period = null,
        public array $paymentMeans = [],
        /** BT-20 */
        public ?string $paymentTerms = null,
        public array $allowancesCharges = [],
        public array $vatBreakdown = [],
        public array $lines = [],
        public array $precedingInvoices = [],
        public array $attachments = [],
        /** BG-11: the party that accounts for VAT on the seller's behalf. */
        public ?Party $taxRepresentative = null,
        /** BT-15 */
        public ?string $receivingAdviceReference = null,
        /** BT-16 */
        public ?string $despatchAdviceReference = null,
        /** BT-17: the tender or lot the invoice relates to. */
        public ?string $tenderOrLotReference = null,
        /**
         * BT-21: the subject of a note, a UNTDID 4451 code (e.g. "AAI" general
         * information), keyed by the index of the note in $notes. A note
         * without a subject code has no entry.
         */
        public array $noteSubjectCodes = [],
    ) {}

    /** BT-21 of the note at $index in $notes, or null when it has none. */
    public function noteSubjectCode(int $index): ?string
    {
        return $this->noteSubjectCodes[$index] ?? null;
    }

    /** The due date wherever the syntax put it: the header, else the first payment means that has one. */
    public function effectiveDueDate(): ?\DateTimeImmutable
    {
        if ($this->dueDate !== null) {
            return $this->dueDate;
        }
        foreach ($this->paymentMeans as $means) {
            if ($means->dueDate !== null) {
                return $means->dueDate;
            }
        }

        return null;
    }

    /** The date of supply: the tax point date, else the delivery date, else the end of the invoicing period. */
    public function supplyDate(): ?\DateTimeImmutable
    {
        return $this->taxPointDate ?? $this->delivery->date ?? $this->period?->end;
    }

    /** First account among the payment means that the payer can transfer to. */
    public function firstBankAccount(): ?BankAccount
    {
        foreach ($this->paymentMeans as $means) {
            if ($means->account !== null) {
                return $means->account;
            }
        }

        return null;
    }
}
