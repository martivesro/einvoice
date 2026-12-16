<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Dk;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\Dk\DanishPayment;
use Martive\EInvoice\Country\Dk\DanishRules;
use Martive\EInvoice\Country\Dk\NonVatTax;
use Martive\EInvoice\Country\Dk\PaymentSlip;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Tests\Validation\Edit;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentsTest extends TestCase
{
    public function testComputesTheCheckDigitOfThePbsSpecification(): void
    {
        // The worked example of PBS, "Fremstilling af indbetalingskort +71<" (2009): 02684014996532 gets check digit 8.
        self::assertSame('026840149965328', PaymentSlip::withCheckDigit('02684014996532'));
        self::assertTrue(PaymentSlip::isValidPaymentId('71', '026840149965328'));
        self::assertFalse(PaymentSlip::isValidPaymentId('71', '026840149965327'));
        self::assertFalse(PaymentSlip::isValidPaymentId('71', '0268401499653280'), 'Kortart 71 has 15 digits.');
        self::assertTrue(PaymentSlip::isValidPaymentId('75', PaymentSlip::withCheckDigit('000001040001250')));
        self::assertFalse(PaymentSlip::isValidPaymentId('73', '026840149965328'), 'Kortart 73 has no payment identification.');
        self::assertTrue(PaymentSlip::isValidPaymentId('04', '1234567890123456'), 'Giro: the length only.');
        self::assertFalse(PaymentSlip::isValidPaymentId('99', '1234567890123456'));
    }

    public function testRefusesACheckDigitOfNothingButDigits(): void
    {
        $this->expectException(InvalidValueException::class);

        PaymentSlip::withCheckDigit('12AB');
    }

    /** @return iterable<string, array{string, string, string, string}> line, card type, payment means code, payment ID (BT-83) */
    public static function slips(): iterable
    {
        yield 'FI 71' => ['+71<026840149965328+87654321<', '71', '93', '71#026840149965328'];
        yield 'FI 71 with spaces, no leading plus' => ['71< 026840149965328 + 87654321 <', '71', '93', '71#026840149965328'];
        yield 'FI 73' => ['+73<+87654321<', '73', '93', '73#'];
        yield 'FI 75' => ['+75<' . PaymentSlip::withCheckDigit('000001040001250') . '+87654321<', '75', '93', '75#' . PaymentSlip::withCheckDigit('000001040001250')];
        yield 'giro 01' => ['+01<+1234567<', '01', '50', '01#'];
        yield 'giro 04' => ['+04<1234567890123456+12345678<', '04', '50', '04#1234567890123456'];
        yield 'giro 15' => ['+15<1234567890123456+1234567<', '15', '50', '15#1234567890123456'];
    }

    #[DataProvider('slips')]
    public function testReadsPaymentLinesIntoPaymentMeansTheDanishRulesAccept(string $line, string $cardType, string $code, string $paymentId): void
    {
        $slip = PaymentSlip::fromString($line);
        $means = $slip->paymentMeans();

        self::assertSame($cardType, $slip->cardType);
        self::assertSame($code, $means->code);
        self::assertSame($code, $slip->paymentMeansCode());
        self::assertSame($paymentId, $means->remittance);
        self::assertSame($slip->account, $means->account?->id);
        self::assertEquals($slip, PaymentSlip::parse((string) $slip), 'The payment line reads back.');
        self::assertSame([], (new Validator(new DanishRules()))->validate(Edit::invoice(['paymentMeans' => [$means]], DanishInvoices::domestic()))->ruleIds());
    }

    /** @return iterable<string, array{string}> */
    public static function notSlips(): iterable
    {
        yield 'wrong check digit' => ['+71<026840149965327+87654321<'];
        yield '71 without a payment identification' => ['+71<+87654321<'];
        yield '73 with a payment identification' => ['+73<026840149965328+87654321<'];
        yield 'FI creditor of 7 digits' => ['+71<026840149965328+8765432<'];
        yield 'giro account of 6 digits' => ['+01<+123456<'];
        yield 'unknown card type' => ['+72<026840149965328+87654321<'];
        yield 'no creditor' => ['+71<026840149965328<'];
        yield 'text' => ['FIK 71 please'];
    }

    #[DataProvider('notSlips')]
    public function testRefusesWhatIsNoValidSlip(string $line): void
    {
        self::assertNull(PaymentSlip::parse($line));
        $this->expectException(InvalidValueException::class);
        PaymentSlip::fromString($line);
    }

    public function testBuildsSlipsFromTheirParts(): void
    {
        self::assertSame('+71<026840149965328+87654321<', (string) PaymentSlip::of('71', '8765 4321', '0268 4014 9965 328'));
        self::assertSame('+73<+87654321<', (string) PaymentSlip::of('73', '87654321'));
        self::assertNull(PaymentSlip::of('73', '87654321', '1'));
        self::assertNull(PaymentSlip::of('71', '87654321'));
        self::assertNull(PaymentSlip::of('71', '8765432A', '026840149965328'));
    }

    public function testBuildsBankTransfersAndDirectDebitsTheDanishRulesAccept(): void
    {
        $transfer = DanishPayment::bankTransfer('1234', '000 123 4567', paymentId: ' 2026-1043 ', accountName: 'Eksempel Leverandør ApS');
        self::assertEquals(new PaymentMeans('42', remittance: '2026-1043', account: new BankAccount('0001234567', 'Eksempel Leverandør ApS', '1234')), $transfer);
        self::assertSame('31', DanishPayment::bankTransfer('1234', '0001234567', code: '31')->code);

        $debit = DanishPayment::directDebit('BS-000123', '1234-0001234567');
        self::assertSame('49', $debit->code);
        self::assertSame('BS-000123', $debit->mandateId);
        self::assertSame('12340001234567', $debit->debitedAccountId);

        foreach ([$transfer, $debit] as $means) {
            self::assertSame([], (new Validator(new DanishRules()))->validate(Edit::invoice(['paymentMeans' => [$means]], DanishInvoices::domestic()))->ruleIds());
        }
    }

    public function testBuildsANonVatTaxTheDanishRulesAccept(): void
    {
        $tax = NonVatTax::charge('120.00', '0010', 'S', '25', ' Miljøafgift ');

        self::assertTrue($tax->isCharge);
        self::assertSame('ZZZ', $tax->reasonCode);
        self::assertSame('0010#Miljøafgift', $tax->reason);
        self::assertTrue(BigDecimal::of('120.00')->isEqualTo($tax->amount ?? BigDecimal::zero()));
        self::assertSame('0010', NonVatTax::reason('0010'));
        self::assertSame('0010', NonVatTax::reason('0010', ''));
        self::assertTrue(DanishRules::isNonVatTaxReason(NonVatTax::reason('0010', 'Elafgift')));
        self::assertNull(NonVatTax::charge('1', '0010', 'O', null)->vatRate);
    }

    public function testRefusesANonVatTaxAmountThatIsNoNumber(): void
    {
        $this->expectException(InvalidValueException::class);

        NonVatTax::charge('twelve', '0010', 'S', '25');
    }
}
