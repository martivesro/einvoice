<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\PaymentMeans;

/**
 * Danish payment conventions as EN 16931 payment means, in the shape the
 * Danish Peppol rules check (DK-R-005 to DK-R-011). Between Danish parties
 * only codes 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 and 97 are allowed, so
 * a plain credit transfer (30) is not: use a domestic account transfer (42
 * or 31) or SEPA (58, InvoiceBuilder::creditTransfer() with code "58").
 *
 * For a payment slip (FIK, giro) see PaymentSlip::paymentMeans().
 *
 * Values lose their spaces but are not checked here; the validator says
 * what is wrong.
 */
final class DanishPayment
{
    private function __construct() {}

    /**
     * A transfer to a Danish bank account: the 4-digit registration number
     * (BT-86, reg.nr.) and the account number (BT-84, kontonummer), as
     * DK-R-006 wants both.
     *
     * @param string $code UNTDID 4461: "42" payment to bank account, or "31" debit transfer
     */
    public static function bankTransfer(
        string $registrationNumber,
        string $accountNumber,
        ?string $paymentId = null,
        ?string $accountName = null,
        string $code = '42',
    ): PaymentMeans {
        return new PaymentMeans(
            code: $code,
            remittance: $paymentId === null ? null : \trim($paymentId),
            account: new BankAccount(self::compact($accountNumber), $accountName, self::compact($registrationNumber)),
        );
    }

    /**
     * A direct debit (code 49), e.g. through Betalingsservice: the mandate
     * reference (BT-89) and the debited account (BT-91), as DK-R-007 wants both.
     */
    public static function directDebit(string $mandateId, string $debitedAccount, ?string $paymentId = null): PaymentMeans
    {
        return new PaymentMeans(
            code: '49',
            remittance: $paymentId === null ? null : \trim($paymentId),
            mandateId: \trim($mandateId),
            debitedAccountId: self::compact($debitedAccount),
        );
    }

    private static function compact(string $value): string
    {
        return \preg_replace('/[\s-]+/', '', $value) ?? $value;
    }
}
