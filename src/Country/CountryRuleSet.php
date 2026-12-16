<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country;

use Martive\EInvoice\Validation\RuleSet;

/**
 * Marks a rule set that belongs to a country profile: its rules apply only to
 * invoices from that country, and the profile runs them (through
 * Validation\CountryRules) when the seller's country matches.
 *
 * Such a rule set must not be added to a validator on its own, or it would
 * run for every invoice. Integrations that collect every RuleSet class
 * automatically (a framework's autoconfiguration, for example) skip the ones
 * for which Validation\CountryRules::isCountryOnly() is true.
 *
 * It adds no method: a country's rules implement this instead of RuleSet.
 */
interface CountryRuleSet extends RuleSet {}
