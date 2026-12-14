<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\En16931;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Delivery;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\ItemAttribute;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Tests\Validation\ChecksViolations;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Tests\Validation\ValidInvoices as V;
use Martive\EInvoice\Validation\En16931\CoreRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class CoreRulesTest extends TestCase
{
    use ChecksViolations;

    public static function ruleSet(): RuleSet
    {
        return new CoreRules();
    }

    public static function violations(): iterable
    {
        $lineAllowance = new AllowanceCharge(false, V::d('1.00'), reason: 'Discount');
        $lineCharge = new AllowanceCharge(true, V::d('1.00'), reason: 'Packing');

        yield 'BR-01 no specification identifier' => ['BR-01', Edit::invoice(['customizationId' => null])];
        yield 'BR-02 no invoice number' => ['BR-02', Edit::invoice(['number' => null])];
        yield 'BR-03 no issue date' => ['BR-03', Edit::invoice(['issueDate' => null])];
        yield 'BR-04 no type code' => ['BR-04', Edit::invoice(['typeCode' => null])];
        yield 'BR-05 no currency' => ['BR-05', Edit::invoice(['currency' => null])];
        yield 'BR-06 seller has only a trading name' => ['BR-06', Edit::seller(['name' => null, 'tradingName' => 'Vzor'])];
        yield 'BR-07 no buyer name' => ['BR-07', Edit::buyer(['name' => null])];
        yield 'BR-08 no seller address' => ['BR-08', Edit::seller(['address' => null])];
        yield 'BR-09 no seller country' => ['BR-09', Edit::seller(['address' => new Address(city: 'Bratislava')])];
        yield 'BR-10 no buyer address' => ['BR-10', Edit::buyer(['address' => null])];
        yield 'BR-11 no buyer country' => ['BR-11', Edit::buyer(['address' => new Address(city: 'Košice')])];
        yield 'BR-12 no line net total' => ['BR-12', Edit::totals(['lineNetAmount' => null])];
        yield 'BR-13 no total without VAT' => ['BR-13', Edit::totals(['taxExclusive' => null])];
        yield 'BR-14 no total with VAT' => ['BR-14', Edit::totals(['taxInclusive' => null])];
        yield 'BR-15 no amount due' => ['BR-15', Edit::totals(['payable' => null])];
        yield 'BR-16 no lines' => ['BR-16', Edit::invoice(['lines' => []])];
        yield 'BR-17 payee without name' => ['BR-17', Edit::invoice(['payee' => new Party(legalId: new Identifier('12345679', '0158'))])];
        yield 'BR-17 payee with the seller\'s name' => ['BR-17', Edit::invoice(['payee' => new Party(tradingName: 'Vzorový obchod')], Edit::seller(['tradingName' => 'Vzorový obchod']))];
        yield 'BR-17 payee with the seller\'s identifier' => ['BR-17', Edit::invoice(
            ['payee' => new Party(tradingName: 'Faktoring a.s.', identifiers: [new Identifier('4006381333931', '0088')])],
            Edit::seller(['identifiers' => [new Identifier('4006381333931', '0088')]]),
        )];
        yield 'BR-18 tax representative with only a registration name' => ['BR-18', Edit::invoice(['taxRepresentative' => new Party(name: 'Zástupca s.r.o.', vatId: 'SK2120000006', address: new Address(countryCode: 'SK'))])];
        yield 'BR-18 tax representative without name' => ['BR-18', Edit::invoice(['taxRepresentative' => new Party(vatId: 'SK2120000006', address: new Address(countryCode: 'SK'))])];
        yield 'BR-19 tax representative without address' => ['BR-19', Edit::invoice(['taxRepresentative' => new Party(name: 'Zástupca', vatId: 'SK2120000006')])];
        yield 'BR-20 tax representative address without country' => ['BR-20', Edit::invoice(['taxRepresentative' => new Party(name: 'Zástupca', vatId: 'SK2120000006', address: new Address(city: 'Bratislava'))])];
        yield 'BR-21 line without identifier' => ['BR-21', Edit::line(0, ['id' => null])];
        yield 'BR-22 line without quantity' => ['BR-22', Edit::line(0, ['quantity' => null])];
        yield 'BR-23 line without unit' => ['BR-23', Edit::line(0, ['unitCode' => null])];
        yield 'BR-24 line without net amount' => ['BR-24', Edit::line(0, ['netAmount' => null])];
        yield 'BR-25 line without item name' => ['BR-25', Edit::line(0, ['itemName' => null])];
        yield 'BR-26 line without net price' => ['BR-26', Edit::line(0, ['unitPrice' => null])];
        yield 'BR-27 missing net price' => ['BR-27', Edit::line(0, ['unitPrice' => null])];
        yield 'BR-27 negative net price' => ['BR-27', Edit::line(0, ['unitPrice' => V::d('-100.00')])];
        yield 'BR-28 negative gross price' => ['BR-28', Edit::line(1, ['priceAllowanceCharge' => new AllowanceCharge(false, V::d('2.00'), V::d('-12.00'))])];
        yield 'BR-29 invoicing period ends before it starts' => ['BR-29', Edit::invoice(['period' => new Period(V::date('2026-11-30'), V::date('2026-11-01'))])];
        yield 'BR-30 line period ends before it starts' => ['BR-30', Edit::line(0, ['period' => new Period(V::date('2026-11-15'), V::date('2026-11-14'))])];
        yield 'BR-31 allowance without amount' => ['BR-31', Edit::allowanceCharge(0, ['amount' => null])];
        yield 'BR-32 allowance without VAT category' => ['BR-32', Edit::allowanceCharge(0, ['vatCategory' => null])];
        yield 'BR-33 allowance without reason' => ['BR-33', Edit::allowanceCharge(0, ['reason' => null, 'reasonCode' => null])];
        yield 'BR-36 charge without amount' => ['BR-36', Edit::allowanceCharge(1, ['amount' => null])];
        yield 'BR-37 charge without VAT category' => ['BR-37', Edit::allowanceCharge(1, ['vatCategory' => null])];
        yield 'BR-38 charge without reason' => ['BR-38', Edit::allowanceCharge(1, ['reason' => null, 'reasonCode' => null])];
        yield 'BR-41 line allowance without amount' => ['BR-41', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, reason: 'Discount')]])];
        yield 'BR-42 line allowance without reason' => ['BR-42', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(false, V::d('1.00'))]])];
        yield 'BR-43 line charge without amount' => ['BR-43', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, reason: 'Packing')]])];
        yield 'BR-44 line charge without reason' => ['BR-44', Edit::line(0, ['allowancesCharges' => [new AllowanceCharge(true, V::d('1.00'))]])];
        yield 'BR-45 breakdown without taxable amount' => ['BR-45', Edit::subtotal(0, ['taxableAmount' => null])];
        yield 'BR-46 breakdown without VAT amount' => ['BR-46', Edit::subtotal(0, ['taxAmount' => null])];
        yield 'BR-47 breakdown without category' => ['BR-47', Edit::subtotal(0, ['category' => null])];
        yield 'BR-48 breakdown without rate' => ['BR-48', Edit::subtotal(0, ['rate' => null])];
        yield 'BR-49 payment means without code' => ['BR-49', Edit::payment(['code' => null])];
        yield 'BR-51 masked card number longer than ten characters' => ['BR-51', Edit::invoice(['paymentMeans' => [new PaymentMeans(code: '48', cardNumber: '411111******1111')]])];
        yield 'BR-51 full card number' => ['BR-51', Edit::invoice(['paymentMeans' => [new PaymentMeans(code: '48', cardNumber: '4111111111111111')]])];
        yield 'BR-52 attachment without reference' => ['BR-52', Edit::invoice(['attachments' => [new Attachment(filename: 'a.pdf')]])];
        yield 'BR-53 tax currency without VAT total in it' => ['BR-53', Edit::invoice(['taxCurrency' => 'CZK'])];
        yield 'BR-54 item attribute without value' => ['BR-54', Edit::line(0, ['attributes' => [new ItemAttribute('Farba', null)]])];
        yield 'BR-56 tax representative without VAT identifier' => ['BR-56', Edit::invoice(['taxRepresentative' => new Party(name: 'Zástupca', address: new Address(countryCode: 'SK'))])];
        yield 'BR-57 deliver-to address without country' => ['BR-57', Edit::invoice(['delivery' => new Delivery(address: new Address(city: 'Žilina'))])];
        yield 'BR-61 SEPA credit transfer without account' => ['BR-61', Edit::payment(['code' => '58', 'account' => null])];
        yield 'BR-62 seller address without scheme' => ['BR-62', Edit::seller(['endpoint' => new Identifier('2021234567')])];
        yield 'BR-63 buyer address without scheme' => ['BR-63', Edit::buyer(['endpoint' => new Identifier('2029876541')])];
        yield 'BR-64 standard item identifier without scheme' => ['BR-64', Edit::line(1, ['standardItemId' => new Identifier('4006381333931')])];
        yield 'BR-65 classification without scheme' => ['BR-65', Edit::line(0, ['classifications' => [new Identifier('86101710')]])];

        yield 'BR-42 with a charge next to it' => ['BR-42', Edit::line(0, ['allowancesCharges' => [$lineCharge, new AllowanceCharge(false, V::d('1.00'))]])];
        yield 'BR-44 with an allowance next to it' => ['BR-44', Edit::line(0, ['allowancesCharges' => [$lineAllowance, new AllowanceCharge(true, V::d('1.00'))]])];
    }

    public function testAVatAccountingCurrencyEqualToTheInvoiceCurrencyHasItsVatTotal(): void
    {
        $report = (new Validator(new CoreRules()))->validate(Edit::invoice(['taxCurrency' => 'EUR']));

        self::assertFalse($report->hasRule('BR-53'));
    }

    public function testACompleteTaxRepresentativePayeeAndMaskedCardNumberPass(): void
    {
        $invoice = Edit::invoice([
            'taxRepresentative' => new Party(tradingName: 'Zástupca s.r.o.', vatId: 'SK2120000006', address: new Address(countryCode: 'SK')),
            'payee' => new Party(tradingName: 'Faktoring a.s.'),
            'paymentMeans' => [new PaymentMeans(code: '48', cardNumber: '1111')],
        ]);

        self::assertCount(0, (new Validator(new CoreRules()))->validate($invoice));
    }
}
