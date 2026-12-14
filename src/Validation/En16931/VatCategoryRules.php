<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Amounts;
use Martive\EInvoice\Validation\Support\Countries;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * The per-category VAT rules of EN 16931: BR-S, BR-Z, BR-E, BR-AE, BR-IC (K),
 * BR-G, BR-O, BR-IG (L), BR-IP (M) and BR-B.
 *
 * The first nine families share one shape, numbered alike in the standard:
 * 01 the breakdown has the category, 02-04 the parties carry the identifiers
 * the category needs, 05-07 the rate on lines, allowances and charges, 08 the
 * taxable amount adds up, 09 the VAT amount, 10 the exemption reason. They are
 * therefore driven by one table instead of nine copies of the same code.
 */
final readonly class VatCategoryRules implements RuleSet
{
    /**
     * code => [rule prefix, name, breakdown count, identifiers, rate, taxable per rate, VAT, exemption reason]
     *
     * @var array<string, array{string, string, 'one'|'some', 'seller'|'reverse'|'intra'|'export'|'none', 'positive'|'zero'|'absent'|'any', bool, 'rate'|'zero', bool}>
     */
    private const CATEGORIES = [
        'S' => ['BR-S', 'Standard rated', 'some', 'seller', 'positive', true, 'rate', false],
        'Z' => ['BR-Z', 'Zero rated', 'one', 'seller', 'zero', false, 'zero', false],
        'E' => ['BR-E', 'Exempt from VAT', 'one', 'seller', 'zero', false, 'zero', true],
        'AE' => ['BR-AE', 'Reverse charge', 'one', 'reverse', 'zero', false, 'zero', true],
        'K' => ['BR-IC', 'Intra-community supply', 'one', 'intra', 'zero', false, 'zero', true],
        'G' => ['BR-G', 'Export outside the EU', 'one', 'export', 'zero', false, 'zero', true],
        'O' => ['BR-O', 'Not subject to VAT', 'one', 'none', 'absent', false, 'zero', true],
        'L' => ['BR-IG', 'IGIC (Canary Islands)', 'some', 'seller', 'any', true, 'rate', false],
        'M' => ['BR-IP', 'IPSI (Ceuta and Melilla)', 'some', 'seller', 'any', true, 'rate', false],
    ];

    public function id(): string
    {
        return 'en16931-vat-category';
    }

    public function validate(Invoice $invoice): iterable
    {
        foreach (self::CATEGORIES as $code => $category) {
            yield from $this->category($invoice, $code, ...$category);
        }
        yield from $this->intraCommunity($invoice);
        yield from $this->notSubject($invoice);
        yield from $this->splitPayment($invoice);
    }

    /**
     * @param 'one'|'some'                                  $count
     * @param 'seller'|'reverse'|'intra'|'export'|'none'    $identifiers
     * @param 'positive'|'zero'|'absent'|'any'              $rate
     * @param 'rate'|'zero'                                 $vat
     *
     * @return iterable<Finding>
     */
    private function category(
        Invoice $invoice,
        string $code,
        string $prefix,
        string $name,
        string $count,
        string $identifiers,
        string $rate,
        bool $perRate,
        string $vat,
        bool $needsReason,
    ): iterable {
        $label = \sprintf('category %s ("%s")', $code, $name);
        $lines = \array_filter($invoice->lines, static fn(InvoiceLine $l): bool => $l->vatCategory === $code);
        $allowances = \array_filter($invoice->allowancesCharges, static fn(AllowanceCharge $a): bool => !$a->isCharge && $a->vatCategory === $code);
        $charges = \array_filter($invoice->allowancesCharges, static fn(AllowanceCharge $a): bool => $a->isCharge && $a->vatCategory === $code);
        $subtotals = \array_filter($invoice->vatBreakdown, static fn(VatSubtotal $s): bool => $s->category === $code);

        if ($lines !== [] || $allowances !== [] || $charges !== []) {
            $found = \count($subtotals);
            if ($count === 'one' ? $found !== 1 : $found === 0) {
                yield Finding::fatal($prefix . '-01', \sprintf(
                    'Lines, allowances or charges use %s, so the VAT breakdown (BG-23) must contain %s of that category; it contains %d.',
                    $label,
                    $count === 'one' ? 'exactly one row' : 'at least one row',
                    $found,
                ), 'BG-23');
            }
        }

        $missing = $this->missingIdentifiers($invoice, $identifiers);
        if ($missing !== null) {
            foreach (['-02' => [$lines, 'an invoice line'], '-03' => [$allowances, 'a document level allowance'], '-04' => [$charges, 'a document level charge']] as $suffix => [$items, $what]) {
                if ($items !== []) {
                    yield Finding::fatal($prefix . $suffix, \sprintf('The invoice has %s in %s, so %s.', $what, $label, $missing), 'BT-31');
                }
            }
        }

        foreach ($lines as $index => $line) {
            yield from $this->rate($prefix . '-05', $label, 'invoiced item VAT rate (BT-152)', $line->vatRate, $rate, 'BT-152', Locations::line($line, $index));
        }
        foreach ($allowances as $index => $allowance) {
            yield from $this->rate($prefix . '-06', $label, 'document level allowance VAT rate (BT-96)', $allowance->vatRate, $rate, 'BT-96', Locations::allowanceCharge($allowance, $index));
        }
        foreach ($charges as $index => $charge) {
            yield from $this->rate($prefix . '-07', $label, 'document level charge VAT rate (BT-103)', $charge->vatRate, $rate, 'BT-103', Locations::allowanceCharge($charge, $index));
        }

        foreach ($subtotals as $subtotal) {
            $where = Locations::subtotal($subtotal);
            if ($subtotal->taxableAmount !== null && (!$perRate || $subtotal->rate !== null)) {
                $matches = static fn(?BigDecimal $itemRate): bool => !$perRate || Amounts::same($itemRate, $subtotal->rate);
                $expected = Amounts::round(
                    Amounts::sum(\array_map(static fn(InvoiceLine $l): ?BigDecimal => $matches($l->vatRate) ? $l->netAmount : null, $lines))
                        ->plus(Amounts::sum(\array_map(static fn(AllowanceCharge $c): ?BigDecimal => $matches($c->vatRate) ? $c->amount : null, $charges)))
                        ->minus(Amounts::sum(\array_map(static fn(AllowanceCharge $a): ?BigDecimal => $matches($a->vatRate) ? $a->amount : null, $allowances))),
                );
                if (!$subtotal->taxableAmount->isEqualTo($expected)) {
                    yield Finding::fatal($prefix . '-08', \sprintf(
                        'The taxable amount (BT-116) for %s%s is %s, but line net amounts + charges - allowances in it add up to %s.',
                        $label,
                        $perRate ? ' at ' . $subtotal->rate . '%' : '',
                        $subtotal->taxableAmount,
                        $expected,
                    ), 'BT-116', $where);
                }
            }
            if ($subtotal->taxAmount !== null) {
                if ($vat === 'zero' && !$subtotal->taxAmount->isZero()) {
                    yield Finding::fatal($prefix . '-09', \sprintf(
                        'The VAT amount (BT-117) for %s must be 0, but is %s.',
                        $label,
                        $subtotal->taxAmount,
                    ), 'BT-117', $where);
                }
                if (
                    $vat === 'rate' && $subtotal->rate !== null && $subtotal->taxableAmount !== null
                    && !Amounts::vatMatches($subtotal->taxAmount, $subtotal->taxableAmount, $subtotal->rate)
                ) {
                    yield Finding::fatal($prefix . '-09', \sprintf(
                        'The VAT amount (BT-117) for %s is %s, but taxable amount %s x %s%% = %s.',
                        $label,
                        $subtotal->taxAmount,
                        $subtotal->taxableAmount,
                        $subtotal->rate,
                        Amounts::vat($subtotal->taxableAmount, $subtotal->rate),
                    ), 'BT-117', $where);
                }
            }
            $hasReason = $subtotal->exemptionReason !== null || $subtotal->exemptionReasonCode !== null;
            if ($needsReason && !$hasReason) {
                yield Finding::fatal($prefix . '-10', \sprintf(
                    'The VAT breakdown for %s needs an exemption reason code (BT-121) or text (BT-120).',
                    $label,
                ), 'BT-121', $where);
            }
            if (!$needsReason && $hasReason) {
                yield Finding::fatal($prefix . '-10', \sprintf(
                    'The VAT breakdown for %s must not have an exemption reason, but has "%s".',
                    $label,
                    $subtotal->exemptionReasonCode ?? $subtotal->exemptionReason,
                ), 'BT-121', $where);
            }
        }
    }

    /** What the category requires of the parties and is missing, or null when nothing is. */
    private function missingIdentifiers(Invoice $invoice, string $identifiers): ?string
    {
        $sellerVat = $invoice->seller->vatId !== null || $invoice->taxRepresentative?->vatId !== null;
        $sellerAny = $sellerVat || $invoice->seller->taxRegistrationId !== null;
        $buyerVat = $invoice->buyer->vatId !== null;

        return match ($identifiers) {
            'seller' => $sellerAny ? null
                : 'the seller VAT identifier (BT-31), tax registration identifier (BT-32) or tax representative VAT identifier (BT-63) is required',
            'reverse' => $sellerAny && ($buyerVat || $invoice->buyer->legalId !== null) ? null
                : 'a seller identifier (BT-31, BT-32 or BT-63) and the buyer VAT identifier (BT-48) or legal registration identifier (BT-47) are required',
            'intra' => $sellerVat && $buyerVat ? null
                : 'the seller VAT identifier (BT-31) or tax representative VAT identifier (BT-63), and the buyer VAT identifier (BT-48), are required',
            'export' => $sellerVat ? null
                : 'the seller VAT identifier (BT-31) or tax representative VAT identifier (BT-63) is required',
            default => !$sellerVat && !$buyerVat ? null
                : 'the invoice must not carry a seller VAT identifier (BT-31), tax representative VAT identifier (BT-63) or buyer VAT identifier (BT-48)',
        };
    }

    /** @return iterable<Finding> */
    private function rate(string $ruleId, string $label, string $term, ?BigDecimal $rate, string $rule, string $bt, string $where): iterable
    {
        [$ok, $expected] = match ($rule) {
            'positive' => [$rate !== null && $rate->isPositive(), 'greater than zero'],
            'zero' => [$rate !== null && $rate->isZero(), '0'],
            'absent' => [$rate === null, 'absent'],
            default => [$rate !== null && !$rate->isNegative(), '0 or more'],
        };
        if (!$ok) {
            yield Finding::fatal($ruleId, \sprintf(
                'In %s the %s must be %s, but is %s.',
                $label,
                $term,
                $expected,
                $rate === null ? 'missing' : $rate . '%',
            ), $bt, $where);
        }
    }

    /** @return iterable<Finding> */
    private function intraCommunity(Invoice $invoice): iterable
    {
        if (!self::inBreakdown($invoice, 'K')) {
            return;
        }
        $period = $invoice->period;
        if ($invoice->delivery?->date === null && ($period === null || ($period->start === null && $period->end === null))) {
            yield Finding::fatal(
                'BR-IC-11',
                'An intra-community supply (category K) needs the actual delivery date (BT-72) or the invoicing period (BG-14).',
                'BT-72',
            );
        }
        if ($invoice->delivery?->address?->countryCode === null) {
            yield Finding::fatal(
                'BR-IC-12',
                'An intra-community supply (category K) needs the deliver-to country code (BT-80).',
                'BT-80',
            );
        }
    }

    /** @return iterable<Finding> */
    private function notSubject(Invoice $invoice): iterable
    {
        if (!self::inBreakdown($invoice, 'O')) {
            return;
        }
        $others = \array_filter($invoice->vatBreakdown, static fn(VatSubtotal $s): bool => $s->category !== 'O');
        if ($others !== []) {
            yield Finding::fatal('BR-O-11', \sprintf(
                'An invoice with category O ("not subject to VAT") must have no other VAT breakdown rows, but has %d.',
                \count($others),
            ), 'BG-23');
        }
        foreach ($invoice->lines as $index => $line) {
            if ($line->vatCategory !== 'O') {
                yield Finding::fatal('BR-O-12', \sprintf(
                    'An invoice with category O ("not subject to VAT") must have only lines in category O, but this one is in %s.',
                    $line->vatCategory ?? '(none)',
                ), 'BT-151', Locations::line($line, $index));
            }
        }
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            if ($allowanceCharge->vatCategory !== 'O') {
                yield Finding::fatal(
                    $allowanceCharge->isCharge ? 'BR-O-14' : 'BR-O-13',
                    \sprintf(
                        'An invoice with category O ("not subject to VAT") must have only allowances and charges in category O, but this one is in %s.',
                        $allowanceCharge->vatCategory ?? '(none)',
                    ),
                    $allowanceCharge->isCharge ? 'BT-102' : 'BT-95',
                    Locations::allowanceCharge($allowanceCharge, $index),
                );
            }
        }
    }

    /** @return iterable<Finding> */
    private function splitPayment(Invoice $invoice): iterable
    {
        $categories = [
            ...\array_map(static fn(InvoiceLine $l): ?string => $l->vatCategory, $invoice->lines),
            ...\array_map(static fn(AllowanceCharge $a): ?string => $a->vatCategory, $invoice->allowancesCharges),
        ];
        $all = [...$categories, ...\array_map(static fn(VatSubtotal $s): ?string => $s->category, $invoice->vatBreakdown)];
        if (\in_array('B', $categories, true)) {
            $seller = Countries::postalCountry($invoice->seller);
            $buyer = Countries::postalCountry($invoice->buyer);
            if ($seller !== 'IT' || $buyer !== 'IT') {
                yield Finding::fatal('BR-B-01', \sprintf(
                    'Category B ("split payment") is only for domestic Italian invoices, but the seller country is %s and the buyer country %s.',
                    $seller ?? 'missing',
                    $buyer ?? 'missing',
                ), 'BT-151');
            }
        }
        if (\in_array('B', $all, true) && \in_array('S', $all, true)) {
            yield Finding::fatal(
                'BR-B-02',
                'An invoice using category B ("split payment") must not also use category S ("standard rated").',
                'BT-151',
            );
        }
    }

    private static function inBreakdown(Invoice $invoice, string $category): bool
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            if ($subtotal->category === $category) {
                return true;
            }
        }

        return false;
    }
}
