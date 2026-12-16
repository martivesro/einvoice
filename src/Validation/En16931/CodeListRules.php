<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * EN 16931 code list rules BR-CL-*: every coded value must come from its list.
 *
 * Not checked: BR-CL-03 (the currencyID attribute of each amount, which the
 * model does not keep).
 */
final readonly class CodeListRules implements RuleSet
{
    /** The document type code that marks an additional document reference as the invoiced object identifier (BT-18). */
    private const OBJECT_TYPE_CODE = '130';

    /** Bank assigned creditor identifiers (BT-90) travel as party identifiers in this scheme, outside ISO 6523. */
    private const CREDITOR_ID_SCHEME = 'SEPA';

    public function id(): string
    {
        return 'en16931-code-list';
    }

    public function validate(Invoice $invoice): iterable
    {
        // The UBL document decides the list: an Invoice and a CreditNote accept different codes.
        $types = $invoice->isCreditNote ? CodeList::CreditNoteType : CodeList::InvoiceType;
        if ($invoice->typeCode !== null && !$types->contains($invoice->typeCode)) {
            yield self::finding(
                'BR-CL-01',
                $invoice->isCreditNote ? 'credit note type code (BT-3)' : 'invoice type code (BT-3)',
                $invoice->typeCode,
                $invoice->isCreditNote ? 'the UNTDID 1001 codes EN 16931 accepts for a credit note' : 'the UNTDID 1001 codes EN 16931 accepts for an invoice',
                'BT-3',
            );
        }
        if ($invoice->currency !== null && !CodeList::Currency->contains($invoice->currency)) {
            yield self::finding('BR-CL-04', 'invoice currency code (BT-5)', $invoice->currency, 'ISO 4217', 'BT-5');
        }
        if ($invoice->taxCurrency !== null && !CodeList::Currency->contains($invoice->taxCurrency)) {
            yield self::finding('BR-CL-05', 'VAT accounting currency code (BT-6)', $invoice->taxCurrency, 'ISO 4217', 'BT-6');
        }
        $dateCode = $invoice->period?->descriptionCode;
        if ($dateCode !== null && !CodeList::VatDateCode->contains($dateCode)) {
            yield self::finding('BR-CL-06', 'VAT point date code (BT-8)', $dateCode, 'UNTDID 2005 (3, 35 or 432)', 'BT-8');
        }
        yield from $this->parties($invoice);
        yield from $this->countries($invoice);
        yield from $this->lines($invoice);
        yield from $this->vat($invoice);
        foreach ($invoice->paymentMeans as $means) {
            if ($means->code !== null && !CodeList::PaymentMeans->contains($means->code)) {
                yield self::finding('BR-CL-16', 'payment means type code (BT-81)', $means->code, 'UNTDID 4461', 'BT-81');
            }
        }
        foreach ($invoice->noteSubjectCodes as $index => $code) {
            if (!CodeList::TextSubject->contains($code)) {
                yield self::finding('BR-CL-08', 'invoice note subject code (BT-21)', $code, 'UNTDID 4451', 'BT-21', 'note ' . ($index + 1));
            }
        }
        foreach ($invoice->attachments as $attachment) {
            if ($attachment->typeCode === self::OBJECT_TYPE_CODE && $attachment->idScheme !== null && !CodeList::ObjectIdScheme->contains($attachment->idScheme)) {
                yield self::finding('BR-CL-07', 'invoiced object identifier scheme (BT-18-1)', $attachment->idScheme, 'UNTDID 1153', 'BT-18');
            }
            if ($attachment->mimeCode !== null && !CodeList::MimeCode->contains($attachment->mimeCode)) {
                yield self::finding('BR-CL-24', 'attached document MIME code (BT-125)', $attachment->mimeCode, 'the allowed MIME types', 'BT-125');
            }
        }
    }

    /** @return iterable<Finding> */
    private function parties(Invoice $invoice): iterable
    {
        $parties = ['seller' => $invoice->seller, 'buyer' => $invoice->buyer, 'payee' => $invoice->payee];
        foreach ($parties as $role => $party) {
            if ($party === null) {
                continue;
            }
            foreach ($party->identifiers as $identifier) {
                if ($identifier->scheme !== null && $identifier->scheme !== self::CREDITOR_ID_SCHEME && !CodeList::IcdScheme->contains($identifier->scheme)) {
                    yield self::finding('BR-CL-10', $role . ' identifier scheme', $identifier->scheme, 'ISO 6523 ICD', self::term($role, 'BT-29', 'BT-46', 'BT-60'));
                }
            }
            if ($party->legalId?->scheme !== null && !CodeList::IcdScheme->contains($party->legalId->scheme)) {
                yield self::finding('BR-CL-11', $role . ' legal registration identifier scheme', $party->legalId->scheme, 'ISO 6523 ICD', self::term($role, 'BT-30', 'BT-47', 'BT-61'));
            }
            if ($party->endpoint?->scheme !== null && !CodeList::ElectronicAddressScheme->contains($party->endpoint->scheme)) {
                yield self::finding('BR-CL-25', $role . ' electronic address scheme', $party->endpoint->scheme, 'the EAS code list', self::term($role, 'BT-34', 'BT-49', 'BT-34'));
            }
        }
        $location = $invoice->delivery?->locationId;
        if ($location?->scheme !== null && !CodeList::IcdScheme->contains($location->scheme)) {
            yield self::finding('BR-CL-26', 'deliver-to location identifier scheme', $location->scheme, 'ISO 6523 ICD', 'BT-71');
        }
    }

    /** @return iterable<Finding> */
    private function countries(Invoice $invoice): iterable
    {
        $addresses = [
            'BT-40' => ['seller country code', $invoice->seller->address],
            'BT-55' => ['buyer country code', $invoice->buyer->address],
            'BT-69' => ['tax representative country code', $invoice->taxRepresentative?->address],
            'BT-80' => ['deliver-to country code', $invoice->delivery?->address],
        ];
        foreach ($addresses as $term => [$name, $address]) {
            $code = $address instanceof Address ? $address->countryCode : null;
            if ($code !== null && !CodeList::Country->contains($code)) {
                yield self::finding('BR-CL-14', \sprintf('%s (%s)', $name, $term), $code, 'ISO 3166-1 alpha-2', $term);
            }
        }
    }

    /** @return iterable<Finding> */
    private function lines(Invoice $invoice): iterable
    {
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            if ($line->originCountry !== null && !CodeList::Country->contains($line->originCountry)) {
                yield self::finding('BR-CL-15', 'item country of origin (BT-159)', $line->originCountry, 'ISO 3166-1 alpha-2', 'BT-159', $where);
            }
            foreach ($line->classifications as $classification) {
                if ($classification->scheme !== null && !CodeList::ItemClassificationScheme->contains($classification->scheme)) {
                    yield self::finding('BR-CL-13', 'item classification scheme (BT-158)', $classification->scheme, 'UNTDID 7143', 'BT-158', $where);
                }
            }
            if ($line->standardItemId?->scheme !== null && !CodeList::IcdScheme->contains($line->standardItemId->scheme)) {
                yield self::finding('BR-CL-21', 'item standard identifier scheme (BT-157)', $line->standardItemId->scheme, 'ISO 6523 ICD', 'BT-157', $where);
            }
            foreach ([$line->unitCode, $line->priceBaseQuantityUnitCode] as $unit) {
                if ($unit !== null && !CodeList::UnitCode->contains($unit)) {
                    yield self::finding('BR-CL-23', 'unit of measure code (BT-130 / BT-150)', $unit, 'UN/ECE Recommendation 20 and 21', 'BT-130', $where);
                }
            }
            if ($line->objectIdScheme !== null && !CodeList::ObjectIdScheme->contains($line->objectIdScheme)) {
                yield self::finding('BR-CL-07', 'invoice line object identifier scheme (BT-128-1)', $line->objectIdScheme, 'UNTDID 1153', 'BT-128', $where);
            }
            if ($line->vatCategory !== null && !CodeList::VatCategory->contains($line->vatCategory)) {
                yield self::finding('BR-CL-18', 'invoiced item VAT category code (BT-151)', $line->vatCategory, 'UNTDID 5305', 'BT-151', $where);
            }
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                yield from $this->reasonCode($allowanceCharge->isCharge, $allowanceCharge->reasonCode, Locations::lineAllowanceCharge($where, $allowanceCharge, $i));
            }
        }
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            if ($allowanceCharge->vatCategory !== null && !CodeList::VatCategory->contains($allowanceCharge->vatCategory)) {
                yield self::finding('BR-CL-18', 'allowance or charge VAT category code (BT-95 / BT-102)', $allowanceCharge->vatCategory, 'UNTDID 5305', $allowanceCharge->isCharge ? 'BT-102' : 'BT-95', $where);
            }
            yield from $this->reasonCode($allowanceCharge->isCharge, $allowanceCharge->reasonCode, $where);
        }
    }

    /** @return iterable<Finding> */
    private function reasonCode(bool $isCharge, ?string $code, string $where): iterable
    {
        if ($code === null) {
            return;
        }
        if ($isCharge && !CodeList::ChargeReason->contains($code)) {
            yield self::finding('BR-CL-20', 'charge reason code', $code, 'UNTDID 7161', 'BT-105', $where);
        }
        if (!$isCharge && !CodeList::AllowanceReason->contains($code)) {
            yield self::finding('BR-CL-19', 'allowance reason code', $code, 'UNTDID 5189', 'BT-98', $where);
        }
    }

    /** @return iterable<Finding> */
    private function vat(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            if ($subtotal->category !== null && !CodeList::VatCategory->contains($subtotal->category)) {
                yield self::finding('BR-CL-17', 'VAT category code (BT-118)', $subtotal->category, 'UNTDID 5305', 'BT-118', $where);
            }
            // Compared upper case, as the official rule does: "vatex-eu-g" is accepted.
            if ($subtotal->exemptionReasonCode !== null && !CodeList::VatExemptionReason->contains(\strtoupper(\trim($subtotal->exemptionReasonCode)))) {
                yield self::finding('BR-CL-22', 'VAT exemption reason code (BT-121)', $subtotal->exemptionReasonCode, 'the VATEX code list', 'BT-121', $where);
            }
        }
    }

    private static function term(string $role, string $seller, string $buyer, string $payee): string
    {
        return match ($role) {
            'seller' => $seller,
            'buyer' => $buyer,
            default => $payee,
        };
    }

    private static function finding(string $ruleId, string $name, string $value, string $list, string $term, ?string $where = null): Finding
    {
        return Finding::fatal($ruleId, \sprintf('The %s "%s" is not in %s.', $name, $value, $list), $term, $where);
    }
}
