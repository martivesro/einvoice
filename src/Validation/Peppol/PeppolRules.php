<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Peppol;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Support\Amounts;
use Martive\EInvoice\Validation\Support\Checksums;
use Martive\EInvoice\Validation\Support\Countries;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * Peppol BIS Billing 3.0 rules that hold for every Peppol invoice, whatever
 * the country: PEPPOL-EN16931-R*, -CL*, -P* and the PEPPOL-COMMON identifier
 * format rules.
 *
 * Left out because they are about the XML rather than the invoice: R008
 * (empty elements), R043 (ChargeIndicator spelling), CL007 (currencyID
 * attributes), R053 / R054 (number of TaxTotal elements), R080, R100, R101,
 * F001 and the cardinality rules R141 to R276. R051 (every amount in the
 * invoice currency) is checked only where the model can see it: the model
 * keeps amounts without their currencyID, so it reports R051 when the invoice
 * currency (BT-5) is missing, the one case in which no amount can match it.
 * The national rules (DE-R, NL-R, …) belong in country profiles.
 *
 * Where a rule depends on the parties' countries, it uses the definition the
 * rule names (see Support\Countries): the German exceptions look at the postal
 * addresses, the Slovak one at Peppol's supplier and customer country.
 */
final readonly class PeppolRules implements RuleSet
{
    private const SPECIFICATION = 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';
    /** The business processes (BT-23) Peppol BIS Billing 3.0 accepts (R007); P0100 / P0101 apply to them. */
    private const PROFILES = [
        'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0',
        'urn:peppol:france:billing:regulated',
        'urn:peppol:france:billing:non-regulated',
        'urn:peppol:bis:billing_with_response',
    ];

    /** Line allowance/charge and price amounts are compared with this tolerance, as Peppol does. */
    private const SLACK = '0.02';

    /** VATEX code => the only VAT category it may be used with (P0104 to P0111). */
    private const EXEMPTION_CATEGORIES = [
        'VATEX-EU-G' => ['PEPPOL-EN16931-P0104', 'G'],
        'VATEX-EU-O' => ['PEPPOL-EN16931-P0105', 'O'],
        'VATEX-EU-IC' => ['PEPPOL-EN16931-P0106', 'K'],
        'VATEX-EU-AE' => ['PEPPOL-EN16931-P0107', 'AE'],
        'VATEX-EU-D' => ['PEPPOL-EN16931-P0108', 'E'],
        'VATEX-EU-F' => ['PEPPOL-EN16931-P0109', 'E'],
        'VATEX-EU-I' => ['PEPPOL-EN16931-P0110', 'E'],
        'VATEX-EU-J' => ['PEPPOL-EN16931-P0111', 'E'],
    ];

    public function __construct(
        /**
         * When given, a document that claims a national specification of one of
         * these profiles (Country\SpecificationProfile, e.g. XRechnung) by its
         * specification identifier (BT-24) is left alone: it is not a Peppol BIS
         * Billing 3.0 document, and its own rules run through Validation\CountryRules.
         */
        private ?CountryProfiles $nationalSpecifications = null,
    ) {}

    public function id(): string
    {
        return 'peppol';
    }

    public function validate(Invoice $invoice): iterable
    {
        if ($this->nationalSpecifications?->forSpecification($invoice->customizationId) !== null) {
            return;
        }
        yield from $this->document($invoice);
        yield from $this->amountCurrencies($invoice);
        yield from $this->profile($invoice);
        yield from $this->allowancesCharges($invoice);
        foreach ($invoice->lines as $index => $line) {
            yield from $this->line($invoice, $line, Locations::line($line, $index));
        }
        yield from $this->exemptionCodes($invoice);
        yield from $this->identifiers($invoice);
    }

    /** @return iterable<Finding> */
    private function document(Invoice $invoice): iterable
    {
        if (\count($invoice->notes) > 1 && !self::bothGerman($invoice)) {
            yield Finding::fatal('PEPPOL-EN16931-R002', Message::of('PEPPOL-EN16931-R002', ['count' => \count($invoice->notes)]), 'BT-22');
        }
        if ($invoice->buyerReference === null && $invoice->orderReference === null) {
            yield Finding::fatal('PEPPOL-EN16931-R003', Message::of('PEPPOL-EN16931-R003'), 'BT-10');
        }
        if ($invoice->customizationId === null || !\str_starts_with($invoice->customizationId, self::SPECIFICATION) || \str_contains($invoice->customizationId, '::')) {
            yield Finding::fatal('PEPPOL-EN16931-R004', $invoice->customizationId === null
                ? Message::of('PEPPOL-EN16931-R004.missing', ['expected' => self::SPECIFICATION])
                : Message::of('PEPPOL-EN16931-R004', ['id' => $invoice->customizationId, 'expected' => self::SPECIFICATION]), 'BT-24');
        }
        if ($invoice->taxCurrency !== null && $invoice->taxCurrency === $invoice->currency) {
            yield Finding::fatal('PEPPOL-EN16931-R005', Message::of('PEPPOL-EN16931-R005', ['currency' => $invoice->taxCurrency]), 'BT-6');
        }
        if ($invoice->buyer->endpoint === null) {
            yield Finding::fatal('PEPPOL-EN16931-R010', Message::of('PEPPOL-EN16931-R010'), 'BT-49');
        }
        if ($invoice->seller->endpoint === null) {
            yield Finding::fatal('PEPPOL-EN16931-R020', Message::of('PEPPOL-EN16931-R020'), 'BT-34');
        }
        yield from $this->taxCurrencySign($invoice);
        foreach ($invoice->paymentMeans as $index => $means) {
            if (\in_array($means->code, ['49', '59'], true) && $means->mandateId === null) {
                yield Finding::fatal('PEPPOL-EN16931-R061', Message::of('PEPPOL-EN16931-R061', ['code' => $means->code]), 'BT-89', Locations::paymentMeans($index));
            }
        }
        $dateCode = $invoice->period?->descriptionCode;
        if ($dateCode !== null && !CodeList::VatDateCode->contains($dateCode)) {
            yield Finding::fatal('PEPPOL-EN16931-CL006', Message::of('PEPPOL-EN16931-CL006', ['code' => $dateCode]), 'BT-8');
        }
        foreach (['seller' => [$invoice->seller, 'BT-34'], 'buyer' => [$invoice->buyer, 'BT-49']] as $role => [$party, $term]) {
            $scheme = $party->endpoint?->scheme;
            if ($scheme !== null && !CodeList::PeppolElectronicAddressScheme->contains($scheme)) {
                yield Finding::fatal('PEPPOL-EN16931-CL008', Message::of('PEPPOL-EN16931-CL008', [
                    'role' => Message::of('role.' . $role),
                    'term' => $term,
                    'code' => $scheme,
                ]), $term);
            }
        }
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->mimeCode !== null && !CodeList::MimeCode->contains($attachment->mimeCode)) {
                yield Finding::fatal('PEPPOL-EN16931-CL001', Message::of('PEPPOL-EN16931-CL001', ['code' => $attachment->mimeCode]), 'BT-125', Locations::attachment($index));
            }
        }
    }

    /**
     * R055: with a VAT accounting currency, the VAT totals in both currencies
     * have the same sign. A total that is missing cannot have it.
     *
     * @return iterable<Finding>
     */
    private function taxCurrencySign(Invoice $invoice): iterable
    {
        if ($invoice->taxCurrency === null) {
            return;
        }
        if ($invoice->currency === null) {
            // The rule finds BT-110 by the invoice currency. Without BT-5 no VAT total is in it,
            // so there is no BT-110 to compare, whatever amounts the document carries.
            yield Finding::fatal('PEPPOL-EN16931-R055', Message::of('PEPPOL-EN16931-R055.missing-bt5', ['currency' => $invoice->taxCurrency]), 'BT-111');

            return;
        }
        $tax = $invoice->totals->taxAmount;
        // When BT-6 equals BT-5, the document's own VAT total is the one in the accounting currency.
        $taxInTaxCurrency = $invoice->totals->taxAmountInTaxCurrency ?? ($invoice->taxCurrency === $invoice->currency ? $tax : null);
        if ($tax === null || $taxInTaxCurrency === null) {
            yield Finding::fatal('PEPPOL-EN16931-R055', Message::of(
                $tax === null ? 'PEPPOL-EN16931-R055.missing-bt110' : 'PEPPOL-EN16931-R055.missing-bt111',
                ['currency' => $invoice->taxCurrency],
            ), 'BT-111');

            return;
        }
        if (!(($tax->isNegativeOrZero() && $taxInTaxCurrency->isNegativeOrZero()) || ($tax->isPositiveOrZero() && $taxInTaxCurrency->isPositiveOrZero()))) {
            yield Finding::fatal('PEPPOL-EN16931-R055', Message::of('PEPPOL-EN16931-R055', [
                'total' => $tax,
                'totalInTaxCurrency' => $taxInTaxCurrency,
            ]), 'BT-111');
        }
    }

    /**
     * R051: every amount is in the invoice currency (BT-5), except the VAT
     * total in accounting currency (BT-111). The model keeps amounts without
     * their currencyID, so only a missing BT-5 can be seen: then no amount is
     * in it, and each amount the document carries breaks the rule, one
     * finding per amount as in the official rule. The amounts are those the
     * rule names (prices, allowances and charges with their bases, the VAT
     * breakdown, the totals, the line net amounts). BT-110 counts only beside
     * a VAT breakdown, because the rule names the VAT total of the TaxTotal
     * that has one; without BT-5 the reader takes the VAT total that has a
     * breakdown as BT-110.
     *
     * @return iterable<Finding>
     */
    private function amountCurrencies(Invoice $invoice): iterable
    {
        if ($invoice->currency !== null) {
            return;
        }
        foreach (self::amounts($invoice) as [$term, $location]) {
            yield Finding::fatal('PEPPOL-EN16931-R051', Message::of('PEPPOL-EN16931-R051.missing-bt5', ['term' => $term]), $term, $location);
        }
    }

    /**
     * The amounts R051 is about that the invoice carries, in document order:
     * each as its term and its location.
     *
     * @return list<array{string, ?string}>
     */
    private static function amounts(Invoice $invoice): array
    {
        $amounts = [];
        $add = static function (?BigDecimal $amount, string $term, ?string $location) use (&$amounts): void {
            if ($amount !== null) {
                $amounts[] = [$term, $location];
            }
        };
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            $add($allowanceCharge->amount, $allowanceCharge->isCharge ? 'BT-99' : 'BT-92', $where);
            $add($allowanceCharge->baseAmount, $allowanceCharge->isCharge ? 'BT-100' : 'BT-93', $where);
        }
        $totals = $invoice->totals;
        if ($invoice->vatBreakdown !== []) {
            $add($totals->taxAmount, 'BT-110', null);
        }
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            $add($subtotal->taxableAmount, 'BT-116', $where);
            $add($subtotal->taxAmount, 'BT-117', $where);
        }
        $add($totals->lineNetAmount, 'BT-106', null);
        $add($totals->taxExclusive, 'BT-109', null);
        $add($totals->taxInclusive, 'BT-112', null);
        $add($totals->allowances, 'BT-107', null);
        $add($totals->charges, 'BT-108', null);
        $add($totals->prepaid, 'BT-113', null);
        $add($totals->rounding, 'BT-114', null);
        $add($totals->payable, 'BT-115', null);
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            $add($line->netAmount, 'BT-131', $where);
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                $at = Locations::lineAllowanceCharge($where, $allowanceCharge, $i);
                $add($allowanceCharge->amount, $allowanceCharge->isCharge ? 'BT-141' : 'BT-136', $at);
                $add($allowanceCharge->baseAmount, $allowanceCharge->isCharge ? 'BT-142' : 'BT-137', $at);
            }
            $add($line->unitPrice, 'BT-146', $where);
            if ($line->priceAllowanceCharge !== null) {
                $add($line->priceAllowanceCharge->amount, 'BT-147', $where);
                $add($line->priceAllowanceCharge->baseAmount, 'BT-148', $where);
            }
        }

        return $amounts;
    }

    /** @return iterable<Finding> */
    private function profile(Invoice $invoice): iterable
    {
        $profile = $invoice->profileId;
        $known = $profile !== null && \in_array($profile, self::PROFILES, true);
        if ($profile === null) {
            yield Finding::fatal('PEPPOL-EN16931-R001', Message::of('PEPPOL-EN16931-R001'), 'BT-23');
        }
        if (!$known) {
            yield Finding::fatal('PEPPOL-EN16931-R007', $profile === null
                ? Message::of('PEPPOL-EN16931-R007.missing')
                : Message::of('PEPPOL-EN16931-R007', ['profile' => $profile]), 'BT-23');
        }
        $type = $invoice->typeCode;
        if ($type === null) {
            return;
        }
        if ($known && $invoice->isCreditNote && !CodeList::PeppolCreditNoteType->contains($type)) {
            yield Finding::fatal('PEPPOL-EN16931-P0101', Message::of('PEPPOL-EN16931-P0101', ['code' => $type]), 'BT-3');
        }
        if ($known && !$invoice->isCreditNote && !CodeList::PeppolInvoiceType->contains($type)) {
            yield Finding::fatal('PEPPOL-EN16931-P0100', Message::of('PEPPOL-EN16931-P0100', ['code' => $type]), 'BT-3');
        }
        if (!$invoice->isCreditNote && \in_array($type, ['326', '384', '389'], true)) {
            $slovak = $type === '384' && Countries::supplier($invoice) === 'SK' && Countries::customer($invoice) === 'SK';
            if (!self::bothGerman($invoice) && !$slovak) {
                yield Finding::fatal('PEPPOL-EN16931-P0112', Message::of($type === '384' ? 'PEPPOL-EN16931-P0112.corrected' : 'PEPPOL-EN16931-P0112', [
                    'code' => $type,
                    'sellerCountry' => Countries::supplier($invoice) ?? Message::of('unknown-country'),
                    'buyerCountry' => Countries::customer($invoice) ?? Message::of('unknown-country'),
                ]), 'BT-3');
            }
        }
    }

    /** @return iterable<Finding> */
    private function allowancesCharges(Invoice $invoice): iterable
    {
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            yield from $this->allowanceCharge($allowanceCharge, Locations::allowanceCharge($allowanceCharge, $index));
        }
    }

    /** @return iterable<Finding> */
    private function allowanceCharge(AllowanceCharge $allowanceCharge, string $where): iterable
    {
        $base = $allowanceCharge->baseAmount;
        $percentage = $allowanceCharge->percentage;
        if ($base !== null && $percentage !== null) {
            $expected = Amounts::percentage($base, $percentage);
            $amount = Amounts::orZero($allowanceCharge->amount);
            if (!Amounts::within($amount, $expected, self::SLACK)) {
                yield Finding::fatal('PEPPOL-EN16931-R040', Message::of('PEPPOL-EN16931-R040', [
                    'amount' => $amount,
                    'base' => $base,
                    'percentage' => $percentage,
                    'expected' => Amounts::round($expected),
                ]), 'BT-92', $where);
            }
        }
        if ($percentage !== null && $base === null) {
            yield Finding::fatal('PEPPOL-EN16931-R041', Message::of('PEPPOL-EN16931-R041', ['percentage' => $percentage]), 'BT-93', $where);
        }
        if ($base !== null && $percentage === null) {
            yield Finding::fatal('PEPPOL-EN16931-R042', Message::of('PEPPOL-EN16931-R042', ['base' => $base]), 'BT-94', $where);
        }
        yield from $this->reasonCode($allowanceCharge, $where);
    }

    /** @return iterable<Finding> */
    private function reasonCode(AllowanceCharge $allowanceCharge, string $where): iterable
    {
        $code = $allowanceCharge->reasonCode;
        if ($code === null) {
            return;
        }
        if ($allowanceCharge->isCharge && !CodeList::ChargeReason->contains($code)) {
            yield Finding::fatal('PEPPOL-EN16931-CL003', Message::of('PEPPOL-EN16931-CL003', ['code' => $code]), 'BT-105', $where);
        }
        if (!$allowanceCharge->isCharge && !CodeList::AllowanceReason->contains($code)) {
            yield Finding::fatal('PEPPOL-EN16931-CL002', Message::of('PEPPOL-EN16931-CL002', ['code' => $code]), 'BT-98', $where);
        }
    }

    /** @return iterable<Finding> */
    private function line(Invoice $invoice, InvoiceLine $line, string $where): iterable
    {
        foreach ($line->allowancesCharges as $index => $allowanceCharge) {
            yield from $this->allowanceCharge($allowanceCharge, Locations::lineAllowanceCharge($where, $allowanceCharge, $index));
        }

        $price = $line->priceAllowanceCharge;
        if ($price !== null) {
            if ($price->isCharge) {
                yield Finding::fatal('PEPPOL-EN16931-R044', Message::of('PEPPOL-EN16931-R044'), 'BT-147', $where);
            }
            if ($price->baseAmount !== null) {
                // Without a net price or a discount amount there is nothing that can add up.
                $expected = $price->amount === null ? null : $price->baseAmount->minus($price->amount);
                if ($expected === null || $line->unitPrice === null || !$line->unitPrice->isEqualTo($expected)) {
                    yield Finding::fatal('PEPPOL-EN16931-R046', Message::of('PEPPOL-EN16931-R046', [
                        'price' => $line->unitPrice,
                        'gross' => $price->baseAmount,
                        'discount' => $price->amount,
                        'expected' => $expected ?? '?',
                    ]), 'BT-146', $where);
                }
            }
            yield from $this->reasonCode($price, $where);
        }

        $period = $invoice->period;
        $linePeriod = $line->period;
        if ($period?->start !== null && $linePeriod?->start !== null && $linePeriod->start < $period->start) {
            yield Finding::fatal('PEPPOL-EN16931-R110', Message::of('PEPPOL-EN16931-R110', [
                'start' => $linePeriod->start->format('Y-m-d'),
                'periodStart' => $period->start->format('Y-m-d'),
            ]), 'BT-134', $where);
        }
        if ($period?->end !== null && $linePeriod?->end !== null && $linePeriod->end > $period->end) {
            yield Finding::fatal('PEPPOL-EN16931-R111', Message::of('PEPPOL-EN16931-R111', [
                'end' => $linePeriod->end->format('Y-m-d'),
                'periodEnd' => $period->end->format('Y-m-d'),
            ]), 'BT-135', $where);
        }

        $baseQuantity = $line->priceBaseQuantity;
        if ($baseQuantity !== null && !$baseQuantity->isPositive()) {
            yield Finding::fatal('PEPPOL-EN16931-R121', Message::of('PEPPOL-EN16931-R121', ['quantity' => $baseQuantity]), 'BT-149', $where);
        }
        if ($line->priceBaseQuantityUnitCode !== null && $line->quantity !== null && $line->priceBaseQuantityUnitCode !== $line->unitCode) {
            yield Finding::fatal('PEPPOL-EN16931-R130', Message::of('PEPPOL-EN16931-R130', [
                'unit' => $line->priceBaseQuantityUnitCode,
                'quantityUnit' => $line->unitCode ?? '',
            ]), 'BT-150', $where);
        }
        yield from $this->lineNetAmount($line, $where);
    }

    /**
     * R120, computed the way Peppol does: a missing net amount or price counts
     * as 0, a missing quantity as 1, a missing or zero base quantity as 1, and
     * the line allowances and charges are summed and rounded to two decimals.
     *
     * @return iterable<Finding>
     */
    private function lineNetAmount(InvoiceLine $line, string $where): iterable
    {
        $baseQuantity = $line->priceBaseQuantity === null || $line->priceBaseQuantity->isZero() ? BigDecimal::one() : $line->priceBaseQuantity;
        $quantity = $line->quantity ?? BigDecimal::one();
        $price = Amounts::orZero($line->unitPrice);
        $netAmount = Amounts::orZero($line->netAmount);
        $charges = [];
        $allowances = [];
        foreach ($line->allowancesCharges as $allowanceCharge) {
            if ($allowanceCharge->isCharge) {
                $charges[] = $allowanceCharge->amount;
            } else {
                $allowances[] = $allowanceCharge->amount;
            }
        }
        $charges = Amounts::round(Amounts::sum($charges));
        $allowances = Amounts::round(Amounts::sum($allowances));
        $expected = Amounts::linePrice($quantity, $price, $baseQuantity)
            ->plus($charges)
            ->minus($allowances);
        if (!Amounts::within($netAmount, $expected, self::SLACK)) {
            yield Finding::fatal('PEPPOL-EN16931-R120', Message::of('PEPPOL-EN16931-R120', [
                'amount' => $line->netAmount,
                'quantity' => $quantity,
                'price' => $price,
                'baseQuantity' => $baseQuantity,
                'charges' => $charges,
                'allowances' => $allowances,
                'expected' => Amounts::round($expected),
            ]), 'BT-131', $where);
        }
    }

    /** @return iterable<Finding> */
    private function exemptionCodes(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $code = $subtotal->exemptionReasonCode === null ? null : \strtoupper($subtotal->exemptionReasonCode);
            if ($code === null || !isset(self::EXEMPTION_CATEGORIES[$code])) {
                continue;
            }
            [$ruleId, $category] = self::EXEMPTION_CATEGORIES[$code];
            if ($subtotal->category !== $category) {
                yield Finding::fatal($ruleId, Message::of($ruleId, [
                    'code' => $code,
                    'expected' => $category,
                    'category' => $subtotal->category ?? Message::of('none'),
                ]), 'BT-121', Locations::subtotal($subtotal));
            }
        }
    }

    /**
     * PEPPOL-COMMON: identifiers in a scheme with a published format must have it.
     *
     * @return iterable<Finding>
     */
    private function identifiers(Invoice $invoice): iterable
    {
        $parties = [
            'seller' => $invoice->seller,
            'buyer' => $invoice->buyer,
            'payee' => $invoice->payee,
            'tax-representative' => $invoice->taxRepresentative,
        ];
        foreach ($parties as $role => $party) {
            if (!$party instanceof Party) {
                continue;
            }
            if ($party->endpoint !== null) {
                yield from $this->schemeFormat($party->endpoint, $role, endpoint: true);
            }
            foreach ([$party->legalId, ...$party->identifiers] as $identifier) {
                if ($identifier !== null) {
                    yield from $this->schemeFormat($identifier, $role, endpoint: false);
                }
            }
            if ($party->vatId !== null) {
                yield from $this->vatFormat($party->vatId, $role);
            }
        }
    }

    /** @return iterable<Finding> */
    private function schemeFormat(Identifier $identifier, string $role, bool $endpoint): iterable
    {
        $value = $identifier->value;
        $format = match ($identifier->scheme) {
            '0088' => ['PEPPOL-COMMON-R040', Checksums::gln($value)],
            '0192' => ['PEPPOL-COMMON-R041', Checksums::norwegianOrganisationNumber($value)],
            '0184' => ['PEPPOL-COMMON-R042', \preg_match('/^(DK)?\d{8}$/', $value) === 1],
            '0208' => ['PEPPOL-COMMON-R043', Checksums::belgianEnterpriseNumber($value)],
            '0007' => ['PEPPOL-COMMON-R049', Checksums::swedishOrganisationNumber($value)],
            '0151' => ['PEPPOL-COMMON-R050', Checksums::australianBusinessNumber($value)],
            '0096' => ['PEPPOL-COMMON-R052', \preg_match('/^\d{10}$/', $value) === 1],
            '0198' => ['PEPPOL-COMMON-R053', \preg_match('/^DK\d{8}$/', $value) === 1],
            '0106' => ['PEPPOL-COMMON-R054', \preg_match('/^\d{8}$/', $value) === 1],
            '0190' => ['PEPPOL-COMMON-R055', \preg_match('/^\d{20}$/', $value) === 1],
            '9944' => ['PEPPOL-COMMON-R056-1', \preg_match('/^NL\d{9}B\d{2}$/', $value) === 1],
            '0217' => ['PEPPOL-COMMON-R057', \preg_match('/^\d{12}$/', $value) === 1],
            default => null,
        };
        // The messages name the expected format, e.g. "a GLN (13 digits with a GS1 check digit)".
        $parameters = ['role' => Message::of('role.' . $role), 'id' => $value, 'scheme' => $identifier->scheme ?? ''];
        if ($format !== null && !$format[1]) {
            yield Finding::fatal($format[0], Message::of($format[0], $parameters), self::roleTerm($role));
        }
        // Formats Peppol only warns about.
        $warning = match ($identifier->scheme) {
            '0201' => ['PEPPOL-COMMON-R044', Checksums::italianIpaCode($value)],
            '0210' => ['PEPPOL-COMMON-R045', Checksums::italianCodiceFiscale($value)],
            '9907' => $endpoint ? ['PEPPOL-COMMON-R046', Checksums::italianCodiceFiscale($value)] : null,
            '0211' => ['PEPPOL-COMMON-R047', Checksums::italianPartitaIva($value)],
            '0240' => ['PEPPOL-COMMON-R059', Checksums::luxembourgMatricule($value)],
            default => null,
        };
        if ($warning !== null && !$warning[1]) {
            yield Finding::warning($warning[0], Message::of($warning[0], $parameters), self::roleTerm($role));
        }
    }

    /** @return iterable<Finding> */
    private function vatFormat(string $vatId, string $role): iterable
    {
        $upper = \strtoupper($vatId);
        $checks = [];
        if (\str_starts_with($vatId, 'NL')) {
            $checks[] = ['PEPPOL-COMMON-R056-2', Severity::Fatal, \preg_match('/^NL\d{9}B\d{2}$/', $vatId) === 1];
        }
        if (\str_starts_with($upper, 'LU')) {
            $checks[] = ['PEPPOL-COMMON-R058', Severity::Warning, Checksums::luxembourgVatNumber($upper)];
        }
        if (\str_starts_with($upper, 'BE')) {
            $checks[] = ['PEPPOL-COMMON-R062', Severity::Warning, Checksums::belgianEnterpriseNumber(\substr($upper, 2))];
        }
        foreach ($checks as [$ruleId, $severity, $ok]) {
            if (!$ok) {
                yield Finding::of(
                    $ruleId,
                    $severity,
                    Message::of($ruleId, ['role' => Message::of('role.' . $role), 'id' => $vatId]),
                    $role === 'buyer' ? 'BT-48' : ($role === 'seller' ? 'BT-31' : 'BT-63'),
                );
            }
        }
    }

    /** Both postal addresses in Germany: the condition of the German exceptions in R002 and P0112. */
    private static function bothGerman(Invoice $invoice): bool
    {
        return Countries::postalCountry($invoice->seller) === 'DE' && Countries::postalCountry($invoice->buyer) === 'DE';
    }

    private static function roleTerm(string $role): string
    {
        return match ($role) {
            'seller' => 'BG-4',
            'buyer' => 'BG-7',
            'payee' => 'BG-10',
            default => 'BG-11',
        };
    }
}
