<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

use Martive\EInvoice\Validation\RuleSet;

/**
 * What one country adds on top of EN 16931 and Peppol BIS Billing 3.0.
 *
 * A profile is chosen by the seller's country (BT-40), because national
 * rules bind the party that issues the invoice.
 */
interface CountryProfile
{
    /** ISO 3166-1 alpha-2, upper case, e.g. "SK". */
    public function countryCode(): string;

    /** The country's own validation rules; implement Country\CountryRuleSet so integrations know they belong to this profile. */
    public function rules(): RuleSet;
}
