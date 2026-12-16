<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Be;

use Martive\EInvoice\Country\Be\EnterpriseNumber;
use Martive\EInvoice\Country\Be\EstablishmentUnitNumber;
use Martive\EInvoice\Country\Be\ParticipantId;
use Martive\EInvoice\Country\Be\VatNumber;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Validation\Support\Checksums;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function enterpriseNumbers(): iterable
    {
        yield 'ten digits' => ['0123456749', '0123456749'];
        yield 'dotted, as the KBO publishes it' => ['0123.456.749', '0123456749'];
        yield 'with spaces' => ['0123 456 749', '0123456749'];
        yield 'older nine-digit form' => ['123.456.749', '0123456749'];
        yield 'with the BE of the VAT number' => ['BE 0123.456.749', '0123456749'];
        yield 'lower-case be' => ['be0123456749', '0123456749'];
        yield 'starting with 1' => ['1000.000.021', '1000000021'];
        yield 'check digits 97 (remainder 0)' => ['0000000097', '0000000097'];
        yield 'surrounding whitespace' => [" 0123456749\n", '0123456749'];
        yield 'wrong check digits' => ['0123456748', null];
        yield 'starting with 2: an establishment unit' => ['2123456791', null];
        yield 'eleven digits' => ['01234567490', null];
        yield 'eight digits' => ['01234567', null];
        yield 'letters' => ['0123A56749', null];
        yield 'another country prefix' => ['NL0123456749', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('enterpriseNumbers')]
    public function testReadsEnterpriseNumbersInEveryCommonForm(string $value, ?string $digits): void
    {
        self::assertSame($digits, EnterpriseNumber::parse($value)?->digits);
        self::assertSame($digits !== null, EnterpriseNumber::isValid($value));
    }

    /** @return iterable<string, array{string}> */
    public static function tenDigits(): iterable
    {
        foreach (self::enterpriseNumbers() as $name => [$value]) {
            if (\preg_match('/^\d{10}$/', $value) === 1) {
                yield $name => [$value];
            }
        }
        yield 'establishment unit' => ['2123456791'];
        yield 'all zeros' => ['0000000000'];
    }

    /** The library's Peppol rule PEPPOL-COMMON-R043 and this class agree on every ten-digit value. */
    #[DataProvider('tenDigits')]
    public function testAgreesWithThePeppolCheckOnTenDigits(string $value): void
    {
        self::assertSame(Checksums::belgianEnterpriseNumber($value), EnterpriseNumber::isValid($value));
    }

    public function testFormatsAndConvertsAnEnterpriseNumber(): void
    {
        $number = EnterpriseNumber::fromString('0123456749');

        self::assertSame('0123.456.749', $number->formatted());
        self::assertSame('0123456749', (string) $number);
        self::assertSame('BE0123456749', (string) $number->vatNumber());
        self::assertSame('BE 0123.456.749', $number->vatNumber()->formatted());
        self::assertSame('0208:0123456749', (string) $number->participantId());
        self::assertTrue($number->equals(EnterpriseNumber::fromString('123.456.749')));
        self::assertFalse($number->equals(EnterpriseNumber::fromString('1000000021')));
    }

    public function testComputesTheCheckDigits(): void
    {
        self::assertSame('0123456749', EnterpriseNumber::withCheckDigits('01234567')->digits);
        self::assertSame('0000000097', EnterpriseNumber::withCheckDigits('00000000')->digits);

        $this->expectException(InvalidValueException::class);
        EnterpriseNumber::withCheckDigits('21234567');
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function vatNumbers(): iterable
    {
        yield 'compact' => ['BE0123456749', 'BE0123456749'];
        yield 'printed' => ['BE 0123.456.749', 'BE0123456749'];
        yield 'lower case' => ['be0123456749', 'BE0123456749'];
        yield 'older nine digits' => ['BE123456749', 'BE0123456749'];
        yield 'without BE' => ['0123456749', null];
        yield 'wrong check digits' => ['BE0123456748', null];
        yield 'another country' => ['NL0123456749', null];
    }

    #[DataProvider('vatNumbers')]
    public function testReadsVatNumbers(string $value, ?string $expected): void
    {
        self::assertSame($expected, VatNumber::parse($value) === null ? null : (string) VatNumber::parse($value));
        self::assertSame($expected !== null, VatNumber::isValid($value));
    }

    public function testAVatNumberHoldsItsEnterpriseNumber(): void
    {
        $vat = VatNumber::fromString('BE 0123.456.749');

        self::assertSame('0123456749', $vat->enterpriseNumber->digits);
        self::assertSame('9925:BE0123456749', (string) ParticipantId::fromVatNumber($vat));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function establishmentUnits(): iterable
    {
        yield 'dotted' => ['2.123.456.791', '2123456791'];
        yield 'compact' => ['2123456791', '2123456791'];
        yield 'starting with 8' => ['8000000071', '8000000071'];
        yield 'wrong check digits' => ['2.123.456.790', null];
        yield 'starting with 0: an enterprise number' => ['0123456749', null];
        yield 'starting with 9' => ['9000000092', null];
    }

    #[DataProvider('establishmentUnits')]
    public function testReadsEstablishmentUnitNumbers(string $value, ?string $digits): void
    {
        self::assertSame($digits, EstablishmentUnitNumber::parse($value)?->digits);
        self::assertSame($digits !== null, EstablishmentUnitNumber::isValid($value));
    }

    public function testFormatsAnEstablishmentUnitNumber(): void
    {
        self::assertSame('2.123.456.791', EstablishmentUnitNumber::fromString('2123456791')->formatted());
        self::assertSame('2123456791', (string) EstablishmentUnitNumber::fromString('2.123.456.791'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function participantForms(): iterable
    {
        yield 'enterprise number scheme' => ['0208:0123456749', '0208:0123456749'];
        yield 'full form' => ['iso6523-actorid-upis::0208:0123456749', '0208:0123456749'];
        yield 'VAT scheme' => ['9925:BE0123456749', '9925:BE0123456749'];
        yield 'VAT scheme, lower-case value' => ['9925:be0123456749', '9925:BE0123456749'];
        yield 'VAT scheme, full form' => ['iso6523-actorid-upis::9925:BE0123456749', '9925:BE0123456749'];
        yield 'bare enterprise number' => ['0123.456.749', '0208:0123456749'];
        yield 'bare VAT number' => ['BE 0123.456.749', '9925:BE0123456749'];
        yield 'surrounding whitespace' => [" 0208:0123456749\n", '0208:0123456749'];
    }

    #[DataProvider('participantForms')]
    public function testReadsAParticipantIdFromEveryAcceptedForm(string $value, string $expected): void
    {
        $participant = ParticipantId::fromString($value);

        self::assertSame($expected, (string) $participant);
        self::assertSame('0123456749', $participant->enterpriseNumber->digits);
        self::assertSame('iso6523-actorid-upis::' . $expected, $participant->uri());
        self::assertSame($expected, (string) ParticipantIdentifier::from((string) $participant), 'The library\'s Peppol lookup takes it as it is.');
    }

    /** @return iterable<string, array{string}> */
    public static function notParticipants(): iterable
    {
        yield 'empty' => [''];
        yield 'dotted value in 0208' => ['0208:0123.456.749'];
        yield 'BE in 0208' => ['0208:BE0123456749'];
        yield 'VAT scheme without BE' => ['9925:0123456749'];
        yield 'wrong check digits' => ['0208:0123456748'];
        yield 'another scheme' => ['0088:0123456749'];
        yield 'removed UBL.BE scheme' => ['0193:0123456749'];
        yield 'another identifier scheme' => ['busdox-actorid-upis::0208:0123456749'];
        yield 'scheme only' => ['0208:'];
        yield 'letters' => ['abc'];
    }

    #[DataProvider('notParticipants')]
    public function testRefusesAnythingElseWithALibraryException(string $value): void
    {
        try {
            ParticipantId::fromString($value);
            self::fail('Expected an exception.');
        } catch (EInvoiceException $e) {
            self::assertInstanceOf(InvalidValueException::class, $e);
            self::assertStringContainsString('"' . $value . '"', $e->getMessage());
        }
        if (\str_contains($value, ':')) {
            self::assertNull(ParticipantId::parse($value), 'parse() keeps returning null.');
        }
    }

    public function testConvertsBetweenTheTwoSchemes(): void
    {
        $byNumber = ParticipantId::fromString('0208:0123456749');
        $byVat = $byNumber->forScheme(ParticipantId::SCHEME_VAT);

        self::assertSame('9925:BE0123456749', (string) $byVat);
        self::assertSame('BE0123456749', $byVat->value());
        self::assertSame('0208:0123456749', (string) $byVat->forScheme(ParticipantId::SCHEME_ENTERPRISE_NUMBER));

        $this->expectException(InvalidValueException::class);
        $byNumber->forScheme('0088');
    }

    public function testKeepsALongInvalidValueOutOfTheMessage(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageMatches('/^"x{64}…" is not a Belgian enterprise number/');

        EnterpriseNumber::fromString(\str_repeat('x', 10_000));
    }

    public function testEveryFromStringThrowsALibraryException(): void
    {
        foreach ([
            static fn() => EnterpriseNumber::fromString('0123456748'),
            static fn() => VatNumber::fromString('0123456749'),
            static fn() => EstablishmentUnitNumber::fromString('0123456749'),
        ] as $call) {
            try {
                $call();
                self::fail('Expected an exception.');
            } catch (EInvoiceException $e) {
                self::assertInstanceOf(InvalidValueException::class, $e);
            }
        }
    }
}
