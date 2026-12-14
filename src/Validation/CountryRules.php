<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

use Martive\EInvoice\Country\CountryProfiles;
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

    public function validate(Invoice $invoice): iterable
    {
        $profile = $this->profiles->for($invoice->seller->address?->countryCode);

        return $profile === null ? [] : $profile->rules()->validate($invoice);
    }
}
