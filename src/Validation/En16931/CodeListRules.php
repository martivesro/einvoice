<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\En16931;

use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Validation\CodeList\CodeList;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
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
            yield self::finding('BR-CL-01', $invoice->isCreditNote ? 'BR-CL-01.credit-note' : 'BR-CL-01', $invoice->typeCode, 'BT-3');
        }
        if ($invoice->currency !== null && !CodeList::Currency->contains($invoice->currency)) {
            yield self::finding('BR-CL-04', 'BR-CL-04', $invoice->currency, 'BT-5');
        }
        if ($invoice->taxCurrency !== null && !CodeList::Currency->contains($invoice->taxCurrency)) {
            yield self::finding('BR-CL-05', 'BR-CL-05', $invoice->taxCurrency, 'BT-6');
        }
        $dateCode = $invoice->period?->descriptionCode;
        if ($dateCode !== null && !CodeList::VatDateCode->contains($dateCode)) {
            yield self::finding('BR-CL-06', 'BR-CL-06', $dateCode, 'BT-8');
        }
        yield from $this->parties($invoice);
        yield from $this->countries($invoice);
        yield from $this->lines($invoice);
        yield from $this->vat($invoice);
        foreach ($invoice->paymentMeans as $means) {
            if ($means->code !== null && !CodeList::PaymentMeans->contains($means->code)) {
                yield self::finding('BR-CL-16', 'BR-CL-16', $means->code, 'BT-81');
            }
        }
        foreach ($invoice->noteSubjectCodes as $index => $code) {
            if (!CodeList::TextSubject->contains($code)) {
                yield self::finding('BR-CL-08', 'BR-CL-08', $code, 'BT-21', Locations::note($index));
            }
        }
        foreach ($invoice->attachments as $attachment) {
            if ($attachment->typeCode === self::OBJECT_TYPE_CODE && $attachment->idScheme !== null && !CodeList::ObjectIdScheme->contains($attachment->idScheme)) {
                yield self::finding('BR-CL-07', 'BR-CL-07', $attachment->idScheme, 'BT-18');
            }
            if ($attachment->mimeCode !== null && !CodeList::MimeCode->contains($attachment->mimeCode)) {
                yield self::finding('BR-CL-24', 'BR-CL-24', $attachment->mimeCode, 'BT-125');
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
                    yield self::finding('BR-CL-10', 'BR-CL-10', $identifier->scheme, self::term($role, 'BT-29', 'BT-46', 'BT-60'), null, $role);
                }
            }
            if ($party->legalId?->scheme !== null && !CodeList::IcdScheme->contains($party->legalId->scheme)) {
                yield self::finding('BR-CL-11', 'BR-CL-11', $party->legalId->scheme, self::term($role, 'BT-30', 'BT-47', 'BT-61'), null, $role);
            }
            if ($party->endpoint?->scheme !== null && !CodeList::ElectronicAddressScheme->contains($party->endpoint->scheme)) {
                yield self::finding('BR-CL-25', 'BR-CL-25', $party->endpoint->scheme, self::term($role, 'BT-34', 'BT-49', 'BT-34'), null, $role);
            }
        }
        $location = $invoice->delivery?->locationId;
        if ($location?->scheme !== null && !CodeList::IcdScheme->contains($location->scheme)) {
            yield self::finding('BR-CL-26', 'BR-CL-26', $location->scheme, 'BT-71');
        }
    }

    /** @return iterable<Finding> */
    private function countries(Invoice $invoice): iterable
    {
        $addresses = [
            'BT-40' => ['BR-CL-14.seller', $invoice->seller->address],
            'BT-55' => ['BR-CL-14.buyer', $invoice->buyer->address],
            'BT-69' => ['BR-CL-14.tax-representative', $invoice->taxRepresentative?->address],
            'BT-80' => ['BR-CL-14.deliver-to', $invoice->delivery?->address],
        ];
        foreach ($addresses as $term => [$messageKey, $address]) {
            $code = $address instanceof Address ? $address->countryCode : null;
            if ($code !== null && !CodeList::Country->contains($code)) {
                yield self::finding('BR-CL-14', $messageKey, $code, $term);
            }
        }
    }

    /** @return iterable<Finding> */
    private function lines(Invoice $invoice): iterable
    {
        foreach ($invoice->lines as $index => $line) {
            $where = Locations::line($line, $index);
            if ($line->originCountry !== null && !CodeList::Country->contains($line->originCountry)) {
                yield self::finding('BR-CL-15', 'BR-CL-15', $line->originCountry, 'BT-159', $where);
            }
            foreach ($line->classifications as $classification) {
                if ($classification->scheme !== null && !CodeList::ItemClassificationScheme->contains($classification->scheme)) {
                    yield self::finding('BR-CL-13', 'BR-CL-13', $classification->scheme, 'BT-158', $where);
                }
            }
            if ($line->standardItemId?->scheme !== null && !CodeList::IcdScheme->contains($line->standardItemId->scheme)) {
                yield self::finding('BR-CL-21', 'BR-CL-21', $line->standardItemId->scheme, 'BT-157', $where);
            }
            foreach ([$line->unitCode, $line->priceBaseQuantityUnitCode] as $unit) {
                if ($unit !== null && !CodeList::UnitCode->contains($unit)) {
                    yield self::finding('BR-CL-23', 'BR-CL-23', $unit, 'BT-130', $where);
                }
            }
            if ($line->objectIdScheme !== null && !CodeList::ObjectIdScheme->contains($line->objectIdScheme)) {
                yield self::finding('BR-CL-07', 'BR-CL-07.line', $line->objectIdScheme, 'BT-128', $where);
            }
            if ($line->vatCategory !== null && !CodeList::VatCategory->contains($line->vatCategory)) {
                yield self::finding('BR-CL-18', 'BR-CL-18', $line->vatCategory, 'BT-151', $where);
            }
            foreach ($line->allowancesCharges as $i => $allowanceCharge) {
                yield from $this->reasonCode($allowanceCharge->isCharge, $allowanceCharge->reasonCode, Locations::lineAllowanceCharge($where, $allowanceCharge, $i));
            }
        }
        foreach ($invoice->allowancesCharges as $index => $allowanceCharge) {
            $where = Locations::allowanceCharge($allowanceCharge, $index);
            if ($allowanceCharge->vatCategory !== null && !CodeList::VatCategory->contains($allowanceCharge->vatCategory)) {
                yield self::finding('BR-CL-18', 'BR-CL-18.allowance-charge', $allowanceCharge->vatCategory, $allowanceCharge->isCharge ? 'BT-102' : 'BT-95', $where);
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
            yield self::finding('BR-CL-20', 'BR-CL-20', $code, 'BT-105', $where);
        }
        if (!$isCharge && !CodeList::AllowanceReason->contains($code)) {
            yield self::finding('BR-CL-19', 'BR-CL-19', $code, 'BT-98', $where);
        }
    }

    /** @return iterable<Finding> */
    private function vat(Invoice $invoice): iterable
    {
        foreach ($invoice->vatBreakdown as $subtotal) {
            $where = Locations::subtotal($subtotal);
            if ($subtotal->category !== null && !CodeList::VatCategory->contains($subtotal->category)) {
                yield self::finding('BR-CL-17', 'BR-CL-17', $subtotal->category, 'BT-118', $where);
            }
            // Compared upper case, as the official rule does: "vatex-eu-g" is accepted.
            if ($subtotal->exemptionReasonCode !== null && !CodeList::VatExemptionReason->contains(\strtoupper(\trim($subtotal->exemptionReasonCode)))) {
                yield self::finding('BR-CL-22', 'BR-CL-22', $subtotal->exemptionReasonCode, 'BT-121', $where);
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

    /** @param ?string $role the party, for the messages that name it */
    private static function finding(string $ruleId, string $messageKey, string $code, string $term, ?string $where = null, ?string $role = null): Finding
    {
        $parameters = ['code' => $code];
        if ($role !== null) {
            $parameters['role'] = Message::of('role.' . $role);
        }

        return Finding::fatal($ruleId, Message::of($messageKey, $parameters), $term, $where);
    }
}
