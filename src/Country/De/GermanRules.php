<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\Support\Countries;

/**
 * The German national rules of Peppol BIS Billing 3.0, DE-R-001 to DE-R-031
 * and DE-R-T02 (release 3.1.0, November 2026).
 *
 * They apply only when both the seller's and the buyer's postal address
 * (BT-40, BT-55) are in Germany, as the official rules decide it; the
 * profile runs them for every German seller and they check the buyer
 * themselves. Each one restates the XRechnung rule of the same number
 * (BR-DE-1 … BR-DE-31, BR-TMP-2), so the checks are shared with
 * XRechnungRules; see GermanChecks.
 */
final readonly class GermanRules implements CountryRuleSet
{
    /** Check => rule ID. */
    private const IDS = [
        'payment-instructions' => 'DE-R-001',
        'seller-contact' => 'DE-R-002',
        'seller-city' => 'DE-R-003',
        'seller-postcode' => 'DE-R-004',
        'contact-name' => 'DE-R-005',
        'contact-phone' => 'DE-R-006',
        'contact-email' => 'DE-R-007',
        'buyer-city' => 'DE-R-008',
        'buyer-postcode' => 'DE-R-009',
        'delivery-city' => 'DE-R-010',
        'delivery-postcode' => 'DE-R-011',
        'vat-rate' => 'DE-R-014',
        'buyer-reference' => 'DE-R-015',
        'seller-tax-id' => 'DE-R-016',
        'type-code' => 'DE-R-017',
        'skonto' => 'DE-R-018',
        'iban' => 'DE-R-019',
        'debited-iban' => 'DE-R-020',
        'attachment-filenames' => 'DE-R-022',
        'credit-transfer' => 'DE-R-023-1',
        'credit-transfer-only' => 'DE-R-023-2',
        'card' => 'DE-R-024-1',
        'card-only' => 'DE-R-024-2',
        'direct-debit' => 'DE-R-025-1',
        'direct-debit-only' => 'DE-R-025-2',
        'corrected-invoice' => 'DE-R-026',
        'phone-format' => 'DE-R-027',
        'email-format' => 'DE-R-028',
        'creditor-id' => 'DE-R-030',
        'debited-account' => 'DE-R-031',
        'external-url' => 'DE-R-T02',
    ];

    public function id(): string
    {
        return 'de';
    }

    public function validate(Invoice $invoice): iterable
    {
        if (Countries::postalCountry($invoice->seller) !== 'DE' || Countries::postalCountry($invoice->buyer) !== 'DE') {
            return [];
        }

        return (new GermanChecks(self::IDS))->validate($invoice);
    }
}
