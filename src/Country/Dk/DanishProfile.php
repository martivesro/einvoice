<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Validation\RuleSet;

/**
 * Denmark: the Danish national rules of Peppol BIS Billing 3.0 (DK-R-*), for
 * invoices whose seller is in Denmark. OIOUBL is not covered; see
 * docs/countries/dk.md.
 */
final readonly class DanishProfile implements CountryProfile
{
    public function countryCode(): string
    {
        return 'DK';
    }

    public function rules(): RuleSet
    {
        return new DanishRules();
    }
}
