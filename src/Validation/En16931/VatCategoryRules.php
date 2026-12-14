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
 *
 * The taxable amount (-08) is compared exactly in the categories with one
 * breakdown row; in S, L and M, which have a row per rate, it may differ from
 * the sum of its lines, allowances and charges at that rate by less than one
 * currency unit, and the rate must occur on a line, allowance or charge.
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

        $used = $lines !== [] || $allowances !== [] || $charges !== [];
        $found = \count($subtotals);
        if ($count === 'one' ? ($used || $found > 0) && $found !== 1 : $used !== ($found > 0)) {
            yield Finding::fatal($prefix . '-01', match (true) {
                $count === 'one' => \sprintf(
                    'The invoice uses %s, so the VAT breakdown (BG-23) must contain exactly one row of that category; it contains %d.',
                    $label,
                    $found,
                ),
                $used => \sprintf('Lines, allowances or charges use %s, so the VAT breakdown (BG-23) must contain a row of that category.', $label),
                default => \sprintf('The VAT breakdown (BG-23) has a row of %s, but no line, allowance or charge uses that category.', $label),
            }, 'BG-23');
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
            yield from $this->taxableAmount($invoice, $prefix, $label, $perRate, $subtotal, $lines, $allowances, $charges);
            $tax = $subtotal->taxAmount;
            if ($vat === 'zero' && ($tax === null || !$tax->isZero())) {
                yield Finding::fatal($prefix . '-09', \sprintf(
                    'The VAT amount (BT-117) for %s must be 0, but is %s.',
                    $label,
                    $tax ?? 'missing',
                ), 'BT-117', $where);
            }
            if (
                $vat === 'rate' && $subtotal->rate !== null
                && ($tax === null || $subtotal->taxableAmount === null || !Amounts::vatWithinOneUnit($tax, $subtotal->taxableAmount, $subtotal->rate))
            ) {
                yield Finding::fatal($prefix . '-09', \sprintf(
                    'The VAT amount (BT-117) for %s is %s, but taxable amount %s x %s%% = %s.',
                    $label,
                    $tax ?? 'missing',
                    $subtotal->taxableAmount ?? 'missing',
                    $subtotal->rate,
                    $subtotal->taxableAmount === null ? '?' : Amounts::vat($subtotal->taxableAmount->abs(), $subtotal->rate),
                ), 'BT-117', $where);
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

    /**
     * The -08 rule of one breakdown row.
     *
     * @param array<InvoiceLine>    $lines
     * @param array<AllowanceCharge> $allowances
     * @param array<AllowanceCharge> $charges
     *
     * @return iterable<Finding>
     */
    private function taxableAmount(
        Invoice $invoice,
        string $prefix,
        string $label,
        bool $perRate,
        VatSubtotal $subtotal,
        array $lines,
        array $allowances,
        array $charges,
    ): iterable {
        $rate = $subtotal->rate;
        if ($perRate && $rate === null) {
            return;
        }
        $matches = static fn(?BigDecimal $itemRate): bool => !$perRate || Amounts::same($itemRate, $rate);
        $lines = \array_filter($lines, static fn(InvoiceLine $l): bool => $matches($l->vatRate));
        $allowances = \array_filter($allowances, static fn(AllowanceCharge $a): bool => $matches($a->vatRate));
        $charges = \array_filter($charges, static fn(AllowanceCharge $c): bool => $matches($c->vatRate));
        $expected = Amounts::sum(\array_map(static fn(InvoiceLine $l): ?BigDecimal => $l->netAmount, $lines))
            ->plus(Amounts::sum(\array_map(static fn(AllowanceCharge $c): ?BigDecimal => $c->amount, $charges)))
            ->minus(Amounts::sum(\array_map(static fn(AllowanceCharge $a): ?BigDecimal => $a->amount, $allowances)));
        $taxable = $subtotal->taxableAmount;
        $ok = match (true) {
            $taxable === null => false,
            // Per rate: within one unit, and the rate must be used by a line, allowance or charge.
            $perRate => ($lines !== [] || $allowances !== [] || $charges !== []) && $taxable->minus($expected)->abs()->isLessThan(1),
            // One row: exact, and only an invoice with lines can have it add up.
            default => $invoice->lines !== [] && $taxable->isEqualTo($expected),
        };
        if (!$ok) {
            yield Finding::fatal($prefix . '-08', \sprintf(
                'The taxable amount (BT-116) for %s%s is %s, but line net amounts + charges - allowances in it add up to %s%s.',
                $label,
                $perRate ? ' at ' . $rate . '%' : '',
                $taxable ?? 'missing',
                $expected,
                $perRate ? ' (a difference below 1 is accepted)' : '',
            ), 'BT-116', Locations::subtotal($subtotal));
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
        $periodGiven = $period !== null && ($period->start !== null || $period->end !== null || $period->descriptionCode !== null);
        if ($invoice->delivery?->date === null && !$periodGiven) {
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
            // A line without a category is BR-CO-04's finding, not this rule's.
            if ($line->vatCategory !== null && $line->vatCategory !== 'O') {
                yield Finding::fatal('BR-O-12', \sprintf(
                    'An invoice with category O ("not subject to VAT") must have only lines in category O, but this one is in %s.',
                    $line->vatCategory,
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
        $all = [
            ...\array_map(static fn(InvoiceLine $l): ?string => $l->vatCategory, $invoice->lines),
            ...\array_map(static fn(AllowanceCharge $a): ?string => $a->vatCategory, $invoice->allowancesCharges),
            ...\array_map(static fn(VatSubtotal $s): ?string => $s->category, $invoice->vatBreakdown),
        ];
        if (\in_array('B', $all, true)) {
            // Every country code in the document, addresses and origins alike, must be Italian.
            $foreign = \array_values(\array_filter(self::countryCodes($invoice), static fn(string $code): bool => $code !== 'IT'));
            if ($foreign !== []) {
                yield Finding::fatal('BR-B-01', \sprintf(
                    'Category B ("split payment") is only for domestic Italian invoices, but the invoice names the country %s.',
                    $foreign[0],
                ), 'BT-151');
            }
            if (\in_array('S', $all, true)) {
                yield Finding::fatal(
                    'BR-B-02',
                    'An invoice using category B ("split payment") must not also use category S ("standard rated").',
                    'BT-151',
                );
            }
        }
    }

    /** @return list<string> every country code the invoice holds: postal, deliver-to and item origin */
    private static function countryCodes(Invoice $invoice): array
    {
        $codes = [];
        foreach ([$invoice->seller, $invoice->buyer, $invoice->payee, $invoice->taxRepresentative] as $party) {
            $codes[] = $party?->address?->countryCode;
        }
        $codes[] = $invoice->delivery?->address?->countryCode;
        foreach ($invoice->lines as $line) {
            $codes[] = $line->originCountry;
        }

        return \array_values(\array_filter($codes, static fn(?string $code): bool => $code !== null));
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
