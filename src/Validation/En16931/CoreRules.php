<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * EN 16931 business rules BR-01 to BR-65: which terms an invoice must carry,
 * and which terms a group must carry once the group is used.
 *
 * Not checked here: BR-50 (the model has no credit transfer group without an
 * account identifier, so it cannot be missing) and BR-55 (a preceding invoice
 * reference without a number is not kept by the reader).
 */
final readonly class CoreRules implements RuleSet
{
    public function id(): string
    {
        return 'en16931-core';
    }

    public function validate(Invoice $invoice): iterable
    {
        yield from $this->header($invoice);
        yield from $this->parties($invoice);
        yield from $this->totals($invoice);
        yield from $this->period('BR-29', 'BT-74', $invoice->period, null);
        yield from $this->documentAllowancesCharges($invoice);
        foreach ($invoice->lines as $index => $line) {
            yield from $this->line($line, Locations::line($line, $index));
        }
        yield from $this->vatBreakdown($invoice);
        yield from $this->payment($invoice);
        yield from $this->attachments($invoice);
    }

    /** @return iterable<Finding> */
    private function header(Invoice $invoice): iterable
    {
        if ($invoice->customizationId === null) {
            yield Finding::fatal('BR-01', 'The specification identifier (BT-24) is missing.', 'BT-24');
        }
        if ($invoice->number === null) {
            yield Finding::fatal('BR-02', 'The invoice number (BT-1) is missing.', 'BT-1');
        }
        if ($invoice->issueDate === null) {
            yield Finding::fatal('BR-03', 'The invoice issue date (BT-2) is missing.', 'BT-2');
        }
        if ($invoice->typeCode === null) {
            yield Finding::fatal('BR-04', 'The invoice type code (BT-3) is missing.', 'BT-3');
        }
        if ($invoice->currency === null) {
            yield Finding::fatal('BR-05', 'The invoice currency code (BT-5) is missing.', 'BT-5');
        }
        if ($invoice->lines === []) {
            yield Finding::fatal('BR-16', 'The invoice has no invoice line (BG-25).', 'BG-25');
        }
        // When BT-6 equals BT-5, the document's own VAT total is already in the accounting currency.
        $inTaxCurrency = $invoice->totals->taxAmountInTaxCurrency
            ?? ($invoice->taxCurrency === $invoice->currency ? $invoice->totals->taxAmount : null);
        if ($invoice->taxCurrency !== null && $inTaxCurrency === null) {
            yield Finding::fatal('BR-53', \sprintf(
                'The VAT accounting currency (BT-6) is %s, but the VAT total in that currency (BT-111) is missing.',
                $invoice->taxCurrency,
            ), 'BT-111');
        }
        if ($invoice->delivery?->address !== null && $invoice->delivery->address->countryCode === null) {
            yield Finding::fatal('BR-57', 'The deliver-to address (BG-15) has no country code (BT-80).', 'BT-80');
        }
    }

    /** @return iterable<Finding> */
    private function parties(Invoice $invoice): iterable
    {
        $seller = $invoice->seller;
        $buyer = $invoice->buyer;
        if ($seller->name === null) {
            yield Finding::fatal('BR-06', 'The seller name (BT-27) is missing.', 'BT-27');
        }
        if ($buyer->name === null) {
            yield Finding::fatal('BR-07', 'The buyer name (BT-44) is missing.', 'BT-44');
        }
        if ($seller->address === null) {
            yield Finding::fatal('BR-08', 'The seller postal address (BG-5) is missing.', 'BG-5');
        }
        if ($seller->address?->countryCode === null) {
            yield Finding::fatal('BR-09', 'The seller country code (BT-40) is missing.', 'BT-40');
        }
        if ($buyer->address === null) {
            yield Finding::fatal('BR-10', 'The buyer postal address (BG-8) is missing.', 'BG-8');
        }
        if ($buyer->address?->countryCode === null) {
            yield Finding::fatal('BR-11', 'The buyer country code (BT-55) is missing.', 'BT-55');
        }
        yield from $this->payee($invoice);
        yield from $this->taxRepresentative($invoice->taxRepresentative);
        if ($seller->endpoint !== null && $seller->endpoint->scheme === null) {
            yield Finding::fatal('BR-62', \sprintf(
                'The seller electronic address (BT-34) "%s" has no scheme identifier.',
                $seller->endpoint->value,
            ), 'BT-34');
        }
        if ($buyer->endpoint !== null && $buyer->endpoint->scheme === null) {
            yield Finding::fatal('BR-63', \sprintf(
                'The buyer electronic address (BT-49) "%s" has no scheme identifier.',
                $buyer->endpoint->value,
            ), 'BT-49');
        }
    }

    /**
     * BR-17: a payee has a name (BT-59, the party name in UBL) and is a party
     * other than the seller: neither its name nor an identifier is the
     * seller's.
     *
     * @return iterable<Finding>
     */
    private function payee(Invoice $invoice): iterable
    {
        $payee = $invoice->payee;
        if ($payee === null) {
            return;
        }
        $seller = $invoice->seller;
        $sellerIds = \array_map(static fn(Identifier $id): string => $id->value, $seller->identifiers);
        $sharedId = \array_values(\array_filter($payee->identifiers, static fn(Identifier $id): bool => \in_array($id->value, $sellerIds, true)));
        $problem = match (true) {
            $payee->tradingName === null => 'is given without a payee name (BT-59)',
            $payee->tradingName === $seller->tradingName => \sprintf('has the seller\'s name "%s"; a payee is a party other than the seller', $payee->tradingName),
            $sharedId !== [] => \sprintf('has the seller\'s identifier "%s"; a payee is a party other than the seller', $sharedId[0]->value),
            default => null,
        };
        if ($problem !== null) {
            yield Finding::fatal('BR-17', 'The payee (BG-10) ' . $problem . '.', 'BT-59');
        }
    }

    /** @return iterable<Finding> */
    private function taxRepresentative(?Party $representative): iterable
    {
        if ($representative === null) {
            return;
        }
        // BT-62 is the party name in UBL; a registration name alone does not name the representative.
        if ($representative->tradingName === null) {
            yield Finding::fatal('BR-18', 'The seller tax representative (BG-11) has no name (BT-62).', 'BT-62');
        }
        if ($representative->address === null) {
            yield Finding::fatal('BR-19', 'The seller tax representative (BG-11) has no postal address (BG-12).', 'BG-12');
        }
        if ($representative->address !== null && $representative->address->countryCode === null) {
            yield Finding::fatal('BR-20', 'The seller tax representative address has no country code (BT-69).', 'BT-69');
        }
        if ($representative->vatId === null) {
            yield Finding::fatal('BR-56', 'The seller tax representative (BG-11) has no VAT identifier (BT-63).', 'BT-63');
        }
    }

    /** @return iterable<Finding> */
    private function totals(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        if ($totals->lineNetAmount === null) {
            yield Finding::fatal('BR-12', 'The sum of invoice line net amounts (BT-106) is missing.', 'BT-106');
        }
        if ($totals->taxExclusive === null) {
            yield Finding::fatal('BR-13', 'The invoice total amount without VAT (BT-109) is missing.', 'BT-109');
        }
        if ($totals->taxInclusive === null) {
            yield Finding::fatal('BR-14', 'The invoice total amount with VAT (BT-112) is missing.', 'BT-112');
        }
        if ($totals->payable === null) {
            yield Finding::fatal('BR-15', 'The amount due for payment (BT-115) is missing.', 'BT-115');
        }
    }

    /** @return iterable<Finding> */
    private function period(string $ruleId, string $term, ?Period $period, ?string $location): iterable
    {
        if ($period?->start !== null && $period->end !== null && $period->end < $period->start) {
            yield Finding::fatal($ruleId, \sprintf(
                'The period ends (%s) before it starts (%s).',
                $period->end->format('Y-m-d'),
                $period->start->format('Y-m-d'),
            ), $term, $location);
        }
    }

    /** @return iterable<Finding> */
    private function documentAllowancesCharges(Invoice $invoice): iterable
    {
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            [$amountRule, $categoryRule, $reasonRule] = $allowanceCharge->isCharge
                ? [['BR-36', 'BT-99'], ['BR-37', 'BT-102'], ['BR-38', 'BT-104']]
                : [['BR-31', 'BT-92'], ['BR-32', 'BT-95'], ['BR-33', 'BT-97']];
            $what = $allowanceCharge->isCharge ? 'document level charge' : 'document level allowance';
            if ($allowanceCharge->amount === null) {
                yield Finding::fatal($amountRule[0], \sprintf('The %s has no amount (%s).', $what, $amountRule[1]), $amountRule[1], $where);
            }
            if ($allowanceCharge->vatCategory === null) {
                yield Finding::fatal($categoryRule[0], \sprintf('The %s has no VAT category code (%s).', $what, $categoryRule[1]), $categoryRule[1], $where);
            }
            if (!self::hasReason($allowanceCharge)) {
                yield Finding::fatal($reasonRule[0], \sprintf('The %s has neither a reason nor a reason code.', $what), $reasonRule[1], $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function line(InvoiceLine $line, string $where): iterable
    {
        if ($line->id === null) {
            yield Finding::fatal('BR-21', 'The invoice line has no identifier (BT-126).', 'BT-126', $where);
        }
        if ($line->quantity === null) {
            yield Finding::fatal('BR-22', 'The invoice line has no invoiced quantity (BT-129).', 'BT-129', $where);
        }
        if ($line->unitCode === null) {
            yield Finding::fatal('BR-23', 'The invoiced quantity has no unit of measure code (BT-130).', 'BT-130', $where);
        }
        if ($line->netAmount === null) {
            yield Finding::fatal('BR-24', 'The invoice line has no net amount (BT-131).', 'BT-131', $where);
        }
        if ($line->itemName === null) {
            yield Finding::fatal('BR-25', 'The invoice line has no item name (BT-153).', 'BT-153', $where);
        }
        if ($line->unitPrice === null) {
            yield Finding::fatal('BR-26', 'The invoice line has no item net price (BT-146).', 'BT-146', $where);
        }
        // A missing price cannot be zero or more either, so BR-27 reports it as well as BR-26.
        if ($line->unitPrice === null || $line->unitPrice->isNegative()) {
            yield Finding::fatal('BR-27', \sprintf(
                'The item net price (BT-146) must be zero or more, but is %s.',
                $line->unitPrice ?? 'missing',
            ), 'BT-146', $where);
        }
        $gross = $line->priceAllowanceCharge?->baseAmount;
        if ($gross?->isNegative() === true) {
            yield Finding::fatal('BR-28', \sprintf('The item gross price (BT-148) is negative: %s.', $gross), 'BT-148', $where);
        }
        yield from $this->period('BR-30', 'BT-135', $line->period, $where);
        foreach ($line->allowancesCharges as $index => $allowanceCharge) {
            $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $index);
            if ($allowanceCharge->amount === null) {
                yield $allowanceCharge->isCharge
                    ? Finding::fatal('BR-43', 'The invoice line charge has no amount (BT-141).', 'BT-141', $at)
                    : Finding::fatal('BR-41', 'The invoice line allowance has no amount (BT-136).', 'BT-136', $at);
            }
            if (!self::hasReason($allowanceCharge)) {
                yield $allowanceCharge->isCharge
                    ? Finding::fatal('BR-44', 'The invoice line charge has neither a reason (BT-144) nor a reason code (BT-145).', 'BT-144', $at)
                    : Finding::fatal('BR-42', 'The invoice line allowance has neither a reason (BT-139) nor a reason code (BT-140).', 'BT-139', $at);
            }
        }
        foreach ($line->attributes as $attribute) {
            if ($attribute->name === null || $attribute->value === null) {
                yield Finding::fatal('BR-54', \sprintf(
                    'An item attribute (BG-32) lacks its %s.',
                    $attribute->name === null ? 'name (BT-160)' : 'value (BT-161)',
                ), 'BG-32', $where);
            }
        }
        if ($line->standardItemId !== null && $line->standardItemId->scheme === null) {
            yield Finding::fatal('BR-64', \sprintf(
                'The item standard identifier (BT-157) "%s" has no scheme identifier.',
                $line->standardItemId->value,
            ), 'BT-157', $where);
        }
        foreach ($line->classifications as $classification) {
            if ($classification->scheme === null) {
                yield Finding::fatal('BR-65', \sprintf(
                    'The item classification identifier (BT-158) "%s" has no scheme identifier.',
                    $classification->value,
                ), 'BT-158', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function vatBreakdown(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            if ($subtotal->taxableAmount === null) {
                yield Finding::fatal('BR-45', 'The VAT breakdown has no taxable amount (BT-116).', 'BT-116', $where);
            }
            if ($subtotal->taxAmount === null) {
                yield Finding::fatal('BR-46', 'The VAT breakdown has no VAT amount (BT-117).', 'BT-117', $where);
            }
            if ($subtotal->category === null) {
                yield Finding::fatal('BR-47', 'The VAT breakdown has no VAT category code (BT-118).', 'BT-118', $where);
            }
            if ($subtotal->rate === null && $subtotal->category !== 'O') {
                yield Finding::fatal('BR-48', \sprintf(
                    'The VAT breakdown of category %s has no VAT rate (BT-119); only category O ("not subject to VAT") may omit it.',
                    $subtotal->category ?? '(none)',
                ), 'BT-119', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function payment(Invoice $invoice): iterable
    {
        foreach ($invoice->paymentMeans as $index => $means) {
            $where = \sprintf('payment means #%d', $index + 1);
            if ($means->code === null) {
                yield Finding::fatal('BR-49', 'The payment instruction (BG-16) has no payment means type code (BT-81).', 'BT-81', $where);
            }
            // Counted in characters, as written (spaces normalised): at most the first six and last four digits fit.
            if ($means->cardNumber !== null && \strlen(\preg_replace('/\s+/', ' ', \trim($means->cardNumber)) ?? '') > 10) {
                yield Finding::warning(
                    'BR-51',
                    'The payment card number (BT-87) is longer than 10 characters, so it shows more than the first six and last four digits; card security standards forbid that.',
                    'BT-87',
                    $where,
                );
            }
            if (\in_array($means->code, ['30', '58'], true) && $means->account === null) {
                yield Finding::fatal('BR-61', \sprintf(
                    'Payment means code %s is a credit transfer, but the payment account identifier (BT-84) is missing.',
                    $means->code,
                ), 'BT-84', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function attachments(Invoice $invoice): iterable
    {
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->id === null) {
                yield Finding::fatal(
                    'BR-52',
                    'The supporting document (BG-24) has no reference (BT-122).',
                    'BT-122',
                    \sprintf('attachment #%d', $index + 1),
                );
            }
        }
    }

    private static function hasReason(AllowanceCharge $allowanceCharge): bool
    {
        return $allowanceCharge->reason !== null || $allowanceCharge->reasonCode !== null;
    }
}
