<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\CodeList;

/**
 * The code lists EN 16931 and Peppol BIS Billing 3.0 check coded values against.
 *
 * Codes are facts published by ISO, UN/CEFACT and the CEF/Peppol code list
 * maintainers; the values are embedded so validation needs no network and no
 * data files. They follow the Peppol BIS Billing 3.0 code lists of 2026-09-11.
 */
enum CodeList: string
{
    /** Every type code EN 16931 accepts, invoice or credit note; BR-CL-01 uses the two lists below. */
    case DocumentType = 'DOCUMENT_TYPES';
    /** Type codes EN 16931 accepts for a UBL Invoice. */
    case InvoiceType = 'INVOICE_TYPES';
    /** Type codes EN 16931 accepts for a UBL CreditNote. */
    case CreditNoteType = 'CREDIT_NOTE_TYPES';
    case Currency = 'CURRENCIES';
    case Country = 'COUNTRIES';
    case PeppolInvoiceType = 'PEPPOL_INVOICE_TYPES';
    case PeppolCreditNoteType = 'PEPPOL_CREDIT_NOTE_TYPES';
    case PaymentMeans = 'PAYMENT_MEANS';
    case VatCategory = 'VAT_CATEGORIES';
    case AllowanceReason = 'ALLOWANCE_REASONS';
    case ChargeReason = 'CHARGE_REASONS';
    case ItemClassificationScheme = 'ITEM_CLASSIFICATION_SCHEMES';
    case VatDateCode = 'VAT_DATE_CODES';
    /** UNTDID 1153, the scheme of an object identifier (BR-CL-07). */
    case ObjectIdScheme = 'OBJECT_ID_SCHEMES';
    /** UNTDID 4451, the subject code of a note (BR-CL-08). */
    case TextSubject = 'TEXT_SUBJECTS';
    /** The EAS list of EN 16931 (BR-CL-25). */
    case ElectronicAddressScheme = 'ELECTRONIC_ADDRESS_SCHEMES';
    /** The narrower EAS list of Peppol BIS Billing 3.0 (PEPPOL-EN16931-CL008). */
    case PeppolElectronicAddressScheme = 'PEPPOL_ELECTRONIC_ADDRESS_SCHEMES';
    case IcdScheme = 'ICD_SCHEMES';
    case VatExemptionReason = 'VAT_EXEMPTION_REASONS';
    case MimeCode = 'MIME_CODES';
    case UnitCode = 'UNIT_CODES';

    /** Exact, case-sensitive match, as the standard compares codes. */
    public function contains(string $code): bool
    {
        return isset(CodeListData::codes($this)[$code]);
    }
}
