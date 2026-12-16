<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

use Martive\EInvoice\Country\Be\BelgianProfile;
use Martive\EInvoice\Country\Dk\DanishProfile;
use Martive\EInvoice\Country\De\GermanProfile;
use Martive\EInvoice\Country\Sk\SlovakProfile;
use Martive\EInvoice\Validation\RuleSet;

/**
 * The registry of country profiles, keyed by country code. Profiles that own
 * national specifications (SpecificationProfile) are also found by the
 * specification identifier a document claims (forSpecification()).
 *
 * Immutable: with() returns a new registry, so a validator built from one
 * cannot change behaviour behind its user's back. A profile registered for a
 * country that already has one replaces it, which is how a user overrides
 * a built-in profile.
 */
final readonly class CountryProfiles
{
    /** @var array<string, CountryProfile> */
    private array $profiles;

    public function __construct(CountryProfile ...$profiles)
    {
        $byCode = [];
        foreach ($profiles as $profile) {
            $byCode[\strtoupper($profile->countryCode())] = $profile;
        }
        $this->profiles = $byCode;
    }

    /** Every profile this library ships. */
    public static function builtIn(): self
    {
        return new self(new SlovakProfile(), new BelgianProfile(), new DanishProfile(), new GermanProfile());
    }

    public function with(CountryProfile $profile): self
    {
        return $this->withAll([$profile]);
    }

    /**
     * Several profiles at once, in order, as if with() were called for each:
     * a later profile replaces an earlier or registered one for the same country.
     *
     * @param iterable<CountryProfile> $profiles
     */
    public function withAll(iterable $profiles): self
    {
        $all = \array_values($this->profiles);
        foreach ($profiles as $profile) {
            $all[] = $profile;
        }

        return new self(...$all);
    }

    public function for(?string $countryCode): ?CountryProfile
    {
        return $countryCode === null ? null : $this->profiles[\strtoupper(\trim($countryCode))] ?? null;
    }

    /**
     * The rules of the national specification a specification identifier
     * (BT-24) names, from the first profile that owns it
     * (Country\SpecificationProfile), or null when no profile does.
     */
    public function forSpecification(?string $specificationId): ?RuleSet
    {
        $specificationId = $specificationId === null ? '' : \trim($specificationId);
        if ($specificationId === '') {
            return null;
        }
        foreach ($this->profiles as $profile) {
            $rules = $profile instanceof SpecificationProfile ? $profile->specificationRules($specificationId) : null;
            if ($rules !== null) {
                return $rules;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function countryCodes(): array
    {
        return \array_keys($this->profiles);
    }
}
