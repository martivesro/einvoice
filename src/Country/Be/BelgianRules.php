<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\Invoice;

/**
 * The Belgian national rules on top of EN 16931 and Peppol BIS Billing 3.0:
 * none, on purpose.
 *
 * Belgium has no national CIUS and no national rule set in Peppol BIS
 * Billing 3.0 (release 3.1.0 has national rules for DE, DK, GR, IS, IT, NL,
 * NO, SE and SK only). The Belgian Peppol Authority's specific requirements
 * ask for one thing, that Belgian participants are identified by their
 * enterprise number (0208). The official checks of Belgian identifiers are
 * Peppol rules that apply to every invoice, whatever the seller's country,
 * and run in Validation\Peppol\PeppolRules:
 *
 * - PEPPOL-COMMON-R043 (fatal): an identifier in scheme 0208 is a valid
 *   enterprise number;
 * - PEPPOL-COMMON-R062 (warning in release 3.1.0, announced to become fatal
 *   in May 2027): a VAT identifier starting with BE is BE + a valid
 *   enterprise number.
 *
 * The profile exists so that Belgium is a known country (validate
 * --country=BE) and a later official rule has its place. See
 * docs/countries/be.md for the sources.
 */
final readonly class BelgianRules implements CountryRuleSet
{
    public function id(): string
    {
        return 'be';
    }

    public function validate(Invoice $invoice): iterable
    {
        return [];
    }
}
