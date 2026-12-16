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
use Martive\EInvoice\Validation\Messages\Message;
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
            yield Finding::fatal('BR-01', Message::of('BR-01'), 'BT-24');
        }
        if ($invoice->number === null) {
            yield Finding::fatal('BR-02', Message::of('BR-02'), 'BT-1');
        }
        if ($invoice->issueDate === null) {
            yield Finding::fatal('BR-03', Message::of('BR-03'), 'BT-2');
        }
        if ($invoice->typeCode === null) {
            yield Finding::fatal('BR-04', Message::of('BR-04'), 'BT-3');
        }
        if ($invoice->currency === null) {
            yield Finding::fatal('BR-05', Message::of('BR-05'), 'BT-5');
        }
        if ($invoice->lines === []) {
            yield Finding::fatal('BR-16', Message::of('BR-16'), 'BG-25');
        }
        // When BT-6 equals BT-5, the document's own VAT total is already in the accounting currency.
        $inTaxCurrency = $invoice->totals->taxAmountInTaxCurrency
            ?? ($invoice->taxCurrency === $invoice->currency ? $invoice->totals->taxAmount : null);
        if ($invoice->taxCurrency !== null && $inTaxCurrency === null) {
            yield Finding::fatal('BR-53', Message::of('BR-53', ['currency' => $invoice->taxCurrency]), 'BT-111');
        }
        if ($invoice->delivery?->address !== null && $invoice->delivery->address->countryCode === null) {
            yield Finding::fatal('BR-57', Message::of('BR-57'), 'BT-80');
        }
    }

    /** @return iterable<Finding> */
    private function parties(Invoice $invoice): iterable
    {
        $seller = $invoice->seller;
        $buyer = $invoice->buyer;
        if ($seller->name === null) {
            yield Finding::fatal('BR-06', Message::of('BR-06'), 'BT-27');
        }
        if ($buyer->name === null) {
            yield Finding::fatal('BR-07', Message::of('BR-07'), 'BT-44');
        }
        if ($seller->address === null) {
            yield Finding::fatal('BR-08', Message::of('BR-08'), 'BG-5');
        }
        if ($seller->address?->countryCode === null) {
            yield Finding::fatal('BR-09', Message::of('BR-09'), 'BT-40');
        }
        if ($buyer->address === null) {
            yield Finding::fatal('BR-10', Message::of('BR-10'), 'BG-8');
        }
        if ($buyer->address?->countryCode === null) {
            yield Finding::fatal('BR-11', Message::of('BR-11'), 'BT-55');
        }
        yield from $this->payee($invoice);
        yield from $this->taxRepresentative($invoice->taxRepresentative);
        if ($seller->endpoint !== null && $seller->endpoint->scheme === null) {
            yield Finding::fatal('BR-62', Message::of('BR-62', ['address' => $seller->endpoint->value]), 'BT-34');
        }
        if ($buyer->endpoint !== null && $buyer->endpoint->scheme === null) {
            yield Finding::fatal('BR-63', Message::of('BR-63', ['address' => $buyer->endpoint->value]), 'BT-49');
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
            $payee->tradingName === null => Message::of('BR-17'),
            $payee->tradingName === $seller->tradingName => Message::of('BR-17.seller-name', ['name' => $payee->tradingName]),
            $sharedId !== [] => Message::of('BR-17.seller-id', ['id' => $sharedId[0]->value]),
            default => null,
        };
        if ($problem !== null) {
            yield Finding::fatal('BR-17', $problem, 'BT-59');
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
            yield Finding::fatal('BR-18', Message::of('BR-18'), 'BT-62');
        }
        if ($representative->address === null) {
            yield Finding::fatal('BR-19', Message::of('BR-19'), 'BG-12');
        }
        if ($representative->address !== null && $representative->address->countryCode === null) {
            yield Finding::fatal('BR-20', Message::of('BR-20'), 'BT-69');
        }
        if ($representative->vatId === null) {
            yield Finding::fatal('BR-56', Message::of('BR-56'), 'BT-63');
        }
    }

    /** @return iterable<Finding> */
    private function totals(Invoice $invoice): iterable
    {
        $totals = $invoice->totals;
        if ($totals->lineNetAmount === null) {
            yield Finding::fatal('BR-12', Message::of('BR-12'), 'BT-106');
        }
        if ($totals->taxExclusive === null) {
            yield Finding::fatal('BR-13', Message::of('BR-13'), 'BT-109');
        }
        if ($totals->taxInclusive === null) {
            yield Finding::fatal('BR-14', Message::of('BR-14'), 'BT-112');
        }
        if ($totals->payable === null) {
            yield Finding::fatal('BR-15', Message::of('BR-15'), 'BT-115');
        }
    }

    /** @return iterable<Finding> */
    private function period(string $ruleId, string $term, ?Period $period, ?string $location): iterable
    {
        if ($period?->start !== null && $period->end !== null && $period->end < $period->start) {
            yield Finding::fatal($ruleId, Message::of($ruleId, [
                'end' => $period->end->format('Y-m-d'),
                'start' => $period->start->format('Y-m-d'),
            ]), $term, $location);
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
            if ($allowanceCharge->amount === null) {
                yield Finding::fatal($amountRule[0], Message::of($amountRule[0]), $amountRule[1], $where);
            }
            if ($allowanceCharge->vatCategory === null) {
                yield Finding::fatal($categoryRule[0], Message::of($categoryRule[0]), $categoryRule[1], $where);
            }
            if (!self::hasReason($allowanceCharge)) {
                yield Finding::fatal($reasonRule[0], Message::of($reasonRule[0]), $reasonRule[1], $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function line(InvoiceLine $line, string $where): iterable
    {
        if ($line->id === null) {
            yield Finding::fatal('BR-21', Message::of('BR-21'), 'BT-126', $where);
        }
        if ($line->quantity === null) {
            yield Finding::fatal('BR-22', Message::of('BR-22'), 'BT-129', $where);
        }
        if ($line->unitCode === null) {
            yield Finding::fatal('BR-23', Message::of('BR-23'), 'BT-130', $where);
        }
        if ($line->netAmount === null) {
            yield Finding::fatal('BR-24', Message::of('BR-24'), 'BT-131', $where);
        }
        if ($line->itemName === null) {
            yield Finding::fatal('BR-25', Message::of('BR-25'), 'BT-153', $where);
        }
        if ($line->unitPrice === null) {
            yield Finding::fatal('BR-26', Message::of('BR-26'), 'BT-146', $where);
        }
        // A missing price cannot be zero or more either, so BR-27 reports it as well as BR-26.
        if ($line->unitPrice === null || $line->unitPrice->isNegative()) {
            yield Finding::fatal('BR-27', Message::of('BR-27', ['price' => $line->unitPrice]), 'BT-146', $where);
        }
        $gross = $line->priceAllowanceCharge?->baseAmount;
        if ($gross?->isNegative() === true) {
            yield Finding::fatal('BR-28', Message::of('BR-28', ['price' => $gross]), 'BT-148', $where);
        }
        yield from $this->period('BR-30', 'BT-135', $line->period, $where);
        foreach ($line->allowancesCharges as $index => $allowanceCharge) {
            $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $index);
            if ($allowanceCharge->amount === null) {
                yield $allowanceCharge->isCharge
                    ? Finding::fatal('BR-43', Message::of('BR-43'), 'BT-141', $at)
                    : Finding::fatal('BR-41', Message::of('BR-41'), 'BT-136', $at);
            }
            if (!self::hasReason($allowanceCharge)) {
                yield $allowanceCharge->isCharge
                    ? Finding::fatal('BR-44', Message::of('BR-44'), 'BT-144', $at)
                    : Finding::fatal('BR-42', Message::of('BR-42'), 'BT-139', $at);
            }
        }
        foreach ($line->attributes as $attribute) {
            if ($attribute->name === null || $attribute->value === null) {
                yield Finding::fatal('BR-54', Message::of($attribute->name === null ? 'BR-54.name' : 'BR-54.value'), 'BG-32', $where);
            }
        }
        if ($line->standardItemId !== null && $line->standardItemId->scheme === null) {
            yield Finding::fatal('BR-64', Message::of('BR-64', ['id' => $line->standardItemId->value]), 'BT-157', $where);
        }
        foreach ($line->classifications as $classification) {
            if ($classification->scheme === null) {
                yield Finding::fatal('BR-65', Message::of('BR-65', ['id' => $classification->value]), 'BT-158', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function vatBreakdown(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            if ($subtotal->taxableAmount === null) {
                yield Finding::fatal('BR-45', Message::of('BR-45'), 'BT-116', $where);
            }
            if ($subtotal->taxAmount === null) {
                yield Finding::fatal('BR-46', Message::of('BR-46'), 'BT-117', $where);
            }
            if ($subtotal->category === null) {
                yield Finding::fatal('BR-47', Message::of('BR-47'), 'BT-118', $where);
            }
            if ($subtotal->rate === null && $subtotal->category !== 'O') {
                yield Finding::fatal('BR-48', Message::of('BR-48', ['category' => $subtotal->category ?? Message::of('none')]), 'BT-119', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function payment(Invoice $invoice): iterable
    {
        foreach ($invoice->paymentMeans as $index => $means) {
            $where = Locations::paymentMeans($index);
            if ($means->code === null) {
                yield Finding::fatal('BR-49', Message::of('BR-49'), 'BT-81', $where);
            }
            // Counted in characters, as written (spaces normalised): at most the first six and last four digits fit.
            if ($means->cardNumber !== null && \strlen(\preg_replace('/\s+/', ' ', \trim($means->cardNumber)) ?? '') > 10) {
                yield Finding::warning('BR-51', Message::of('BR-51'), 'BT-87', $where);
            }
            if (\in_array($means->code, ['30', '58'], true) && $means->account === null) {
                yield Finding::fatal('BR-61', Message::of('BR-61', ['code' => $means->code]), 'BT-84', $where);
            }
        }
    }

    /** @return iterable<Finding> */
    private function attachments(Invoice $invoice): iterable
    {
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->id === null) {
                yield Finding::fatal('BR-52', Message::of('BR-52'), 'BT-122', Locations::attachment($index));
            }
        }
    }

    private static function hasReason(AllowanceCharge $allowanceCharge): bool
    {
        return $allowanceCharge->reason !== null || $allowanceCharge->reasonCode !== null;
    }
}
