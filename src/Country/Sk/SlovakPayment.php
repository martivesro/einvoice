<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\PaymentMeans;

/**
 * Slovak payment conventions as EN 16931 payment means.
 *
 * The variable symbol has no business term of its own; it goes into the
 * remittance information (BT-83), where VariableSymbol::fromInvoice() finds
 * it again with the most confidence.
 */
final class SlovakPayment
{
    private function __construct() {}

    /**
     * A bank transfer to an IBAN, with the variable symbol as BT-83.
     *
     * The IBAN is compacted and upper-cased; the variable symbol loses its
     * spaces. Neither is checked here (Extra\SanityRules checks the IBAN).
     *
     * @param string $code UNTDID 4461: "30" credit transfer, "58" SEPA credit transfer
     */
    public static function bankTransfer(
        string $iban,
        ?string $variableSymbol = null,
        ?string $bic = null,
        ?string $accountName = null,
        string $code = '30',
    ): PaymentMeans {
        return new PaymentMeans(
            code: $code,
            remittance: $variableSymbol === null ? null : self::compact($variableSymbol),
            account: new BankAccount(\strtoupper(self::compact($iban)), $accountName, $bic),
        );
    }

    private static function compact(string $value): string
    {
        return \preg_replace('/\s+/', '', $value) ?? $value;
    }
}
