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
use Martive\EInvoice\Country\SpecificationProfile;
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

    public function testAProfileFindsTheRulesOfTheSpecificationADocumentClaims(): void
    {
        $profiles = CountryProfiles::builtIn()->with(self::specificationProfile('CZ', 'urn:example:cius:cz'));
        $rules = new CountryRules($profiles);

        self::assertNull($profiles->forSpecification(null));
        self::assertNull($profiles->forSpecification('  '));
        self::assertNull($profiles->forSpecification('urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0'));
        self::assertNotNull($profiles->forSpecification(' urn:example:cius:cz '));

        // The specification decides, whatever the seller's country: a Slovak seller claiming it gets its rules only.
        $claiming = self::invoiceFrom('SK', 'urn:example:cius:cz');
        self::assertTrue($rules->claimsNationalSpecification($claiming));
        self::assertSame(['CZ-CIUS'], self::ruleIds($rules->validate($claiming)));
        // Without the claim the seller's country decides, as before.
        self::assertFalse($rules->claimsNationalSpecification(self::invoiceFrom('CZ')));
        self::assertSame(['CZ-TEST'], self::ruleIds($rules->validate(self::invoiceFrom('CZ'))));
    }

    public function testTheDefaultValidatorLeavesPeppolOutForANationalSpecification(): void
    {
        $profiles = CountryProfiles::builtIn()->with(self::specificationProfile('CZ', 'urn:example:cius:cz'));

        $claiming = Validator::default($profiles)->validate(self::invoiceFrom('CZ', 'urn:example:cius:cz'));
        $peppol = Validator::default($profiles)->validate(self::invoiceFrom('CZ', 'urn:example:other'));

        self::assertContains('CZ-CIUS', $claiming->ruleIds());
        self::assertSame([], \array_values(\array_filter($claiming->ruleIds(), static fn(string $id): bool => \str_starts_with($id, 'PEPPOL-'))));
        self::assertContains('BR-02', $claiming->ruleIds(), 'EN 16931 still applies.');
        self::assertContains('PEPPOL-EN16931-R004', $peppol->ruleIds());
        self::assertContains('CZ-TEST', $peppol->ruleIds());
        self::assertNotContains('CZ-CIUS', $peppol->ruleIds());
        // A PeppolRules without profiles checks every document, as it always did.
        self::assertContains('PEPPOL-EN16931-R004', (new Validator(new PeppolRules()))->validate(self::invoiceFrom('CZ', 'urn:example:cius:cz'))->ruleIds());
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

    private static function specificationProfile(string $code, string $specification): SpecificationProfile
    {
        return new class ($code, $specification) implements SpecificationProfile {
            public function __construct(private string $code, private string $specification) {}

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

            public function specificationRules(string $specificationId): ?RuleSet
            {
                return $specificationId !== $this->specification ? null : new class implements CountryRuleSet {
                    public function id(): string
                    {
                        return 'test-cius';
                    }

                    public function validate(Invoice $invoice): iterable
                    {
                        yield Finding::warning('CZ-CIUS', 'Specification rules ran.');
                    }
                };
            }
        };
    }

    /**
     * @param iterable<Finding> $findings
     *
     * @return list<string>
     */
    private static function ruleIds(iterable $findings): array
    {
        $ids = [];
        foreach ($findings as $finding) {
            $ids[] = $finding->ruleId;
        }

        return $ids;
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

    private static function invoiceFrom(string $country, ?string $specification = null): Invoice
    {
        return new Invoice(
            seller: new Party(address: new Address(countryCode: $country)),
            buyer: new Party(),
            totals: new Totals(),
            customizationId: $specification,
        );
    }
}
