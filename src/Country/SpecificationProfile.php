<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

use Martive\EInvoice\Validation\RuleSet;

/**
 * A country profile that also owns national specifications: CIUS or
 * extensions of EN 16931 that a document claims by its specification
 * identifier (BT-24), such as the German XRechnung.
 *
 * Validation\CountryRules chooses rules in two ways:
 *
 * - a document whose specification identifier names a national
 *   specification gets that specification's rules, whatever the seller's
 *   country; the Peppol BIS Billing 3.0 rules and the national rules of the
 *   seller's country (rules()) are not run on it, because it does not claim
 *   to be a Peppol BIS Billing 3.0 document (Validator::default() leaves
 *   PeppolRules out for it as well);
 * - any other document gets the rules() of the profile of the seller's
 *   country (BT-40), as before.
 *
 * A profile that owns no specification implements CountryProfile only.
 */
interface SpecificationProfile extends CountryProfile
{
    /**
     * The rules of the national specification the identifier names, or null
     * when it names none of this profile's. The identifier is passed as the
     * document has it, trimmed. Implement Country\CountryRuleSet, like rules().
     */
    public function specificationRules(string $specificationId): ?RuleSet;
}
