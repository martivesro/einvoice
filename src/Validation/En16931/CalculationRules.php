<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Amounts;
use Martive\EInvoice\Validation\Support\Countries;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * The EN 16931 BR-CO family: the totals must add up (BR-CO-10 to BR-CO-17),
 * plus the conditions between terms that the standard files under the same
 * prefix.
 *
 * The totals are checked as the standard states them: each computed sum is
 * rounded to two decimals (half towards positive infinity, as XPath round())
 * and compared exactly with the stated total, and the totals build on the
 * stated totals before them (BT-109 on BT-106, BT-112 on BT-109 and BT-110).
 * Once the document has its totals group (BG-22), a total that is missing
 * cannot add up either, so these rules report it as well as BR-12 to BR-15.
 * BR-CO-17 accepts a VAT amount that differs by less than one currency unit
 * from the rounded product (see Amounts::vatMatches()).
 *
 * Not checked: BR-CO-05 to BR-CO-08 ("reason code and reason text indicate the
 * same type"), because whether a free text means the same as a code is not
 * decidable by a program.
 */
final readonly class CalculationRules implements RuleSet
{
    public function id(): string
    {
        return 'en16931-calculation';
    }

    public function validate(Invoice $invoice): iterable
    {
        yield from $this->conditions($invoice);
        yield from $this->totals($invoice);
        yield from $this->vatAmounts($invoice);
    }

    /** @return iterable<Finding> */
    private function conditions(Invoice $invoice): iterable
    {
        if ($invoice->taxPointDate !== null && $invoice->period?->descriptionCode !== null) {
            yield Finding::fatal('BR-CO-03', \sprintf(
                'The VAT point date (BT-7, %s) and the VAT point date code (BT-8, %s) are both given; use one.',
                $invoice->taxPointDate->format('Y-m-d'),
                $invoice->period->descriptionCode,
            ), 'BT-7');
        }
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            if ($line->vatCategory === null) {
                yield Finding::fatal('BR-CO-04', 'The invoice line has no VAT category code (BT-151).', 'BT-151', $where);
            }
            if ($line->period !== null && $line->period->start === null && $line->period->end === null) {
                yield Finding::fatal('BR-CO-20', 'The invoice line period (BG-26) has neither a start (BT-134) nor an end date (BT-135).', 'BG-26', $where);
            }
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                if ($allowanceCharge->reason === null && $allowanceCharge->reasonCode === null) {
                    $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $i);
                    yield $allowanceCharge->isCharge
                        ? Finding::fatal('BR-CO-24', 'The invoice line charge has neither a reason (BT-144) nor a reason code (BT-145).', 'BT-144', $at)
                        : Finding::fatal('BR-CO-23', 'The invoice line allowance has neither a reason (BT-139) nor a reason code (BT-140).', 'BT-139', $at);
                }
            }
        }
        yield from $this->vatPrefix('BT-31', 'seller VAT identifier', $invoice->seller);
        yield from $this->vatPrefix('BT-63', 'seller tax representative VAT identifier', $invoice->taxRepresentative);
        yield from $this->vatPrefix('BT-48', 'buyer VAT identifier', $invoice->buyer);
        if ($invoice->vatBreakdown === []) {
            yield Finding::fatal('BR-CO-18', 'The invoice has no VAT breakdown (BG-23).', 'BG-23');
        }
        // A VAT point date code (BT-8) alone is a complete invoicing period too.
        $period = $invoice->period;
        if ($period !== null && $period->start === null && $period->end === null && $period->descriptionCode === null) {
            yield Finding::fatal('BR-CO-19', 'The invoicing period (BG-14) has neither a start (BT-73) nor an end date (BT-74).', 'BG-14');
        }
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            if ($allowanceCharge->reason === null && $allowanceCharge->reasonCode === null) {
                $at = Locations::allowanceCharge($allowanceCharge, $index);
                yield $allowanceCharge->isCharge
                    ? Finding::fatal('BR-CO-22', 'The document level charge has neither a reason (BT-104) nor a reason code (BT-105).', 'BT-104', $at)
                    : Finding::fatal('BR-CO-21', 'The document level allowance has neither a reason (BT-97) nor a reason code (BT-98).', 'BT-97', $at);
            }
        }
        $seller = $invoice->seller;
        // A bank assigned creditor identifier (scheme SEPA) does not identify the seller.
        $identifiers = \array_filter($seller->identifiers, static fn(Identifier $id): bool => $id->scheme !== 'SEPA');
        if ($identifiers === [] && $seller->legalId === null && $seller->vatId === null) {
            yield Finding::fatal(
                'BR-CO-26',
                'The seller has no identifier (BT-29), legal registration identifier (BT-30) or VAT identifier (BT-31); the buyer cannot identify them automatically.',
                'BT-29',
            );
        }
    }

    /** @return iterable<Finding> */
    private function vatPrefix(string $term, string $name, ?Party $party): iterable
    {
        $vatId = $party?->vatId;
        if ($vatId === null) {
            return;
        }
        $prefix = Countries::vatPrefix($vatId);
        // Since EN 16931 validation artefacts 1.3.17 the list has no EL: Greek VAT identifiers
        // must start with GR here, even though Greek practice writes EL.
        if ($prefix === null || !CodeList::Country->contains($prefix)) {
            yield Finding::fatal('BR-CO-09', \sprintf(
                'The %s (%s) "%s" does not start with an ISO 3166-1 alpha-2 country code.',
                $name,
                $term,
                $vatId,
            ), $term);
        }
    }

    /** @return iterable<Finding> */
    private function totals(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        $lineSum = Amounts::round(Amounts::sum(\array_map(static fn(InvoiceLine $l): ?BigDecimal => $l->netAmount, $invoice->lines)));
        $allowances = self::amounts($invoice->allowancesCharges, charges: false);
        $charges = self::amounts($invoice->allowancesCharges, charges: true);
        $allowanceSum = Amounts::round(Amounts::sum($allowances));
        $chargeSum = Amounts::round(Amounts::sum($charges));

        if (self::hasMonetaryTotals($invoice)) {
            if ($totals->lineNetAmount === null || !$totals->lineNetAmount->isEqualTo($lineSum)) {
                yield Finding::fatal('BR-CO-10', \sprintf(
                    'The sum of invoice line net amounts (BT-106) is %s, but the line net amounts (BT-131) add up to %s.',
                    $totals->lineNetAmount ?? 'missing',
                    $lineSum,
                ), 'BT-106');
            }
            if ($totals->allowances === null ? $allowances !== [] : !$totals->allowances->isEqualTo($allowanceSum)) {
                yield Finding::fatal('BR-CO-11', \sprintf(
                    'The sum of document level allowances (BT-107) is %s, but the allowance amounts (BT-92) add up to %s.',
                    $totals->allowances ?? 'missing',
                    $allowanceSum,
                ), 'BT-107');
            }
            if ($totals->charges === null ? $charges !== [] : !$totals->charges->isEqualTo($chargeSum)) {
                yield Finding::fatal('BR-CO-12', \sprintf(
                    'The sum of document level charges (BT-108) is %s, but the charge amounts (BT-99) add up to %s.',
                    $totals->charges ?? 'missing',
                    $chargeSum,
                ), 'BT-108');
            }
            yield from $this->taxExclusive($invoice);
            yield from $this->payable($invoice);
        }
        $vatSum = Amounts::round(Amounts::sum(\array_map(static fn(VatSubtotal $s): ?BigDecimal => $s->taxAmount, $invoice->vatBreakdown)));
        if ($invoice->vatBreakdown !== [] && ($totals->taxAmount === null || !$totals->taxAmount->isEqualTo($vatSum))) {
            yield Finding::fatal('BR-CO-14', \sprintf(
                'The invoice total VAT amount (BT-110) is %s, but the VAT breakdown amounts (BT-117) add up to %s.',
                $totals->taxAmount ?? 'missing',
                $vatSum,
            ), 'BT-110');
        }
        if ($invoice->currency !== null) {
            $expected = $totals->taxExclusive === null || $totals->taxAmount === null
                ? null
                : Amounts::round($totals->taxExclusive->plus($totals->taxAmount));
            if ($expected === null || $totals->taxInclusive === null || !$totals->taxInclusive->isEqualTo($expected)) {
                yield Finding::fatal('BR-CO-15', \sprintf(
                    'The invoice total with VAT (BT-112) is %s, but total without VAT (BT-109) %s + VAT (BT-110) %s = %s.',
                    $totals->taxInclusive ?? 'missing',
                    $totals->taxExclusive ?? 'missing',
                    $totals->taxAmount ?? 'missing',
                    $expected ?? '?',
                ), 'BT-112');
            }
        }
    }

    /**
     * BR-CO-13: BT-109 = BT-106 - BT-107 + BT-108, on the stated totals.
     *
     * @return iterable<Finding>
     */
    private function taxExclusive(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        $expected = null;
        if ($totals->lineNetAmount !== null) {
            $expected = $totals->allowances === null && $totals->charges === null
                ? $totals->lineNetAmount
                : Amounts::round($totals->lineNetAmount->minus(Amounts::orZero($totals->allowances))->plus(Amounts::orZero($totals->charges)));
        }
        if ($expected === null || $totals->taxExclusive === null || !$totals->taxExclusive->isEqualTo($expected)) {
            yield Finding::fatal('BR-CO-13', \sprintf(
                'The invoice total without VAT (BT-109) is %s, but line net amounts (BT-106) %s - allowances (BT-107) %s + charges (BT-108) %s = %s.',
                $totals->taxExclusive ?? 'missing',
                $totals->lineNetAmount ?? 'missing',
                Amounts::orZero($totals->allowances),
                Amounts::orZero($totals->charges),
                $expected ?? '?',
            ), 'BT-109');
        }
    }

    /**
     * BR-CO-16: BT-115 = BT-112 - BT-113 + BT-114, the paid amount and the
     * rounding amount each counted only when given.
     *
     * @return iterable<Finding>
     */
    private function payable(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        $ok = false;
        if ($totals->payable !== null && $totals->taxInclusive !== null) {
            $due = $totals->prepaid === null ? $totals->taxInclusive : Amounts::round($totals->taxInclusive->minus($totals->prepaid));
            $payable = $totals->rounding === null ? $totals->payable : Amounts::round($totals->payable->minus($totals->rounding));
            $ok = $payable->isEqualTo($due);
        }
        if (!$ok) {
            yield Finding::fatal('BR-CO-16', \sprintf(
                'The amount due for payment (BT-115) is %s, but total with VAT (BT-112) %s - paid (BT-113) %s + rounding (BT-114) %s does not give it.',
                $totals->payable ?? 'missing',
                $totals->taxInclusive ?? 'missing',
                Amounts::orZero($totals->prepaid),
                Amounts::orZero($totals->rounding),
            ), 'BT-115');
        }
    }

    /** Whether the document has its totals group (BG-22) at all: any of its amounts. */
    private static function hasMonetaryTotals(Invoice $invoice): bool
    {
        $t = $invoice->totals;
        foreach ([$t->lineNetAmount, $t->allowances, $t->charges, $t->taxExclusive, $t->taxInclusive, $t->prepaid, $t->rounding, $t->payable] as $amount) {
            if ($amount !== null) {
                return true;
            }
        }

        return false;
    }

    /** @return iterable<Finding> */
    private function vatAmounts(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $tax = $subtotal->taxAmount;
            $rate = $subtotal->rate;
            if ($rate === null || Amounts::roundToInteger($rate)->isZero()) {
                // Without a rate, or at a rate that rounds to 0, the VAT amount must round to 0.
                if ($tax === null || !Amounts::roundToInteger($tax)->isZero()) {
                    yield Finding::fatal('BR-CO-17', \sprintf(
                        'The VAT amount (BT-117) is %s, but at %s it must round to 0.',
                        $tax ?? 'missing',
                        $rate === null ? 'no VAT rate' : 'a VAT rate of ' . $rate . '%',
                    ), 'BT-117', Locations::subtotal($subtotal));
                }

                continue;
            }
            if ($tax === null || $subtotal->taxableAmount === null || !Amounts::vatMatches($tax, $subtotal->taxableAmount, $rate)) {
                yield Finding::fatal('BR-CO-17', \sprintf(
                    'The VAT amount (BT-117) is %s, but taxable amount %s x %s%% = %s.',
                    $tax ?? 'missing',
                    $subtotal->taxableAmount ?? 'missing',
                    $rate,
                    $subtotal->taxableAmount === null ? '?' : Amounts::vat($subtotal->taxableAmount, $rate),
                ), 'BT-117', Locations::subtotal($subtotal));
            }
        }
    }

    /**
     * @param list<AllowanceCharge> $allowancesCharges
     *
     * @return list<?BigDecimal>
     */
    private static function amounts(array $allowancesCharges, bool $charges): array
    {
        $amounts = [];
        foreach ($allowancesCharges as $allowanceCharge) {
            if ($allowanceCharge->isCharge === $charges) {
                $amounts[] = $allowanceCharge->amount;
            }
        }

        return $amounts;
    }
}
