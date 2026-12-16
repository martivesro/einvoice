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
 *
 * An invoice whose specification identifier (BT-24) names a national
 * specification of a profile (Country\SpecificationProfile, e.g. XRechnung)
 * gets that specification's rules instead, whatever the seller's country.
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

    /**
     * Whether the invoice claims a national specification of a registered
     * profile (Country\SpecificationProfile) rather than Peppol BIS Billing 3.0.
     */
    public function claimsNationalSpecification(Invoice $invoice): bool
    {
        return $this->profiles->forSpecification($invoice->customizationId) !== null;
    }

    public function validate(Invoice $invoice): iterable
    {
        $specification = $this->profiles->forSpecification($invoice->customizationId);
        if ($specification !== null) {
            return $specification->validate($invoice);
        }
        $profile = $this->profiles->for($invoice->seller->address?->countryCode);

        return $profile === null ? [] : $profile->rules()->validate($invoice);
    }
}
