<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country\De;

use Martive\EInvoice\Country\De\GermanParty;
use Martive\EInvoice\Country\De\LeitwegId;
use Martive\EInvoice\Country\De\ParticipantId;
use Martive\EInvoice\Country\De\Steuernummer;
use Martive\EInvoice\Country\De\UstIdNr;
use Martive\EInvoice\Country\De\XRechnung;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Contact;
use Martive\EInvoice\Model\Identifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> input => normalised value, or null when invalid */
    public static function vatIds(): iterable
    {
        // Published VAT numbers of large German companies (VIES-valid), and made-up ones with a valid check digit.
        yield 'valid' => ['DE136695976', 'DE136695976'];
        yield 'valid, spaces' => ['DE 811 569 869', 'DE811569869'];
        yield 'valid, lower case and dots' => ['de.143.454.214', 'DE143454214'];
        yield 'made up, valid' => ['DE987654328', 'DE987654328'];
        yield 'wrong check digit' => ['DE123456789', null];
        yield 'first digit zero' => ['DE012345678', null];
        yield 'all zeros' => ['DE000000000', null];
        yield 'eight digits' => ['DE13669597', null];
        yield 'another country' => ['AT136695976', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('vatIds')]
    public function testUstIdNr(string $input, ?string $expected): void
    {
        self::assertSame($expected, UstIdNr::parse($input)?->value);
        self::assertSame($expected !== null, UstIdNr::isValid($input));
        if ($expected === null) {
            $this->expectException(InvalidValueException::class);
        }
        self::assertSame($expected, (string) UstIdNr::fromString($input));
        self::assertSame(\substr($expected, 2), UstIdNr::fromString($input)->digits());
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function leitwegIds(): iterable
    {
        // From the Leitweg-ID format specification 2.0.2 and KoSIT test data, and made-up ones with valid check digits.
        yield 'federal test ID' => ['991-33333TEST-33', '991-33333TEST-33'];
        yield 'coarse and fine' => ['04011000-1234512345-06', '04011000-1234512345-06'];
        yield 'coarse only' => ['991-99999-78', '991-99999-78'];
        yield 'lower case fine part' => ['991-33333test-33', '991-33333TEST-33'];
        yield 'two-digit coarse only' => ['05315-BEISPIEL1-10', '05315-BEISPIEL1-10'];
        yield 'wrong check digits' => ['991-99999-79', null];
        yield 'one-digit coarse address' => ['9-99999-78', null];
        yield 'no check digits' => ['991-99999', null];
        yield 'special character' => ['991-999_99-78', null];
        yield 'fine part too long' => ['991-' . \str_repeat('A', 31) . '-00', null];
    }

    #[DataProvider('leitwegIds')]
    public function testLeitwegId(string $input, ?string $expected): void
    {
        self::assertSame($expected, LeitwegId::parse($input)?->value);
        self::assertSame($expected !== null, LeitwegId::isValid($input));
        if ($expected === null) {
            $this->expectException(InvalidValueException::class);
        }
        self::assertSame($expected, (string) LeitwegId::fromString($input));
    }

    public function testLeitwegIdParts(): void
    {
        $id = LeitwegId::fromString('04011000-1234512345-06');

        self::assertSame('04011000', $id->coarse);
        self::assertSame('1234512345', $id->fine);
        self::assertSame('06', $id->checkDigits);
        self::assertSame('99999', LeitwegId::fromString('991-99999-78')->fine);
        self::assertSame('991-99999-78', LeitwegId::withCheckDigits('991', '99999')?->value);
        self::assertSame('16077000-FAKTUR-61', LeitwegId::withCheckDigits('16077000', 'faktur')?->value);
        self::assertNull(LeitwegId::withCheckDigits('9', 'X'));
    }

    /** @return iterable<string, array{string, ?string}> input => state, or null */
    public static function taxNumbers(): iterable
    {
        // The test tax offices of the ELSTER interface description (status 16 November 2026).
        yield 'Baden-Württemberg' => ['2866081508156', 'BW'];
        yield 'Bayern' => ['9198081508152', 'BY'];
        yield 'Berlin' => ['1197081508154', 'BE'];
        yield 'Hamburg' => ['2293081508150', 'HH'];
        yield 'Nordrhein-Westfalen' => ['5400081508159', 'NW'];
        yield 'Thüringen, with spaces' => ['4198 0815 08152', 'TH'];
        yield 'fifth digit not zero' => ['2893181508150', null];
        yield 'district 000' => ['2293000008150', null];
        yield 'Bavarian district below 100' => ['9198005008152', null];
        yield 'NRW distinguishing number and check digit 0009' => ['5400081500009', null];
        yield 'unknown state' => ['3398081508152', null];
        yield 'printed form' => ['22/815/08150', null];
    }

    #[DataProvider('taxNumbers')]
    public function testSteuernummer(string $input, ?string $state): void
    {
        self::assertSame($state, Steuernummer::parse($input)?->state);
        self::assertSame($state !== null, Steuernummer::isValid($input));
        if ($state === null) {
            $this->expectException(InvalidValueException::class);
        }
        self::assertSame(\str_replace(' ', '', $input), (string) Steuernummer::fromString($input));
    }

    public function testRecognisesTheShapesTaxOfficesPrint(): void
    {
        foreach (['93/815/08150', '198/815/08152', '66815/08156', '053 815 08158', '400/8150/8159'] as $printed) {
            self::assertTrue(Steuernummer::isPrintedForm($printed), $printed);
        }
        self::assertFalse(Steuernummer::isPrintedForm('2293081508150'));
        self::assertFalse(Steuernummer::isPrintedForm('DE136695976'));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function participants(): iterable
    {
        yield 'Leitweg-ID' => ['0204:991-33333TEST-33', '0204:991-33333TEST-33'];
        yield 'Leitweg-ID, full form' => ['iso6523-actorid-upis::0204:991-99999-78', '0204:991-99999-78'];
        yield 'USt-IdNr.' => ['9930:de136695976', '9930:DE136695976'];
        yield 'GEBA' => ['0246:DE136695976', '0246:DE136695976'];
        yield 'GEBA with distinguishing number and suffix' => ['0246:DE136695976-00001.rechnung', '0246:DE136695976-00001.RECHNUNG'];
        yield 'GEBA with a wrong check digit' => ['0246:DE136695975', null];
        yield 'Leitweg-ID with wrong check digits' => ['0204:991-99999-79', null];
        yield 'another scheme' => ['0088:4000001000005', null];
        yield 'no scheme' => ['DE136695976', null];
    }

    #[DataProvider('participants')]
    public function testParticipantId(string $input, ?string $expected): void
    {
        $parsed = ParticipantId::parse($input);
        self::assertSame($expected, $parsed === null ? null : (string) $parsed);
        if ($expected === null) {
            $this->expectException(InvalidValueException::class);
        }
        $id = ParticipantId::fromString($input);
        self::assertEquals(new Identifier($id->value, $id->scheme), $id->toIdentifier());
    }

    public function testParticipantIdsFromTheNationalIdentifiers(): void
    {
        self::assertSame('0204:991-99999-78', (string) ParticipantId::fromLeitwegId('991-99999-78'));
        self::assertSame('9930:DE987654328', (string) ParticipantId::fromUstIdNr(UstIdNr::fromString('DE 987 654 328')));
        self::assertNull(ParticipantId::fromLeitwegId('991-99999-79'));
        self::assertNull(ParticipantId::fromUstIdNr('DE123456789'));
    }

    public function testGermanParties(): void
    {
        $address = new Address('Musterstraße 12', city: 'Musterstadt', postalCode: '12345', countryCode: 'DE');
        $contact = new Contact('Erika Beispiel', '+49 30 1234567', 'erika@beispiel.example');

        $seller = GermanParty::seller('Beispiel GmbH', $address, $contact, vatId: 'de 987 654 328');
        self::assertSame('DE987654328', $seller->vatId);
        self::assertEquals(new Identifier('DE987654328', '9930'), $seller->endpoint);
        self::assertSame($contact, $seller->contact);

        $small = GermanParty::seller('Beispiel e.K.', $address, $contact, taxNumber: ' 21/815/08150 ');
        self::assertNull($small->vatId);
        self::assertSame('21/815/08150', $small->taxRegistrationId);
        self::assertEquals(new Identifier('erika@beispiel.example', 'EM'), $small->endpoint, 'Without a VAT identifier the email is the address.');

        $buyer = GermanParty::publicBuyer('Beispielbehörde', '991-33333test-33', $address);
        self::assertEquals(new Identifier('991-33333TEST-33', '0204'), $buyer->endpoint);
        self::assertSame('Beispielbehörde', $buyer->name);

        self::assertEquals(new Identifier('DE112233446', '9930'), GermanParty::buyer('Kunde AG', $address, vatId: 'DE112233446')->endpoint);
        self::assertNull(GermanParty::buyer('Kunde AG', $address)->endpoint);
    }

    public function testXRechnungIdentifiers(): void
    {
        self::assertTrue(XRechnung::claims(XRechnung::CIUS_3_0));
        self::assertTrue(XRechnung::claims(XRechnung::EXTENSION_3_0));
        self::assertTrue(XRechnung::claims(' ' . XRechnung::PREFIX . '2.3 '));
        self::assertFalse(XRechnung::claims('urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0'));
        self::assertFalse(XRechnung::claims(null));
        self::assertTrue(XRechnung::isExtension(XRechnung::EXTENSION_3_0));
        self::assertFalse(XRechnung::isExtension(XRechnung::CIUS_3_0));
        self::assertTrue(XRechnung::isCvd(XRechnung::CVD_3_0));
        self::assertFalse(XRechnung::isCvd(XRechnung::EXTENSION_3_0));
    }
}
