<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\PaymentMeans;

/**
 * Belgian payment conventions as EN 16931 payment means.
 *
 * The structured communication has no business term of its own; it goes into
 * the remittance information (BT-83), where StructuredCommunication::fromInvoice()
 * finds it again.
 */
final class BelgianPayment
{
    private function __construct() {}

    /**
     * A bank transfer to an IBAN, with the structured communication as BT-83.
     *
     * The IBAN is compacted and upper-cased, not checked (Extra\SanityRules
     * checks it). The structured communication is written as its twelve
     * digits (see docs/countries/be.md for why).
     *
     * @param string $code UNTDID 4461: "30" credit transfer, "58" SEPA credit transfer
     */
    public static function bankTransfer(
        string $iban,
        ?StructuredCommunication $communication = null,
        ?string $bic = null,
        ?string $accountName = null,
        string $code = '30',
    ): PaymentMeans {
        return new PaymentMeans(
            code: $code,
            remittance: $communication?->digits,
            account: new BankAccount(\strtoupper(\preg_replace('/\s+/', '', $iban) ?? $iban), $accountName, $bic),
        );
    }
}
