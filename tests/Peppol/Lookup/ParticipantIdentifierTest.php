<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup;

use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\ParticipantIdentifier;
use Martive\EInvoice\Peppol\Lookup\ParticipantSchemes;
use Martive\EInvoice\Peppol\Lookup\ParticipantSchemeState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParticipantIdentifierTest extends TestCase
{
    /** @return iterable<string, array{string|ParticipantId, string}> */
    public static function readable(): iterable
    {
        yield 'scheme code and value' => ['0245:2020123456', '0245:2020123456'];
        yield 'with the meta scheme' => ['iso6523-actorid-upis::0245:2020123456', '0245:2020123456'];
        yield 'surrounding whitespace' => ["  0088:7300010000001\n", '0088:7300010000001'];
        yield 'case kept as given' => ['9915:TestCase', '9915:TestCase'];
        yield 'all allowed characters' => ['0088:A-z.0_9~', '0088:A-z.0_9~'];
        yield 'Slovak ParticipantId' => [ParticipantId::fromString('2020123456'), '0245:2020123456'];
    }

    #[DataProvider('readable')]
    public function testReadsTheForms(string|ParticipantId $input, string $expected): void
    {
        self::assertSame($expected, (string) ParticipantIdentifier::from($input));
    }

    /** @return iterable<string, array{string}> */
    public static function unreadable(): iterable
    {
        yield 'no scheme code' => ['2020123456'];
        yield 'scheme code not four digits' => ['245:2020123456'];
        yield 'unknown scheme code' => ['0001:2020123456'];
        yield 'removed scheme code' => ['0037:003712345678'];
        yield 'empty value' => ['0245:'];
        yield 'space in the value' => ['0088:73000 10000001'];
        yield 'colon in the value' => ['0088:7300:01'];
        yield 'non-ASCII value' => ['0245:20201234ä'];
        yield 'value longer than 130 characters' => ['0088:' . \str_repeat('a', 131)];
        yield 'meta scheme in the wrong case' => ['ISO6523-ACTORID-UPIS::0245:2020123456'];
        yield 'another meta scheme' => ['busdox-actorid-upis::0245:2020123456'];
    }

    #[DataProvider('unreadable')]
    public function testRefusesWhatCannotBeAPeppolParticipant(string $input): void
    {
        $this->expectException(InvalidValueException::class);
        ParticipantIdentifier::from($input);
    }

    public function testAcceptsAValueOf130Characters(): void
    {
        self::assertSame(130, \strlen(ParticipantIdentifier::from('0088:' . \str_repeat('a', 130))->value));
    }

    public function testLenientModeAcceptsSchemeCodesTheBundledListDoesNotKnow(): void
    {
        $participant = ParticipantIdentifier::from('0001:abc', lenient: true);

        self::assertSame('0001', $participant->icd);
        self::assertNull($participant->scheme());
    }

    public function testBuildsTheDnsNameOfPolicy7(): void
    {
        // The worked example of the Policy for use of Identifiers 4.4.0, POLICY 7.
        self::assertSame(
            'Y7DZFXAF3D4CJZ4KCGRXTEC6TWVCGA4KY7ZWA5BOIF6MSWD4TDRQ.iso6523-actorid-upis.edelivery.tech.ec.europa.eu',
            ParticipantIdentifier::from('0088:123abc')->dnsName('edelivery.tech.ec.europa.eu.'),
        );
    }

    public function testIgnoresTheCaseOfTheValueInTheDnsNameAndInComparisons(): void
    {
        $lower = ParticipantIdentifier::from('0088:123abc');
        $upper = ParticipantIdentifier::from('0088:123ABC');

        self::assertSame($lower->dnsName('example.org'), $upper->dnsName('example.org'));
        self::assertTrue($lower->equals($upper));
        self::assertFalse($lower->equals(ParticipantIdentifier::from('0192:123abc')));
    }

    public function testWritesTheUriForm(): void
    {
        self::assertSame('iso6523-actorid-upis::0245:2020123456', ParticipantIdentifier::from('0245:2020123456')->uri());
    }

    public function testKnowsTheSlovakSchemes(): void
    {
        $dic = ParticipantSchemes::find('0245');
        $vat = ParticipantSchemes::find('9950');

        self::assertNotNull($dic);
        self::assertSame('SK:DIC', $dic->schemeId);
        self::assertSame('SK', $dic->country);
        self::assertSame(ParticipantSchemeState::Active, $dic->state);
        self::assertNotNull($vat);
        self::assertSame('SK:VAT', $vat->schemeId);
    }

    public function testCarriesTheWholeCodeList(): void
    {
        $all = ParticipantSchemes::all();

        self::assertCount(106, $all);
        self::assertSame('9915', ParticipantSchemes::find('9915')?->icd);
        self::assertSame(ParticipantSchemeState::Removed, ParticipantSchemes::find('0037')?->state);
    }
}
