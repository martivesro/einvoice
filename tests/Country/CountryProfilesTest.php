<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Country;

use Martive\EInvoice\Country\Be\BelgianRules;
use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Country\Dk\DanishRules;
use Martive\EInvoice\Country\Sk\SlovakProfile;
use Martive\EInvoice\Country\Sk\SlovakRules;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\Totals;
use Martive\EInvoice\Validation\CountryRules;
use Martive\EInvoice\Validation\En16931\CoreRules;
use Martive\EInvoice\Validation\Extra\SanityRules;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Peppol\PeppolRules;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CountryProfilesTest extends TestCase
{
    public function testAddsSeveralProfilesAtOnce(): void
    {
        $czech = self::profile('CZ');
        $austrian = self::profile('at');

        $profiles = CountryProfiles::builtIn()->withAll([$czech, $austrian]);

        self::assertSame([...CountryProfiles::builtIn()->countryCodes(), 'CZ', 'AT'], $profiles->countryCodes());
        self::assertSame($czech, $profiles->for('CZ'));
        self::assertSame($austrian, $profiles->for('AT'));
        self::assertInstanceOf(SlovakProfile::class, $profiles->for('SK'));
    }

    public function testALaterProfileForTheSameCountryWinsAsWithRepeatedWith(): void
    {
        $first = self::profile('CZ');
        $second = self::profile('cz');
        $slovak = self::profile('SK');

        $all = CountryProfiles::builtIn()->withAll([$first, $slovak, $second]);
        $chained = CountryProfiles::builtIn()->with($first)->with($slovak)->with($second);

        self::assertSame($second, $all->for('CZ'));
        self::assertSame($slovak, $all->for('SK'), 'A built-in profile is replaced too.');
        self::assertSame($chained->countryCodes(), $all->countryCodes());
        self::assertSame($chained->for('CZ'), $all->for('CZ'));
        self::assertSame($chained->for('SK'), $all->for('SK'));
    }

    public function testTakesAnyIterableAndLeavesTheOriginalUnchanged(): void
    {
        $original = CountryProfiles::builtIn();
        $generator = (static function (): \Generator {
            yield 'first' => self::profile('CZ');
            yield 'second' => self::profile('HU');
        })();

        $profiles = $original->withAll($generator);

        self::assertSame([...$original->countryCodes(), 'CZ', 'HU'], $profiles->countryCodes());
        self::assertContains('SK', $original->countryCodes());
        self::assertNotContains('CZ', $original->countryCodes());
        self::assertSame($original->countryCodes(), $original->withAll([])->countryCodes());
    }

    public function testAProfileAddedWithAllRunsForItsCountry(): void
    {
        $profiles = CountryProfiles::builtIn()->withAll([self::profile('CZ')]);
        $rules = new CountryRules($profiles);

        self::assertSame(['CZ-TEST'], \array_map(
            static fn(Finding $finding): string => $finding->ruleId,
            \iterator_to_array($rules->validate(self::invoiceFrom('CZ')), false),
        ));
        self::assertSame([], \iterator_to_array($rules->validate(self::invoiceFrom('AT')), false));
    }

    /** @return iterable<string, array{RuleSet, bool}> */
    public static function ruleSets(): iterable
    {
        yield 'the Slovak rules' => [new SlovakRules(), true];
        yield 'the Belgian rules' => [new BelgianRules(), true];
        yield 'the Danish rules' => [new DanishRules(), true];
        yield 'a contributed country rule set' => [self::countryRules(), true];
        yield 'EN 16931 core rules' => [new CoreRules(), false];
        yield 'Peppol rules' => [new PeppolRules(), false];
        yield 'opt-in sanity rules' => [new SanityRules(), false];
        yield 'the rule set that runs the profiles' => [new CountryRules(CountryProfiles::builtIn()), false];
        yield 'a plain custom rule set' => [self::plainRules(), false];
    }

    #[DataProvider('ruleSets')]
    public function testTellsTheRuleSetsThatBelongToACountryProfile(RuleSet $ruleSet, bool $countryOnly): void
    {
        self::assertSame($countryOnly, CountryRules::isCountryOnly($ruleSet));
    }

    /** Every profile the library ships marks its rules, so integrations can rely on the marker. */
    public function testEveryBuiltInProfileMarksItsRulesAsCountryOnly(): void
    {
        $profiles = CountryProfiles::builtIn();
        foreach ($profiles->countryCodes() as $code) {
            $profile = $profiles->for($code);
            self::assertNotNull($profile);
            self::assertTrue(CountryRules::isCountryOnly($profile->rules()), $code);
        }
    }

    /** None of the rule sets a validator runs by itself is marked. */
    public function testNoRuleSetOfTheDefaultValidatorIsCountryOnly(): void
    {
        foreach (Validator::default()->ruleSets() as $ruleSet) {
            self::assertFalse(CountryRules::isCountryOnly($ruleSet), $ruleSet->id());
        }
    }

    private static function profile(string $code): CountryProfile
    {
        return new class ($code) implements CountryProfile {
            public function __construct(private string $code) {}

            public function countryCode(): string
            {
                return $this->code;
            }

            public function rules(): RuleSet
            {
                return new class implements CountryRuleSet {
                    public function id(): string
                    {
                        return 'test';
                    }

                    public function validate(Invoice $invoice): iterable
                    {
                        yield Finding::warning('CZ-TEST', 'Country rules ran.');
                    }
                };
            }
        };
    }

    private static function countryRules(): CountryRuleSet
    {
        return new class implements CountryRuleSet {
            public function id(): string
            {
                return 'xx';
            }

            public function validate(Invoice $invoice): iterable
            {
                return [];
            }
        };
    }

    private static function plainRules(): RuleSet
    {
        return new class implements RuleSet {
            public function id(): string
            {
                return 'custom';
            }

            public function validate(Invoice $invoice): iterable
            {
                return [];
            }
        };
    }

    private static function invoiceFrom(string $country): Invoice
    {
        return new Invoice(
            seller: new Party(address: new Address(countryCode: $country)),
            buyer: new Party(),
            totals: new Totals(),
        );
    }
}
