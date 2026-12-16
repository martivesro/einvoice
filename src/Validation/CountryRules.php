<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\Invoice;

/**
 * Runs the rules of the seller's country, chosen per invoice from the seller
 * country code (BT-40). An invoice from a country without a profile, or
 * without a seller country, gets no country rules: BR-09 already reports
 * the missing country.
 */
final readonly class CountryRules implements RuleSet
{
    public function __construct(
        private CountryProfiles $profiles,
    ) {}

    public function id(): string
    {
        return 'country';
    }

    /**
     * Whether a rule set belongs to a country profile (it implements
     * Country\CountryRuleSet) and so must only run through its profile, not
     * be added to a validator by itself. For integrations that collect rule
     * sets automatically.
     */
    public static function isCountryOnly(RuleSet $ruleSet): bool
    {
        return $ruleSet instanceof CountryRuleSet;
    }

    public function validate(Invoice $invoice): iterable
    {
        $profile = $this->profiles->for($invoice->seller->address?->countryCode);

        return $profile === null ? [] : $profile->rules()->validate($invoice);
    }
}
