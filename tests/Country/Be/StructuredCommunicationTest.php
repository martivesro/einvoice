<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\StructuredCommunication;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Totals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StructuredCommunicationTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function values(): iterable
    {
        yield 'printed form' => ['+++123/4567/89002+++', '123456789002'];
        yield 'asterisks' => ['***123/4567/89002***', '123456789002'];
        yield 'without the plus signs' => ['123/4567/89002', '123456789002'];
        yield 'digits only' => ['123456789002', '123456789002'];
        yield 'with spaces' => ['+++ 123 / 4567 / 89002 +++', '123456789002'];
        yield 'remainder 0 gives 97' => ['+++000/0000/00097+++', '000000000097'];
        yield 'reference 97 gives 97' => ['+++000/0000/09797+++', '000000009797'];
        yield 'wrong check digits' => ['+++123/4567/89003+++', null];
        yield 'check digits 00 are never valid' => ['000000000000', null];
        yield 'eleven digits' => ['12345678900', null];
        yield 'thirteen digits' => ['1234567890021', null];
        yield 'mixed markers' => ['+++123/4567/89002***', null];
        yield 'letters' => ['+++123/4567/8900A+++', null];
        yield 'an RF creditor reference' => ['RF18539007547034', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('values')]
    public function testReadsTheCommonForms(string $value, ?string $digits): void
    {
        self::assertSame($digits, StructuredCommunication::parse($value)?->digits);
        self::assertSame($digits !== null, StructuredCommunication::isValid($value));
    }

    /** @return iterable<string, array{string|int, string}> */
    public static function references(): iterable
    {
        yield 'ten digits' => ['1234567890', '+++123/4567/89002+++'];
        yield 'short reference is padded' => ['2026123', '+++000/2026/12384+++'];
        yield 'integer' => [2026123, '+++000/2026/12384+++'];
        yield 'zero' => ['0', '+++000/0000/00097+++'];
    }

    #[DataProvider('references')]
    public function testGeneratesTheCheckDigits(string|int $reference, string $formatted): void
    {
        $communication = StructuredCommunication::generate($reference);

        self::assertSame($formatted, $communication->formatted());
        self::assertTrue(StructuredCommunication::isValid($formatted));
        self::assertSame(\str_pad((string) $reference, 10, '0', \STR_PAD_LEFT), $communication->reference());
        self::assertTrue($communication->equals(StructuredCommunication::fromString((string) $communication)));
    }

    /** @return iterable<string, array{string|int}> */
    public static function badReferences(): iterable
    {
        yield 'eleven digits' => ['12345678901'];
        yield 'negative' => [-5];
        yield 'letters' => ['FV-2026'];
        yield 'empty' => [''];
    }

    #[DataProvider('badReferences')]
    public function testRefusesAReferenceThatIsNotOneToTenDigits(string|int $reference): void
    {
        $this->expectException(InvalidValueException::class);

        StructuredCommunication::generate($reference);
    }

    public function testFromStringThrowsALibraryException(): void
    {
        try {
            StructuredCommunication::fromString('+++123/4567/89003+++');
            self::fail('Expected an exception.');
        } catch (EInvoiceException $e) {
            self::assertInstanceOf(InvalidValueException::class, $e);
            self::assertStringContainsString('"+++123/4567/89003+++"', $e->getMessage());
        }
    }

    /** @return iterable<string, array{list<?string>, ?string}> */
    public static function invoices(): iterable
    {
        yield 'digits in the remittance' => [['123456789002'], '123456789002'];
        yield 'printed form in the remittance' => [['+++123/4567/89002+++'], '123456789002'];
        yield 'the first payment means without one' => [[null, 'Factuur 17', '+++000/2026/12384+++'], '000202612384'];
        yield 'free text with a number is not one' => [['Factuur 123456789002 van december'], null];
        yield 'wrong check digits' => [['+++123/4567/89003+++'], null];
        yield 'no payment means' => [[], null];
    }

    /** @param list<?string> $remittances */
    #[DataProvider('invoices')]
    public function testFindsItInTheRemittanceInformation(array $remittances, ?string $digits): void
    {
        $invoice = new Invoice(
            seller: new Party(),
            buyer: new Party(),
            totals: new Totals(),
            paymentMeans: \array_map(static fn(?string $r): PaymentMeans => new PaymentMeans(code: '30', remittance: $r), $remittances),
        );

        self::assertSame($digits, StructuredCommunication::fromInvoice($invoice)?->digits);
    }
}
