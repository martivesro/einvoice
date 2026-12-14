<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\Sk;

use Martive\EInvoice\Country\Sk\Dic;
use Martive\EInvoice\Country\Sk\IcDph;
use Martive\EInvoice\Country\Sk\Ico;
use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\TaxIds;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Reader\InvoiceReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function icos(): iterable
    {
        yield 'valid' => ['12345679', true];
        yield 'valid with spaces' => ['36 000 124', true];
        yield 'wrong check digit' => ['12345678', false];
        yield 'too long' => ['123456790', false];
        yield 'letters' => ['1234567A', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('icos')]
    public function testValidatesIco(string $value, bool $valid): void
    {
        self::assertSame($valid, Ico::isValid($value));
    }

    public function testPadsShortIco(): void
    {
        self::assertSame('00123456', Ico::normalize('123456'));
    }

    public function testValidatesIcDphAndDic(): void
    {
        self::assertTrue(IcDph::isValid('SK2021234567'));
        self::assertTrue(IcDph::isValid('sk 2021234567'));
        self::assertFalse(IcDph::isValid('SK2021234568'));
        self::assertFalse(IcDph::isValid('2021234567'));
        self::assertFalse(IcDph::isValid('CZ2021234567'));
        self::assertSame('2021234567', IcDph::toDic('SK2021234567'));

        self::assertTrue(Dic::isValid('2021234567'));
        self::assertFalse(Dic::isValid('202123456'));
        self::assertFalse(Dic::isValid('SK2021234567'));
    }

    public function testBuildsAndParsesParticipantIds(): void
    {
        self::assertSame('0245:2021234567', (string) ParticipantId::fromDic('2021234567'));
        self::assertSame('2021234567', ParticipantId::parse('0245:2021234567')?->dic);
        self::assertSame('2021234567', ParticipantId::parse('iso6523-actorid-upis::0245:2021234567')?->dic);
        self::assertNull(ParticipantId::parse('9950:SK2021234567'), 'IČ DPH is not a Slovak routing address.');
        self::assertNull(ParticipantId::parse('0245:123'));
        self::assertNull(ParticipantId::fromDic('abc'));
    }

    public function testFindsAllThreeIdentifiersOnAPeppolParty(): void
    {
        $invoice = (new InvoiceReader())->read(
            (string) \file_get_contents(__DIR__ . '/../../fixtures/sk-invoice.xml'),
        )->invoice;

        $seller = TaxIds::fromParty($invoice->seller);
        self::assertSame('12345679', $seller->ico);
        self::assertSame('2021234567', $seller->dic);
        self::assertSame('SK2021234567', $seller->icDph);

        $buyer = TaxIds::fromParty($invoice->buyer);
        self::assertSame('36000124', $buyer->ico);
        self::assertFalse($seller->matches($buyer));
        self::assertTrue($buyer->matches(new TaxIds(dic: '2029876541')));
    }

    public function testDerivesDicWhereTheDocumentDoesNotStateIt(): void
    {
        $fromVat = TaxIds::fromParty(new Party(vatId: 'SK2021234567'));
        self::assertSame('2021234567', $fromVat->dic);
        self::assertNull($fromVat->ico);

        $nonVatPayer = TaxIds::fromParty(new Party(
            legalId: new Identifier('12345679'),
            taxRegistrationId: '2021234567',
        ));
        self::assertSame('12345679', $nonVatPayer->ico);
        self::assertSame('2021234567', $nonVatPayer->dic);
        self::assertNull($nonVatPayer->icDph);
    }

    public function testAForeignPartyHasNoSlovakIdentifiers(): void
    {
        $ids = TaxIds::fromParty(new Party(
            endpoint: new Identifier('DE123456789', '9930'),
            legalId: new Identifier('HRB 12345', '0204'),
            vatId: 'DE123456789',
        ));

        self::assertTrue($ids->isEmpty());
        self::assertFalse($ids->matches(new TaxIds()));
    }
}
