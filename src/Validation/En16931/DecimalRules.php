<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * EN 16931 BR-DEC-*: document level amounts, VAT breakdown amounts and line
 * net amounts carry at most two decimals.
 *
 * The count is of the decimals as written: "10.500" has three, even though
 * its value fits in two, because the standard limits the representation.
 * Prices (BT-146 / BT-148) and quantities are deliberately unlimited.
 */
final readonly class DecimalRules implements RuleSet
{
    private const MAX_DECIMALS = 2;

    public function id(): string
    {
        return 'en16931-decimal';
    }

    public function validate(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        $checks = [
            ['BR-DEC-09', 'BT-106', 'sum of invoice line net amounts', $totals->lineNetAmount, null],
            ['BR-DEC-10', 'BT-107', 'sum of allowances on document level', $totals->allowances, null],
            ['BR-DEC-11', 'BT-108', 'sum of charges on document level', $totals->charges, null],
            ['BR-DEC-12', 'BT-109', 'invoice total amount without VAT', $totals->taxExclusive, null],
            ['BR-DEC-13', 'BT-110', 'invoice total VAT amount', $totals->taxAmount, null],
            ['BR-DEC-14', 'BT-112', 'invoice total amount with VAT', $totals->taxInclusive, null],
            ['BR-DEC-15', 'BT-111', 'invoice total VAT amount in accounting currency', $totals->taxAmountInTaxCurrency, null],
            ['BR-DEC-16', 'BT-113', 'paid amount', $totals->prepaid, null],
            ['BR-DEC-17', 'BT-114', 'rounding amount', $totals->rounding, null],
            ['BR-DEC-18', 'BT-115', 'amount due for payment', $totals->payable, null],
        ];
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            $checks[] = $allowanceCharge->isCharge
                ? ['BR-DEC-05', 'BT-99', 'document level charge amount', $allowanceCharge->amount, $where]
                : ['BR-DEC-01', 'BT-92', 'document level allowance amount', $allowanceCharge->amount, $where];
            $checks[] = $allowanceCharge->isCharge
                ? ['BR-DEC-06', 'BT-100', 'document level charge base amount', $allowanceCharge->baseAmount, $where]
                : ['BR-DEC-02', 'BT-93', 'document level allowance base amount', $allowanceCharge->baseAmount, $where];
        }
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            $checks[] = ['BR-DEC-19', 'BT-116', 'VAT category taxable amount', $subtotal->taxableAmount, $where];
            $checks[] = ['BR-DEC-20', 'BT-117', 'VAT category tax amount', $subtotal->taxAmount, $where];
        }
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            $checks[] = ['BR-DEC-23', 'BT-131', 'invoice line net amount', $line->netAmount, $where];
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $i);
                $checks[] = $allowanceCharge->isCharge
                    ? ['BR-DEC-27', 'BT-141', 'invoice line charge amount', $allowanceCharge->amount, $at]
                    : ['BR-DEC-24', 'BT-136', 'invoice line allowance amount', $allowanceCharge->amount, $at];
                $checks[] = $allowanceCharge->isCharge
                    ? ['BR-DEC-28', 'BT-142', 'invoice line charge base amount', $allowanceCharge->baseAmount, $at]
                    : ['BR-DEC-25', 'BT-137', 'invoice line allowance base amount', $allowanceCharge->baseAmount, $at];
            }
        }

        foreach ($checks as [$ruleId, $term, $name, $amount, $where]) {
            if ($amount instanceof BigDecimal && $amount->getScale() > self::MAX_DECIMALS) {
                yield Finding::fatal($ruleId, \sprintf(
                    'The %s (%s) %s has %d decimals; at most %d are allowed.',
                    $name,
                    $term,
                    $amount,
                    $amount->getScale(),
                    self::MAX_DECIMALS,
                ), $term, $where);
            }
        }
    }
}
