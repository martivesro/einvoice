<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Peppol;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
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
 * (empty elements), R043 (ChargeIndicator spelling), R051 and CL007
 * (currencyID attributes), R053 / R054 (number of TaxTotal elements), R080,
 * R100, R101, F001 and the cardinality rules R141 to R276. The national rules
 * (DE-R, NL-R, …) belong in country profiles.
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

    public function id(): string
    {
        return 'peppol';
    }

    public function validate(Invoice $invoice): iterable
    {
        yield from $this->document($invoice);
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
            yield Finding::fatal('PEPPOL-EN16931-R002', \sprintf(
                'The invoice has %d notes (BT-22); Peppol allows one unless the seller and buyer postal addresses are both in Germany.',
                \count($invoice->notes),
            ), 'BT-22');
        }
        if ($invoice->buyerReference === null && $invoice->orderReference === null) {
            yield Finding::fatal(
                'PEPPOL-EN16931-R003',
                'Neither a buyer reference (BT-10) nor a purchase order reference (BT-13) is given; Peppol requires one.',
                'BT-10',
            );
        }
        if ($invoice->customizationId === null || !\str_starts_with($invoice->customizationId, self::SPECIFICATION) || \str_contains($invoice->customizationId, '::')) {
            yield Finding::fatal('PEPPOL-EN16931-R004', \sprintf(
                'The specification identifier (BT-24) is %s; it must begin with "%s".',
                $invoice->customizationId === null ? 'missing' : '"' . $invoice->customizationId . '"',
                self::SPECIFICATION,
            ), 'BT-24');
        }
        if ($invoice->taxCurrency !== null && $invoice->taxCurrency === $invoice->currency) {
            yield Finding::fatal('PEPPOL-EN16931-R005', \sprintf(
                'The VAT accounting currency (BT-6) must differ from the invoice currency (BT-5) when given; both are %s.',
                $invoice->taxCurrency,
            ), 'BT-6');
        }
        if ($invoice->buyer->endpoint === null) {
            yield Finding::fatal('PEPPOL-EN16931-R010', 'The buyer electronic address (BT-49) is missing; Peppol routes by it.', 'BT-49');
        }
        if ($invoice->seller->endpoint === null) {
            yield Finding::fatal('PEPPOL-EN16931-R020', 'The seller electronic address (BT-34) is missing; Peppol routes by it.', 'BT-34');
        }
        yield from $this->taxCurrencySign($invoice);
        foreach ($invoice->paymentMeans as $index => $means) {
            if (\in_array($means->code, ['49', '59'], true) && $means->mandateId === null) {
                yield Finding::fatal('PEPPOL-EN16931-R061', \sprintf(
                    'Payment means code %s is a direct debit, but the mandate reference (BT-89) is missing.',
                    $means->code,
                ), 'BT-89', \sprintf('payment means #%d', $index + 1));
            }
        }
        $dateCode = $invoice->period?->descriptionCode;
        if ($dateCode !== null && !CodeList::VatDateCode->contains($dateCode)) {
            yield Finding::fatal('PEPPOL-EN16931-CL006', \sprintf(
                'The invoice period description code (BT-8) "%s" is not one of 3, 35 or 432 (UNTDID 2005).',
                $dateCode,
            ), 'BT-8');
        }
        foreach (['seller' => [$invoice->seller, 'BT-34'], 'buyer' => [$invoice->buyer, 'BT-49']] as $role => [$party, $term]) {
            $scheme = $party->endpoint?->scheme;
            if ($scheme !== null && !CodeList::PeppolElectronicAddressScheme->contains($scheme)) {
                yield Finding::fatal('PEPPOL-EN16931-CL008', \sprintf(
                    'The %s electronic address scheme (%s) "%s" is not in the EAS code list.',
                    $role,
                    $term,
                    $scheme,
                ), $term);
            }
        }
        foreach ($invoice->attachments as $index => $attachment) {
            if ($attachment->mimeCode !== null && !CodeList::MimeCode->contains($attachment->mimeCode)) {
                yield Finding::fatal('PEPPOL-EN16931-CL001', \sprintf(
                    'The attachment MIME code "%s" is not allowed; use PDF, PNG, JPEG, CSV, XLSX or ODS.',
                    $attachment->mimeCode,
                ), 'BT-125', \sprintf('attachment #%d', $index + 1));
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
        $tax = $invoice->totals->taxAmount;
        // When BT-6 equals BT-5, the document's own VAT total is the one in the accounting currency.
        $taxInTaxCurrency = $invoice->totals->taxAmountInTaxCurrency ?? ($invoice->taxCurrency === $invoice->currency ? $tax : null);
        if ($tax === null || $taxInTaxCurrency === null) {
            yield Finding::fatal('PEPPOL-EN16931-R055', \sprintf(
                'The VAT accounting currency (BT-6) is %s, but the VAT total %s is missing, so the signs of BT-110 and BT-111 cannot be compared.',
                $invoice->taxCurrency,
                $tax === null ? 'in the invoice currency (BT-110)' : 'in the accounting currency (BT-111)',
            ), 'BT-111');

            return;
        }
        if (!(($tax->isNegativeOrZero() && $taxInTaxCurrency->isNegativeOrZero()) || ($tax->isPositiveOrZero() && $taxInTaxCurrency->isPositiveOrZero()))) {
            yield Finding::fatal('PEPPOL-EN16931-R055', \sprintf(
                'The VAT total (BT-110) %s and the VAT total in accounting currency (BT-111) %s have different signs.',
                $tax,
                $taxInTaxCurrency,
            ), 'BT-111');
        }
    }

    /** @return iterable<Finding> */
    private function profile(Invoice $invoice): iterable
    {
        $profile = $invoice->profileId;
        $known = $profile !== null && \in_array($profile, self::PROFILES, true);
        if ($profile === null) {
            yield Finding::fatal('PEPPOL-EN16931-R001', 'The business process type (BT-23) is missing.', 'BT-23');
        }
        if (!$known) {
            yield Finding::fatal('PEPPOL-EN16931-R007', \sprintf(
                'The business process type (BT-23) %s is not one Peppol BIS Billing 3.0 accepts, such as "urn:fdc:peppol.eu:2017:poacc:billing:01:1.0".',
                $profile === null ? 'is missing and' : '"' . $profile . '"',
            ), 'BT-23');
        }
        $type = $invoice->typeCode;
        if ($type === null) {
            return;
        }
        if ($known && $invoice->isCreditNote && !CodeList::PeppolCreditNoteType->contains($type)) {
            yield Finding::fatal('PEPPOL-EN16931-P0101', \sprintf(
                'The credit note type code (BT-3) "%s" is not allowed in Peppol BIS Billing (81, 83, 381, 396 or 532).',
                $type,
            ), 'BT-3');
        }
        if ($known && !$invoice->isCreditNote && !CodeList::PeppolInvoiceType->contains($type)) {
            yield Finding::fatal('PEPPOL-EN16931-P0100', \sprintf(
                'The invoice type code (BT-3) "%s" is not allowed in Peppol BIS Billing.',
                $type,
            ), 'BT-3');
        }
        if (!$invoice->isCreditNote && \in_array($type, ['326', '384', '389'], true)) {
            $slovak = $type === '384' && Countries::supplier($invoice) === 'SK' && Countries::customer($invoice) === 'SK';
            if (!self::bothGerman($invoice) && !$slovak) {
                yield Finding::fatal('PEPPOL-EN16931-P0112', \sprintf(
                    'Invoice type code %s is only allowed when %s; the seller is from %s and the buyer from %s.',
                    $type,
                    $type === '384'
                        ? 'both postal addresses are in Germany, or seller and buyer are both Slovak'
                        : 'both postal addresses are in Germany',
                    Countries::supplier($invoice) ?? 'an unknown country',
                    Countries::customer($invoice) ?? 'an unknown country',
                ), 'BT-3');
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
                yield Finding::fatal('PEPPOL-EN16931-R040', \sprintf(
                    'The allowance/charge amount is %s, but base amount %s x %s%% = %s.',
                    $amount,
                    $base,
                    $percentage,
                    Amounts::round($expected),
                ), 'BT-92', $where);
            }
        }
        if ($percentage !== null && $base === null) {
            yield Finding::fatal('PEPPOL-EN16931-R041', \sprintf(
                'The allowance/charge has a percentage (%s%%) but no base amount.',
                $percentage,
            ), 'BT-93', $where);
        }
        if ($base !== null && $percentage === null) {
            yield Finding::fatal('PEPPOL-EN16931-R042', \sprintf(
                'The allowance/charge has a base amount (%s) but no percentage.',
                $base,
            ), 'BT-94', $where);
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
            yield Finding::fatal('PEPPOL-EN16931-CL003', \sprintf('The charge reason code "%s" is not in UNTDID 7161.', $code), 'BT-105', $where);
        }
        if (!$allowanceCharge->isCharge && !CodeList::AllowanceReason->contains($code)) {
            yield Finding::fatal('PEPPOL-EN16931-CL002', \sprintf('The allowance reason code "%s" is not in the UNTDID 5189 subset.', $code), 'BT-98', $where);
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
                yield Finding::fatal('PEPPOL-EN16931-R044', 'A charge on the item price is not allowed; only a price discount is.', 'BT-147', $where);
            }
            if ($price->baseAmount !== null) {
                // Without a net price or a discount amount there is nothing that can add up.
                $expected = $price->amount === null ? null : $price->baseAmount->minus($price->amount);
                if ($expected === null || $line->unitPrice === null || !$line->unitPrice->isEqualTo($expected)) {
                    yield Finding::fatal('PEPPOL-EN16931-R046', \sprintf(
                        'The item net price (BT-146) is %s, but gross price (BT-148) %s - discount (BT-147) %s = %s.',
                        $line->unitPrice ?? 'missing',
                        $price->baseAmount,
                        $price->amount ?? 'missing',
                        $expected ?? '?',
                    ), 'BT-146', $where);
                }
            }
            yield from $this->reasonCode($price, $where);
        }

        $period = $invoice->period;
        $linePeriod = $line->period;
        if ($period?->start !== null && $linePeriod?->start !== null && $linePeriod->start < $period->start) {
            yield Finding::fatal('PEPPOL-EN16931-R110', \sprintf(
                'The line period starts (BT-134, %s) before the invoicing period (BT-73, %s).',
                $linePeriod->start->format('Y-m-d'),
                $period->start->format('Y-m-d'),
            ), 'BT-134', $where);
        }
        if ($period?->end !== null && $linePeriod?->end !== null && $linePeriod->end > $period->end) {
            yield Finding::fatal('PEPPOL-EN16931-R111', \sprintf(
                'The line period ends (BT-135, %s) after the invoicing period (BT-74, %s).',
                $linePeriod->end->format('Y-m-d'),
                $period->end->format('Y-m-d'),
            ), 'BT-135', $where);
        }

        $baseQuantity = $line->priceBaseQuantity;
        if ($baseQuantity !== null && !$baseQuantity->isPositive()) {
            yield Finding::fatal('PEPPOL-EN16931-R121', \sprintf(
                'The item price base quantity (BT-149) must be above zero, but is %s.',
                $baseQuantity,
            ), 'BT-149', $where);
        }
        if ($line->priceBaseQuantityUnitCode !== null && $line->quantity !== null && $line->priceBaseQuantityUnitCode !== $line->unitCode) {
            yield Finding::fatal('PEPPOL-EN16931-R130', \sprintf(
                'The unit of the price base quantity (BT-150) "%s" differs from the unit of the invoiced quantity (BT-130) "%s".',
                $line->priceBaseQuantityUnitCode,
                $line->unitCode ?? '',
            ), 'BT-150', $where);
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
            yield Finding::fatal('PEPPOL-EN16931-R120', \sprintf(
                'The line net amount (BT-131) is %s, but quantity %s x price %s / base quantity %s + charges %s - allowances %s = %s.',
                $line->netAmount ?? 'missing',
                $quantity,
                $price,
                $baseQuantity,
                $charges,
                $allowances,
                Amounts::round($expected),
            ), 'BT-131', $where);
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
                yield Finding::fatal($ruleId, \sprintf(
                    'Exemption reason code %s belongs to VAT category %s, but the breakdown row is in category %s.',
                    $code,
                    $category,
                    $subtotal->category ?? '(none)',
                ), 'BT-121', Locations::subtotal($subtotal));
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
            'tax representative' => $invoice->taxRepresentative,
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
            '0088' => ['PEPPOL-COMMON-R040', 'a GLN (13 digits with a GS1 check digit)', Checksums::gln($value)],
            '0192' => ['PEPPOL-COMMON-R041', 'a Norwegian organisation number (9 digits, modulo 11)', Checksums::norwegianOrganisationNumber($value)],
            '0184' => ['PEPPOL-COMMON-R042', 'a Danish CVR number (8 digits, optionally prefixed DK)', \preg_match('/^(DK)?\d{8}$/', $value) === 1],
            '0208' => ['PEPPOL-COMMON-R043', 'a Belgian enterprise number (10 digits starting 0 or 1, modulo 97)', Checksums::belgianEnterpriseNumber($value)],
            '0007' => ['PEPPOL-COMMON-R049', 'a Swedish organisation number (10 digits, Luhn)', Checksums::swedishOrganisationNumber($value)],
            '0151' => ['PEPPOL-COMMON-R050', 'an Australian Business Number (11 digits, modulo 89)', Checksums::australianBusinessNumber($value)],
            '0096' => ['PEPPOL-COMMON-R052', 'a Danish P number (10 digits)', \preg_match('/^\d{10}$/', $value) === 1],
            '0198' => ['PEPPOL-COMMON-R053', 'a Danish SE number (DK and 8 digits)', \preg_match('/^DK\d{8}$/', $value) === 1],
            '0106' => ['PEPPOL-COMMON-R054', 'a Dutch KVK number (8 digits)', \preg_match('/^\d{8}$/', $value) === 1],
            '0190' => ['PEPPOL-COMMON-R055', 'a Dutch OIN (20 digits)', \preg_match('/^\d{20}$/', $value) === 1],
            '9944' => ['PEPPOL-COMMON-R056-1', 'a Dutch VAT number (NL123456789B12)', \preg_match('/^NL\d{9}B\d{2}$/', $value) === 1],
            '0217' => ['PEPPOL-COMMON-R057', 'a Dutch establishment number (12 digits)', \preg_match('/^\d{12}$/', $value) === 1],
            default => null,
        };
        if ($format !== null && !$format[2]) {
            yield Finding::fatal($format[0], \sprintf(
                'The %s identifier "%s" in scheme %s is not %s.',
                $role,
                $value,
                $identifier->scheme ?? '',
                $format[1],
            ), self::roleTerm($role));
        }
        // Formats Peppol only warns about.
        $warning = match ($identifier->scheme) {
            '0201' => ['PEPPOL-COMMON-R044', 'an Italian IPA code (6 letters or digits)', Checksums::italianIpaCode($value)],
            '0210' => ['PEPPOL-COMMON-R045', 'an Italian codice fiscale (16 characters, or 11 digits)', Checksums::italianCodiceFiscale($value)],
            '9907' => $endpoint
                ? ['PEPPOL-COMMON-R046', 'an Italian codice fiscale (16 characters, or 11 digits)', Checksums::italianCodiceFiscale($value)]
                : null,
            '0211' => ['PEPPOL-COMMON-R047', 'an Italian partita IVA (when prefixed IT: 11 digits with a valid check digit)', Checksums::italianPartitaIva($value)],
            '0240' => ['PEPPOL-COMMON-R059', 'a Luxembourg matricule (11 digits with a valid check digit)', Checksums::luxembourgMatricule($value)],
            default => null,
        };
        if ($warning !== null && !$warning[2]) {
            yield Finding::warning($warning[0], \sprintf(
                'The %s identifier "%s" in scheme %s is not %s.',
                $role,
                $value,
                $identifier->scheme ?? '',
                $warning[1],
            ), self::roleTerm($role));
        }
    }

    /** @return iterable<Finding> */
    private function vatFormat(string $vatId, string $role): iterable
    {
        $upper = \strtoupper($vatId);
        $checks = [];
        if (\str_starts_with($vatId, 'NL')) {
            $checks[] = ['PEPPOL-COMMON-R056-2', Severity::Fatal, 'NL123456789B12', \preg_match('/^NL\d{9}B\d{2}$/', $vatId) === 1];
        }
        if (\str_starts_with($upper, 'LU')) {
            $checks[] = ['PEPPOL-COMMON-R058', Severity::Warning, 'LU and 8 digits with a modulo-89 check', Checksums::luxembourgVatNumber($upper)];
        }
        if (\str_starts_with($upper, 'BE')) {
            $checks[] = ['PEPPOL-COMMON-R062', Severity::Warning, 'BE and a valid enterprise number', Checksums::belgianEnterpriseNumber(\substr($upper, 2))];
        }
        foreach ($checks as [$ruleId, $severity, $format, $ok]) {
            if (!$ok) {
                yield new Finding($ruleId, $severity, \sprintf(
                    'The %s VAT identifier "%s" does not have the format %s.',
                    $role,
                    $vatId,
                    $format,
                ), $role === 'buyer' ? 'BT-48' : ($role === 'seller' ? 'BT-31' : 'BT-63'));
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
