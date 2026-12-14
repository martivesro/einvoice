<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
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
 * Rounding: each sum of two-decimal amounts is rounded to two decimals before
 * it is compared, so a document whose amounts already carry more decimals is
 * judged once, by BR-DEC, and not again here. BR-CO-17 accepts a VAT amount
 * that differs by less than one currency unit from the rounded product (see
 * Amounts::vatMatches()).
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
        if ($invoice->period !== null && $invoice->period->start === null && $invoice->period->end === null) {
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
        if ($seller->identifiers === [] && $seller->legalId === null && $seller->vatId === null) {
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
        // Greece writes EL rather than its ISO code GR, as the rule allows.
        if ($prefix === null || ($prefix !== 'EL' && !CodeList::Country->contains($prefix))) {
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
        $allowanceSum = Amounts::round(Amounts::sum(self::amounts($invoice->allowancesCharges, charges: false)));
        $chargeSum = Amounts::round(Amounts::sum(self::amounts($invoice->allowancesCharges, charges: true)));

        if ($totals->lineNetAmount !== null && !$totals->lineNetAmount->isEqualTo($lineSum)) {
            yield Finding::fatal('BR-CO-10', \sprintf(
                'The sum of invoice line net amounts (BT-106) is %s, but the line net amounts (BT-131) add up to %s.',
                $totals->lineNetAmount,
                $lineSum,
            ), 'BT-106');
        }
        if ($totals->allowances !== null && !$totals->allowances->isEqualTo($allowanceSum)) {
            yield Finding::fatal('BR-CO-11', \sprintf(
                'The sum of document level allowances (BT-107) is %s, but the allowance amounts (BT-92) add up to %s.',
                $totals->allowances,
                $allowanceSum,
            ), 'BT-107');
        }
        if ($totals->charges !== null && !$totals->charges->isEqualTo($chargeSum)) {
            yield Finding::fatal('BR-CO-12', \sprintf(
                'The sum of document level charges (BT-108) is %s, but the charge amounts (BT-99) add up to %s.',
                $totals->charges,
                $chargeSum,
            ), 'BT-108');
        }
        if ($totals->taxExclusive !== null) {
            $expected = $lineSum->minus(Amounts::orZero($totals->allowances))->plus(Amounts::orZero($totals->charges));
            if (!$totals->taxExclusive->isEqualTo($expected)) {
                yield Finding::fatal('BR-CO-13', \sprintf(
                    'The invoice total without VAT (BT-109) is %s, but line net amounts %s - allowances (BT-107) %s + charges (BT-108) %s = %s.',
                    $totals->taxExclusive,
                    $lineSum,
                    Amounts::orZero($totals->allowances),
                    Amounts::orZero($totals->charges),
                    $expected,
                ), 'BT-109');
            }
        }
        if ($totals->taxAmount !== null) {
            $vatSum = Amounts::round(Amounts::sum(\array_map(static fn(VatSubtotal $s): ?BigDecimal => $s->taxAmount, $invoice->vatBreakdown)));
            if (!$totals->taxAmount->isEqualTo($vatSum)) {
                yield Finding::fatal('BR-CO-14', \sprintf(
                    'The invoice total VAT amount (BT-110) is %s, but the VAT breakdown amounts (BT-117) add up to %s.',
                    $totals->taxAmount,
                    $vatSum,
                ), 'BT-110');
            }
        }
        if ($totals->taxInclusive !== null && $totals->taxExclusive !== null) {
            $expected = $totals->taxExclusive->plus(Amounts::orZero($totals->taxAmount));
            if (!$totals->taxInclusive->isEqualTo($expected)) {
                yield Finding::fatal('BR-CO-15', \sprintf(
                    'The invoice total with VAT (BT-112) is %s, but total without VAT (BT-109) %s + VAT (BT-110) %s = %s.',
                    $totals->taxInclusive,
                    $totals->taxExclusive,
                    Amounts::orZero($totals->taxAmount),
                    $expected,
                ), 'BT-112');
            }
        }
        if ($totals->payable !== null && $totals->taxInclusive !== null) {
            $expected = $totals->taxInclusive->minus(Amounts::orZero($totals->prepaid))->plus(Amounts::orZero($totals->rounding));
            if (!$totals->payable->isEqualTo($expected)) {
                yield Finding::fatal('BR-CO-16', \sprintf(
                    'The amount due for payment (BT-115) is %s, but total with VAT (BT-112) %s - paid (BT-113) %s + rounding (BT-114) %s = %s.',
                    $totals->payable,
                    $totals->taxInclusive,
                    Amounts::orZero($totals->prepaid),
                    Amounts::orZero($totals->rounding),
                    $expected,
                ), 'BT-115');
            }
        }
    }

    /** @return iterable<Finding> */
    private function vatAmounts(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            if ($subtotal->rate === null || $subtotal->taxableAmount === null || $subtotal->taxAmount === null) {
                continue;
            }
            if (!Amounts::vatMatches($subtotal->taxAmount, $subtotal->taxableAmount, $subtotal->rate)) {
                yield Finding::fatal('BR-CO-17', \sprintf(
                    'The VAT amount (BT-117) is %s, but taxable amount %s x %s%% = %s.',
                    $subtotal->taxAmount,
                    $subtotal->taxableAmount,
                    $subtotal->rate,
                    Amounts::vat($subtotal->taxableAmount, $subtotal->rate),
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
