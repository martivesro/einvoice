<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk;

use Martive\EInvoice\Country\Sk\SlovakProfile;
use Martive\EInvoice\Country\Sk\SlovakRules;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\DocumentReference;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Severity;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlovakRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return (new SlovakProfile())->rules();
    }

    public static function violations(): iterable
    {
        yield 'SK-R-001 corrected invoice without the corrected one' => ['SK-R-001', Edit::invoice(['typeCode' => '384'])];
        // Peppol's supplier and customer country come from the VAT identifiers first.
        $prague = new Address('Národní 1', city: 'Praha', postalCode: '110 00', countryCode: 'CZ');
        yield 'SK-R-001 Slovak VAT identifiers at Czech addresses' => ['SK-R-001', Edit::buyer(['address' => $prague], Edit::seller(['address' => $prague], Edit::invoice(['typeCode' => '384'])))];
        $seller = V::domestic()->seller->address ?? throw new \LogicException();
        $buyer = V::domestic()->buyer->address ?? throw new \LogicException();
        $cases = [
            'SK-R-002' => ['seller', 'street'],
            'SK-R-003' => ['seller', 'city'],
            'SK-R-004' => ['seller', 'postalCode'],
            'SK-R-005' => ['buyer', 'street'],
            'SK-R-006' => ['buyer', 'city'],
            'SK-R-007' => ['buyer', 'postalCode'],
        ];
        foreach ($cases as $rule => [$role, $property]) {
            $address = \Martive\EInvoice\Tests\Validation\Copy::with($role === 'seller' ? $seller : $buyer, [$property => null]);
            yield "{$rule} {$role} without {$property}" => [$rule, $role === 'seller' ? Edit::seller(['address' => $address]) : Edit::buyer(['address' => $address])];
        }
    }

    /** @return iterable<string, array{Invoice}> */
    public static function notDomestic(): iterable
    {
        $czech = new Address(countryCode: 'CZ');
        yield 'foreign buyer without street' => [Edit::buyer(['address' => $czech, 'vatId' => 'CZ12345678'])];
        yield 'foreign seller without city' => [Edit::seller(['address' => $czech])];
        yield 'corrected invoice that names the corrected one' => [Edit::invoice([
            'typeCode' => '384',
            'precedingInvoices' => [new DocumentReference('FV-2026/000700', V::date('2026-11-30'))],
        ])];
        yield 'corrected invoice to a Czech buyer' => [Edit::buyer(['vatId' => 'CZ12345678', 'address' => new Address('Národní 1', city: 'Praha', postalCode: '110 00', countryCode: 'CZ')], Edit::invoice(['typeCode' => '384']))];
        yield 'credit note of type 384 is not an invoice' => [Edit::invoice(['typeCode' => '384', 'isCreditNote' => true])];
    }

    #[DataProvider('notDomestic')]
    public function testLeavesOtherInvoicesAlone(Invoice $invoice): void
    {
        self::assertCount(0, (new Validator(new SlovakRules()))->validate($invoice));
    }

    public function testEverySlovakRuleIsAWarningForNow(): void
    {
        $invoice = Edit::buyer(['address' => new Address(countryCode: 'SK')], Edit::seller(['address' => new Address(countryCode: 'SK')], Edit::invoice(['typeCode' => '384'])));

        $report = (new Validator(new SlovakRules()))->validate($invoice);

        self::assertSame(['SK-R-001', 'SK-R-002', 'SK-R-003', 'SK-R-004', 'SK-R-005', 'SK-R-006', 'SK-R-007'], $report->ruleIds());
        self::assertTrue($report->isValid());
        self::assertSame([], $report->fatals());
        self::assertSame(Severity::Warning, $report->findings[0]->severity);
        self::assertSame('SK', (new SlovakProfile())->countryCode());
    }
}
