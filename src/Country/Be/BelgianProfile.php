<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Validation\RuleSet;

/** Belgium: structured B2B e-invoicing over Peppol (Peppol BIS Billing 3.0), mandatory since 1 January 2026. */
final readonly class BelgianProfile implements CountryProfile
{
    public function countryCode(): string
    {
        return 'BE';
    }

    public function rules(): RuleSet
    {
        return new BelgianRules();
    }
}
