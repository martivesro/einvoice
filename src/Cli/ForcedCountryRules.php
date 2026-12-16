<?php

declare(strict_types=1);

namespace Martive\EInvoice\Cli;

use Martive\EInvoice\Country\CountryProfile;
use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\RuleSet;

/**
 * The country rules of "einvoice validate --country=XX": the rules of that
 * country whatever the seller's country.
 *
 * A document that claims a national specification by its specification
 * identifier (BT-24), such as XRechnung, still gets that specification's
 * rules instead, exactly as without the option: the option chooses a country,
 * it does not change what the document says it is.
 *
 * @internal
 */
final readonly class ForcedCountryRules implements RuleSet
{
    public function __construct(
        private CountryProfiles $profiles,
        private CountryProfile $profile,
    ) {}

    public function id(): string
    {
        return 'country';
    }

    public function validate(Invoice $invoice): iterable
    {
        $specification = $this->profiles->forSpecification($invoice->customizationId);

        return ($specification ?? $this->profile->rules())->validate($invoice);
    }
}
