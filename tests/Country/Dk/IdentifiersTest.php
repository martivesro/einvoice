<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Dk;

use Martive\EInvoice\Country\Dk\Cvr;
use Martive\EInvoice\Country\Dk\DanishParty;
use Martive\EInvoice\Country\Dk\Gln;
use Martive\EInvoice\Country\Dk\ParticipantId;
use Martive\EInvoice\Country\Dk\PNumber;
use Martive\EInvoice\Country\Dk\SeNumber;
use Martive\EInvoice\Country\Dk\Unspsc;
use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, bool}> value, normalised, modulus 11 */
    public static function cvrs(): iterable
    {
        yield 'valid' => ['12345674', '12345674', true];
        yield 'with DK and spaces' => ['dk 12 34 56 74', '12345674', true];
        yield 'with a dash' => ['DK-12345674', '12345674', true];
        yield 'wrong check digit, right format' => ['12345678', '12345678', false];
        yield 'leading zero' => ['02345674', null, false];
        yield 'seven digits' => ['1234567', null, false];
        yield 'nine digits' => ['123456740', null, false];
        yield 'letters' => ['1234567A', null, false];
        yield 'other country prefix' => ['SE12345674', null, false];
        yield 'empty' => ['', null, false];
    }

    #[DataProvider('cvrs')]
    public function testReadsCvrNumbers(string $value, ?string $normalized, bool $modulus11): void
    {
        self::assertSame($normalized, Cvr::normalize($value));
        self::assertSame($normalized !== null, Cvr::isValid($value));
        self::assertSame($modulus11, Cvr::hasModulus11CheckDigit($value));
        self::assertSame($normalized === null ? null : 'DK' . $normalized, Cvr::toVatNumber($value));
    }

    public function testReadsSeAndPNumbers(): void
    {
        self::assertSame('DK12345674', SeNumber::toSchemeValue('12 34 56 74'));
        self::assertTrue(SeNumber::isValid('DK12345674'));
        self::assertTrue(SeNumber::hasModulus11CheckDigit('DK12345674'));
        self::assertFalse(SeNumber::hasModulus11CheckDigit('DK12345678'));
        self::assertNull(SeNumber::toSchemeValue('123'));

        self::assertSame('1234567890', PNumber::normalize('1234 567 890'));
        self::assertTrue(PNumber::isValid('1234567890'));
        self::assertFalse(PNumber::isValid('123456789'));
        self::assertFalse(PNumber::isValid('DK1234567890'));
    }

    public function testChecksGlnCheckDigits(): void
    {
        self::assertTrue(Gln::isValid('5790000000005'));
        self::assertTrue(Gln::isValid('579 0000 000 012'));
        self::assertFalse(Gln::isValid('5790000000006'));
        self::assertFalse(Gln::isValid('579000000000'));
        self::assertSame('5790000000006', Gln::normalize('5790000000006'), 'normalize() checks the format only.');
    }

    /** @return iterable<string, array{string, string}> */
    public static function participants(): iterable
    {
        yield 'CVR in scheme 0184' => ['0184:12345674', '0184:12345674'];
        yield 'CVR with DK in scheme 0184' => ['0184:DK12345674', '0184:12345674'];
        yield 'full Peppol form' => ['iso6523-actorid-upis::0184:12345674', '0184:12345674'];
        yield 'GLN' => ['0088:5790000000005', '0088:5790000000005'];
        yield 'SE number' => ['0198:12345674', '0198:DK12345674'];
        yield 'P number' => ['0096:1234567890', '0096:1234567890'];
        yield 'bare CVR' => ['12345674', '0184:12345674'];
        yield 'bare CVR with DK' => ['DK 12345674', '0184:12345674'];
        yield 'bare GLN' => ['5790000000005', '0088:5790000000005'];
        yield 'surrounding whitespace' => [" 0184:12345674\n", '0184:12345674'];
    }

    #[DataProvider('participants')]
    public function testReadsAParticipantIdFromEveryAcceptedForm(string $value, string $expected): void
    {
        self::assertSame($expected, (string) ParticipantId::fromString($value));
    }

    /** @return iterable<string, array{string}> */
    public static function notParticipants(): iterable
    {
        yield 'Slovak DIČ' => ['0245:2021234567'];
        yield 'GLN with a wrong check digit' => ['0088:5790000000006'];
        yield 'CVR too short' => ['0184:1234567'];
        yield 'P number too short' => ['0096:123'];
        yield 'deprecated scheme 9902' => ['9902:12345674'];
        yield 'no value' => ['0184:'];
        yield 'text' => ['not a participant'];
        yield 'a long value' => [\str_repeat('x', 200)];
    }

    #[DataProvider('notParticipants')]
    public function testRefusesWhatIsNoDanishParticipant(string $value): void
    {
        self::assertNull(ParticipantId::parse($value));
        try {
            ParticipantId::fromString($value);
            self::fail('No exception for ' . $value);
        } catch (EInvoiceException $e) {
            self::assertInstanceOf(InvalidValueException::class, $e);
            self::assertLessThan(400, \strlen($e->getMessage()));
        }
    }

    public function testTurnsAParticipantIntoAnElectronicAddress(): void
    {
        $cvr = ParticipantId::fromCvr('DK12345674') ?? throw new \LogicException();
        self::assertEquals(new Identifier('12345674', '0184'), $cvr->toIdentifier());
        self::assertSame('12345674', $cvr->cvr());
        self::assertNull(ParticipantId::fromGln('5790000000005')?->cvr());
        self::assertSame('0198:DK12345674', (string) ParticipantId::fromSeNumber('12345674'));
        self::assertSame('0096:1234567890', (string) ParticipantId::fromPNumber('1234567890'));
        self::assertNull(ParticipantId::fromPNumber('12'));
    }

    public function testBuildsPartiesTheDanishRulesAccept(): void
    {
        $seller = DanishParty::seller('Eksempel Leverandør ApS', 'DK 12345674', vatNumber: 'dk 12345674', address: new Address(countryCode: 'DK'));
        self::assertEquals(new Identifier('12345674', '0184'), $seller->legalId);
        self::assertEquals(new Identifier('12345674', '0184'), $seller->endpoint);
        self::assertSame('DK12345674', $seller->vatId);

        $public = DanishParty::buyer('Eksempel Kommune', '11223346', endpoint: ParticipantId::fromGln('5790000000005'));
        self::assertEquals(new Identifier('5790000000005', '0088'), $public->endpoint);
        self::assertEquals(new Identifier('11223346', '0184'), $public->legalId);
        self::assertNull($public->vatId);

        $private = DanishParty::buyer('Jens Eksempel');
        self::assertNull($private->endpoint);
        self::assertNull($private->legalId);

        $kept = DanishParty::seller('X', 'not a number', vatNumber: 'SE556000000101');
        self::assertSame('not a number', $kept->legalId?->value, 'A wrong number is kept for the validator to report.');
        self::assertSame('SE556000000101', $kept->vatId);
    }

    public function testClassifiesItemsInUnspsc(): void
    {
        self::assertEquals(new Identifier('43211503', 'TST', '26.08.01'), Unspsc::classification('4321 1503'));
        self::assertEquals(new Identifier('43211503', 'TST', '19.05.01'), Unspsc::classification('43211503', '19.05.01'));
        self::assertTrue(Unspsc::isValidCode('43211503'));
        self::assertFalse(Unspsc::isValidCode('4321150'));
    }

    public function testReadsTheIdentifiersOfTheFixture(): void
    {
        $invoice = (new InvoiceReader())->read((string) \file_get_contents(__DIR__ . '/../../fixtures/dk-invoice.xml'))->invoice;

        self::assertSame('12345674', $invoice->seller->legalId?->value);
        self::assertTrue(Cvr::hasModulus11CheckDigit($invoice->seller->legalId->value));
        self::assertSame('0184:12345674', (string) ParticipantId::fromString(($invoice->seller->endpoint->scheme ?? '') . ':' . ($invoice->seller->endpoint->value ?? '')));
        self::assertSame('5790000000012', $invoice->seller->identifierOfScheme(Gln::SCHEME)?->value);
        self::assertTrue(Gln::isValid('5790000000012'));
    }
}
