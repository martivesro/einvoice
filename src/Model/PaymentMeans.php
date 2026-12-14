<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/** BG-16: one way the invoice can be paid. A document may carry several. */
final readonly class PaymentMeans
{
    public function __construct(
        /** BT-81: UNTDID 4461 code, e.g. "30" credit transfer, "58" SEPA credit transfer. */
        public ?string $code = null,
        /** BT-82 */
        public ?string $description = null,
        /** BT-83: remittance information the payer must quote. */
        public ?string $remittance = null,
        public ?BankAccount $account = null,
        /** BT-89 */
        public ?string $mandateId = null,
        /** BT-91 */
        public ?string $debitedAccountId = null,
        /** Credit notes carry the due date here instead of on the header. */
        public ?\DateTimeImmutable $dueDate = null,
        /** BT-87: payment card primary account number, which should never be complete on an invoice. */
        public ?string $cardNumber = null,
        /** The card network (e.g. VISA, MasterCard), which UBL requires next to the card number; not an EN 16931 term. */
        public ?string $cardNetworkId = null,
        /** BT-88 */
        public ?string $cardHolderName = null,
    ) {}
}
