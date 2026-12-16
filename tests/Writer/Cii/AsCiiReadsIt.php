<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Cii;

use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Tests\Validation\Copy;

/**
 * The model as reading the CII the writer wrote gives it back: the input with
 * exactly the conversions the writer documents, and nothing else.
 *
 * - The card network is not an EN 16931 term and CII has no element for it.
 * - The remittance information (BT-83) and the mandate reference (BT-89) are
 *   once per document in CII; the reader gives every payment means the value.
 * - A due date on a payment means (how UBL credit notes carry BT-9) goes to
 *   the one place CII has, the payment terms, and is read back from there.
 * - The bank assigned creditor identifier (BT-90) is CreditorReferenceID,
 *   taken from the payee when it has one, else from the seller; the reader
 *   appends it to the identifiers of the payee, else the seller. A seller's
 *   creditor identifier thus moves to a payee that has none.
 * - Identifiers without a scheme are ram:ID, with one ram:GlobalID, and the
 *   schema puts every ram:ID first.
 */
final class AsCiiReadsIt
{
    private function __construct() {}

    public static function expected(Invoice $invoice): Invoice
    {
        $remittance = self::first($invoice->paymentMeans, static fn(PaymentMeans $m): ?string => $m->remittance);
        $mandate = self::first($invoice->paymentMeans, static fn(PaymentMeans $m): ?string => $m->mandateId);
        $dueDate = $invoice->dueDate;
        foreach ($invoice->paymentMeans as $means) {
            $dueDate ??= $means->dueDate;
        }
        $payee = $invoice->payee;
        $creditorOnPayee = $payee !== null && \array_filter($payee->identifiers, static fn(Identifier $i): bool => $i->scheme === 'SEPA') !== [];
        $sellerCreditor = $creditorOnPayee ? null : self::creditor($invoice->seller);
        if ($payee !== null && $sellerCreditor !== null) {
            $payee = Copy::with($payee, ['identifiers' => [...$payee->identifiers, $sellerCreditor]]);
            $seller = $invoice->seller;
            $invoice = Copy::with($invoice, [
                'seller' => Copy::with($seller, ['identifiers' => \array_values(\array_filter($seller->identifiers, static fn(Identifier $i): bool => $i !== $sellerCreditor))]),
                'payee' => $payee,
            ]);
            $creditorOnPayee = true;
        }

        return Copy::with($invoice, [
            'dueDate' => $dueDate,
            'paymentMeans' => \array_map(static fn(PaymentMeans $m): PaymentMeans => Copy::with($m, [
                'cardNetworkId' => null,
                'remittance' => $remittance,
                'mandateId' => $mandate,
                'dueDate' => null,
            ]), $invoice->paymentMeans),
            'seller' => self::party($invoice->seller, creditor: !$creditorOnPayee),
            'buyer' => self::party($invoice->buyer, creditor: false),
            'payee' => $invoice->payee === null ? null : self::party($invoice->payee, creditor: true),
            'taxRepresentative' => $invoice->taxRepresentative === null ? null : self::party($invoice->taxRepresentative, creditor: false),
        ]);
    }

    private static function creditor(Party $party): ?Identifier
    {
        foreach ($party->identifiers as $identifier) {
            if ($identifier->scheme === 'SEPA') {
                return $identifier;
            }
        }

        return null;
    }

    private static function party(Party $party, bool $creditor): Party
    {
        $creditorId = null;
        $withoutScheme = [];
        $withScheme = [];
        foreach ($party->identifiers as $identifier) {
            if ($creditor && $creditorId === null && $identifier->scheme === 'SEPA') {
                $creditorId = $identifier;
            } elseif ($identifier->scheme === null) {
                $withoutScheme[] = $identifier;
            } else {
                $withScheme[] = $identifier;
            }
        }
        $identifiers = [...$withoutScheme, ...$withScheme];
        if ($creditorId !== null) {
            $identifiers[] = new Identifier($creditorId->value, 'SEPA');
        }

        return Copy::with($party, ['identifiers' => $identifiers]);
    }

    /**
     * @param list<PaymentMeans>                $means
     * @param \Closure(PaymentMeans): ?string $value
     */
    private static function first(array $means, \Closure $value): ?string
    {
        foreach ($means as $one) {
            $found = $value($one);
            if ($found !== null && \trim($found) !== '') {
                return $found;
            }
        }

        return null;
    }
}
