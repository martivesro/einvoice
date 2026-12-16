<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation;

use Martive\EInvoice\Country\CountryProfiles;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\En16931\CalculationRules;
use Martive\EInvoice\Validation\En16931\CodeListRules;
use Martive\EInvoice\Validation\En16931\CoreRules;
use Martive\EInvoice\Validation\En16931\DecimalRules;
use Martive\EInvoice\Validation\En16931\VatCategoryRules;
use Martive\EInvoice\Validation\Peppol\PeppolRules;

/**
 * Entry point: an invoice in, every broken rule out.
 *
 * This is this library's own implementation of the published rules, not the
 * official Schematron. It checks the semantic model, so rules about the XML
 * syntax itself (element order, empty elements, currencyID attributes) are
 * out of its reach.
 */
final readonly class Validator
{
    /** @var list<RuleSet> */
    private array $ruleSets;

    public function __construct(RuleSet ...$ruleSets)
    {
        $this->ruleSets = \array_values($ruleSets);
    }

    /**
     * EN 16931 core rules, Peppol BIS Billing 3.0 rules, and the rules of the
     * seller's country when a profile for it is registered.
     *
     * A document that claims a national specification of a profile by its
     * specification identifier (BT-24), such as XRechnung, gets the EN 16931
     * rules and that specification's rules instead of the Peppol ones (see
     * Country\SpecificationProfile).
     */
    public static function default(?CountryProfiles $profiles = null): self
    {
        $profiles ??= CountryProfiles::builtIn();

        return new self(
            ...self::en16931()->ruleSets,
            ...[new PeppolRules($profiles), new CountryRules($profiles)],
        );
    }

    /** The EN 16931 rules only, for documents exchanged outside Peppol. */
    public static function en16931(): self
    {
        return new self(
            new CoreRules(),
            new CalculationRules(),
            new VatCategoryRules(),
            new CodeListRules(),
            new DecimalRules(),
        );
    }

    /** A new validator that also runs the given rule sets, e.g. Extra\SanityRules. */
    public function with(RuleSet ...$ruleSets): self
    {
        return new self(...$this->ruleSets, ...\array_values($ruleSets));
    }

    /** @return list<RuleSet> */
    public function ruleSets(): array
    {
        return $this->ruleSets;
    }

    public function validate(Invoice $invoice): ValidationReport
    {
        $findings = [];
        foreach ($this->ruleSets as $ruleSet) {
            foreach ($ruleSet->validate($invoice) as $finding) {
                $findings[] = $finding;
            }
        }

        return new ValidationReport($findings);
    }
}
