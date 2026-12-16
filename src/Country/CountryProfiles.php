<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

use Martive\EInvoice\Country\Be\BelgianProfile;
use Martive\EInvoice\Country\Dk\DanishProfile;
use Martive\EInvoice\Country\Sk\SlovakProfile;

/**
 * The registry of country profiles, keyed by country code.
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
        return new self(new SlovakProfile(), new BelgianProfile(), new DanishProfile());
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

    /** @return list<string> */
    public function countryCodes(): array
    {
        return \array_keys($this->profiles);
    }
}
