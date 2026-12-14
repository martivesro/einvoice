<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Validation\RuleSet;

/** Slovakia: eFaktúra over Peppol, mandatory between Slovak VAT payers from 1 January 2027. */
final readonly class SlovakProfile implements CountryProfile
{
    public function countryCode(): string
    {
        return 'SK';
    }

    public function rules(): RuleSet
    {
        return new SlovakRules();
    }
}
