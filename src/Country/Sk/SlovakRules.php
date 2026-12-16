<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk;

use Martive\EInvoice\Country\CountryRuleSet;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Support\Countries;

/**
 * The Slovak national rules of Peppol BIS Billing 3.0, SK-R-001 to SK-R-007
 * (added in release 3.1.0, November 2026).
 *
 * They are warnings in that release and announced to become fatal in the
 * May 2027 release; the severity here follows the release in force and will
 * change with it.
 *
 * "Domestic" means two different things in these rules, as in the official
 * definitions: SK-R-001 looks at the parties' country as Peppol decides it
 * (VAT identifier prefix first, for the seller then the tax representative's
 * VAT identifier, else the postal address), SK-R-002 to SK-R-007 look at the
 * postal addresses only.
 */
final readonly class SlovakRules implements CountryRuleSet
{
    public function id(): string
    {
        return 'sk';
    }

    public function validate(Invoice $invoice): iterable
    {
        if (
            !$invoice->isCreditNote
            && $invoice->typeCode === '384'
            && $invoice->precedingInvoices === []
            && Countries::supplier($invoice) === 'SK'
            && Countries::customer($invoice) === 'SK'
        ) {
            yield Finding::warning(
                'SK-R-001',
                'A corrected invoice (type code 384) between Slovak parties should reference the invoice it corrects (BG-3).',
                'BG-3',
            );
        }

        if (Countries::postalCountry($invoice->seller) !== 'SK' || Countries::postalCountry($invoice->buyer) !== 'SK') {
            return;
        }
        yield from $this->address($invoice->seller->address, 'seller', [
            ['SK-R-002', 'BT-35', 'street name', 'street'],
            ['SK-R-003', 'BT-37', 'city', 'city'],
            ['SK-R-004', 'BT-38', 'postal code', 'postalCode'],
        ]);
        yield from $this->address($invoice->buyer->address, 'buyer', [
            ['SK-R-005', 'BT-50', 'street name', 'street'],
            ['SK-R-006', 'BT-52', 'city', 'city'],
            ['SK-R-007', 'BT-53', 'postal code', 'postalCode'],
        ]);
    }

    /**
     * @param list<array{string, string, string, 'street'|'city'|'postalCode'}> $rules
     *
     * @return iterable<Finding>
     */
    private function address(?Address $address, string $role, array $rules): iterable
    {
        if ($address === null) {
            return;
        }
        foreach ($rules as [$ruleId, $term, $name, $property]) {
            $value = match ($property) {
                'street' => $address->street,
                'city' => $address->city,
                'postalCode' => $address->postalCode,
            };
            if ($value === null) {
                yield Finding::warning($ruleId, \sprintf(
                    'In a domestic Slovak invoice the %s %s (%s) should be given.',
                    $role,
                    $name,
                    $term,
                ), $term);
            }
        }
    }
}
