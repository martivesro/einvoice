<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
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
    /** The messages state the limit as well ("at most 2 are allowed"). */
    private const MAX_DECIMALS = 2;

    public function id(): string
    {
        return 'en16931-decimal';
    }

    public function validate(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        $checks = [
            ['BR-DEC-09', 'BT-106', $totals->lineNetAmount, null],
            ['BR-DEC-10', 'BT-107', $totals->allowances, null],
            ['BR-DEC-11', 'BT-108', $totals->charges, null],
            ['BR-DEC-12', 'BT-109', $totals->taxExclusive, null],
            ['BR-DEC-13', 'BT-110', $totals->taxAmount, null],
            ['BR-DEC-14', 'BT-112', $totals->taxInclusive, null],
            ['BR-DEC-15', 'BT-111', $totals->taxAmountInTaxCurrency, null],
            ['BR-DEC-16', 'BT-113', $totals->prepaid, null],
            ['BR-DEC-17', 'BT-114', $totals->rounding, null],
            ['BR-DEC-18', 'BT-115', $totals->payable, null],
        ];
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            $checks[] = $allowanceCharge->isCharge
                ? ['BR-DEC-05', 'BT-99', $allowanceCharge->amount, $where]
                : ['BR-DEC-01', 'BT-92', $allowanceCharge->amount, $where];
            $checks[] = $allowanceCharge->isCharge
                ? ['BR-DEC-06', 'BT-100', $allowanceCharge->baseAmount, $where]
                : ['BR-DEC-02', 'BT-93', $allowanceCharge->baseAmount, $where];
        }
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            $checks[] = ['BR-DEC-19', 'BT-116', $subtotal->taxableAmount, $where];
            $checks[] = ['BR-DEC-20', 'BT-117', $subtotal->taxAmount, $where];
        }
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            $checks[] = ['BR-DEC-23', 'BT-131', $line->netAmount, $where];
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $i);
                $checks[] = $allowanceCharge->isCharge
                    ? ['BR-DEC-27', 'BT-141', $allowanceCharge->amount, $at]
                    : ['BR-DEC-24', 'BT-136', $allowanceCharge->amount, $at];
                $checks[] = $allowanceCharge->isCharge
                    ? ['BR-DEC-28', 'BT-142', $allowanceCharge->baseAmount, $at]
                    : ['BR-DEC-25', 'BT-137', $allowanceCharge->baseAmount, $at];
            }
        }

        foreach ($checks as [$ruleId, $term, $amount, $where]) {
            if ($amount instanceof BigDecimal && $amount->getScale() > self::MAX_DECIMALS) {
                yield Finding::fatal($ruleId, Message::of($ruleId, ['amount' => $amount, 'decimals' => $amount->getScale()]), $term, $where);
            }
        }
    }
}
