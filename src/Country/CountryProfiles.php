<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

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
        return new self(new SlovakProfile());
    }

    public function with(CountryProfile $profile): self
    {
        return new self(...[...\array_values($this->profiles), $profile]);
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
