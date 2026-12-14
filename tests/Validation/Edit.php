<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation;

use Martive\EInvoice\Model\Invoice;

/**
 * Short ways to change one part of a valid invoice in a test case.
 *
 * Each takes the changes as constructor argument name => value of the part.
 */
final class Edit
{
    private function __construct() {}

    /** @param array<string, mixed> $changes */
    public static function invoice(array $changes, ?Invoice $invoice = null): Invoice
    {
        return Copy::with($invoice ?? ValidInvoices::domestic(), $changes);
    }

    /** @param array<string, mixed> $changes */
    public static function seller(array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();

        return Copy::with($invoice, ['seller' => Copy::with($invoice->seller, $changes)]);
    }

    /** @param array<string, mixed> $changes */
    public static function buyer(array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();

        return Copy::with($invoice, ['buyer' => Copy::with($invoice->buyer, $changes)]);
    }

    /** @param array<string, mixed> $changes */
    public static function totals(array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();

        return Copy::with($invoice, ['totals' => Copy::with($invoice->totals, $changes)]);
    }

    /** @param array<string, mixed> $changes to the line at the index */
    public static function line(int $index, array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();
        $lines = $invoice->lines;
        $lines[$index] = Copy::with($lines[$index], $changes);

        return Copy::with($invoice, ['lines' => $lines]);
    }

    /** @param array<string, mixed> $changes to the document level allowance (index 0) or charge (index 1) */
    public static function allowanceCharge(int $index, array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();
        $list = $invoice->allowancesCharges;
        $list[$index] = Copy::with($list[$index], $changes);

        return Copy::with($invoice, ['allowancesCharges' => $list]);
    }

    /** @param array<string, mixed> $changes to the VAT breakdown row at the index */
    public static function subtotal(int $index, array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();
        $rows = $invoice->vatBreakdown;
        $rows[$index] = Copy::with($rows[$index], $changes);

        return Copy::with($invoice, ['vatBreakdown' => $rows]);
    }

    /** @param array<string, mixed> $changes to the first payment means */
    public static function payment(array $changes, ?Invoice $invoice = null): Invoice
    {
        $invoice ??= ValidInvoices::domestic();

        return Copy::with($invoice, ['paymentMeans' => [Copy::with($invoice->paymentMeans[0], $changes)]]);
    }
}
