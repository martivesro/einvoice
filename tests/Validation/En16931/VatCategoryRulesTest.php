<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\En16931;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Model\VatSubtotal;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\En16931\VatCategoryRules;
use Martive\EInvoice\Validation\RuleSet;
use PHPUnit\Framework\TestCase;

final class VatCategoryRulesTest extends TestCase
{
    use ChecksViolations;

    /** code => [rule prefix, a valid rate, a wrong rate, exactly one breakdown row] */
    private const CATEGORIES = [
        'S' => ['BR-S', '23', '0', false],
        'Z' => ['BR-Z', '0', '5', true],
        'E' => ['BR-E', '0', '5', true],
        'AE' => ['BR-AE', '0', '5', true],
        'K' => ['BR-IC', '0', '5', true],
        'G' => ['BR-G', '0', '5', true],
        'O' => ['BR-O', null, '0', true],
        'L' => ['BR-IG', '7', '-1', false],
        'M' => ['BR-IP', '7', '-1', false],
    ];

    public static function ruleSet(): RuleSet
    {
        return new VatCategoryRules();
    }

    public static function violations(): iterable
    {
        foreach (self::CATEGORIES as $code => [$prefix, $rate, $wrongRate, $exactlyOne]) {
            $valid = V::inCategory($code);
            $goodRate = $rate === null ? null : V::d($rate);

            yield "{$prefix}-01 no breakdown row" => ["{$prefix}-01", Edit::invoice(['vatBreakdown' => []], $valid)];
            if ($exactlyOne) {
                yield "{$prefix}-01 two breakdown rows" => ["{$prefix}-01", Edit::invoice([
                    'vatBreakdown' => [...$valid->vatBreakdown, ...$valid->vatBreakdown],
                ], $valid)];
            }

            $withoutIdentifiers = self::withoutRequiredIdentifiers($code, $valid);
            $everywhere = Edit::invoice(['allowancesCharges' => [
                self::zeroAllowanceCharge(false, $code, $goodRate),
                self::zeroAllowanceCharge(true, $code, $goodRate),
            ]], $withoutIdentifiers);
            yield "{$prefix}-02 line without the identifiers" => ["{$prefix}-02", $withoutIdentifiers];
            yield "{$prefix}-03 allowance without the identifiers" => ["{$prefix}-03", $everywhere];
            yield "{$prefix}-04 charge without the identifiers" => ["{$prefix}-04", $everywhere];

            yield "{$prefix}-05 wrong line rate" => ["{$prefix}-05", Edit::line(0, ['vatRate' => V::d($wrongRate)], $valid)];
            yield "{$prefix}-06 wrong allowance rate" => ["{$prefix}-06", Edit::invoice([
                'allowancesCharges' => [self::zeroAllowanceCharge(false, $code, V::d($wrongRate))],
            ], $valid)];
            yield "{$prefix}-07 wrong charge rate" => ["{$prefix}-07", Edit::invoice([
                'allowancesCharges' => [self::zeroAllowanceCharge(true, $code, V::d($wrongRate))],
            ], $valid)];
            yield "{$prefix}-08 taxable amount off" => ["{$prefix}-08", Edit::subtotal(0, ['taxableAmount' => V::d('99.00')], $valid)];
            yield "{$prefix}-09 VAT amount off" => ["{$prefix}-09", Edit::subtotal(0, [
                'taxAmount' => $rate === null || BigDecimal::of($rate)->isZero() ? V::d('0.01') : V::d('25.00'),
            ], $valid)];
            yield "{$prefix}-10 exemption reason" => ["{$prefix}-10", Edit::subtotal(0, [
                'exemptionReasonCode' => $valid->vatBreakdown[0]->exemptionReasonCode === null ? 'VATEX-EU-79-C' : null,
                'exemptionReason' => null,
            ], $valid)];
        }

        yield 'BR-S-08 per rate: a second rate whose lines are missing' => ['BR-S-08', Edit::invoice([
            'vatBreakdown' => [...V::domestic()->vatBreakdown, new VatSubtotal('S', V::d('5'), V::d('10.00'), V::d('0.50'))],
        ])];
        yield 'BR-S-05 missing line rate' => ['BR-S-05', Edit::line(0, ['vatRate' => null])];

        $k = V::inCategory('K');
        yield 'BR-IC-11 no delivery date or period' => ['BR-IC-11', Edit::invoice([
            'period' => null,
            'delivery' => Copy::with($k->delivery ?? throw new \LogicException(), ['date' => null]),
        ], $k)];
        yield 'BR-IC-11 empty period' => ['BR-IC-11', Edit::invoice(['period' => new Period(), 'delivery' => null], $k)];
        yield 'BR-IC-12 no deliver-to country' => ['BR-IC-12', Edit::invoice(['delivery' => null], $k)];

        $o = V::inCategory('O');
        $standard = V::inCategory('S');
        yield 'BR-O-11 another breakdown row' => ['BR-O-11', Edit::invoice([
            'vatBreakdown' => [...$o->vatBreakdown, ...$standard->vatBreakdown],
        ], $o)];
        yield 'BR-O-12 a standard rated line' => ['BR-O-12', Edit::invoice(['lines' => [...$o->lines, ...$standard->lines]], $o)];
        yield 'BR-O-13 a standard rated allowance' => ['BR-O-13', Edit::invoice([
            'allowancesCharges' => [self::zeroAllowanceCharge(false, 'S', V::d('23'))],
        ], $o)];
        yield 'BR-O-14 a standard rated charge' => ['BR-O-14', Edit::invoice([
            'allowancesCharges' => [self::zeroAllowanceCharge(true, 'S', V::d('23'))],
        ], $o)];

        $b = V::inCategory('B');
        yield 'BR-B-01 split payment from a Slovak seller' => ['BR-B-01', Edit::seller([
            'address' => new Address(street: 'Hlavná 1', city: 'Bratislava', postalCode: '811 01', countryCode: 'SK'),
        ], $b)];
        yield 'BR-B-02 split payment next to standard rate' => ['BR-B-02', Edit::invoice([
            'allowancesCharges' => [self::zeroAllowanceCharge(true, 'S', V::d('23'))],
        ], $b)];
    }

    private static function withoutRequiredIdentifiers(string $category, Invoice $invoice): Invoice
    {
        return match ($category) {
            'AE' => Edit::buyer(['vatId' => null, 'legalId' => null], $invoice),
            'K' => Edit::buyer(['vatId' => null], $invoice),
            'O' => Edit::seller(['vatId' => 'SK2021234567'], $invoice),
            default => Edit::seller(['vatId' => null, 'taxRegistrationId' => null], $invoice),
        };
    }

    /** An allowance or charge of zero, so it changes a category without changing any total. */
    private static function zeroAllowanceCharge(bool $isCharge, string $category, ?BigDecimal $rate): AllowanceCharge
    {
        return new AllowanceCharge($isCharge, V::d('0.00'), reason: 'Test', vatCategory: $category, vatRate: $rate);
    }
}
