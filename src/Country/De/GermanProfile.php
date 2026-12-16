<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Country\SpecificationProfile;
use Martive\EInvoice\Validation\RuleSet;

/**
 * Germany: two layers of national rules.
 *
 * - rules(): the German national rules of Peppol BIS Billing 3.0 (DE-R-001
 *   to DE-R-031), for Peppol documents from a German seller; they fire only
 *   when the buyer's postal address is German too.
 * - specificationRules(): the XRechnung rules (BR-DE-*, BR-TMP-*, BR-DEX-*,
 *   BR-DE-CVD-*), for every document whose specification identifier (BT-24)
 *   names XRechnung, whoever the seller is. Such a document is not a Peppol
 *   BIS Billing 3.0 document: the validator runs the EN 16931 rules and
 *   these, as KoSIT's validator does.
 */
final readonly class GermanProfile implements SpecificationProfile
{
    public function countryCode(): string
    {
        return 'DE';
    }

    public function rules(): RuleSet
    {
        return new GermanRules();
    }

    public function specificationRules(string $specificationId): ?RuleSet
    {
        return XRechnung::claims($specificationId) ? new XRechnungRules() : null;
    }
}
